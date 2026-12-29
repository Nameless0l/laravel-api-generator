<?php

declare(strict_types=1);

namespace nameless\CodeGenerator\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use nameless\CodeGenerator\Exceptions\CodeGeneratorException;
use nameless\CodeGenerator\ValueObjects\EntityDefinition;
use nameless\CodeGenerator\ValueObjects\FieldDefinition;
use nameless\CodeGenerator\ValueObjects\RelationshipDefinition;
use Symfony\Component\Yaml\Yaml;

/**
 * Parses a declarative, versionable schema file (YAML or JSON) describing
 * every entity of the API, so the whole project can be (re)generated from
 * a single `api-schema.yaml` committed to the repository.
 *
 * ```yaml
 * options:
 *   query_builder: true          # optional, applies to every entity
 *
 * entities:
 *   Category:
 *     fields:
 *       name: string unique
 *   Post:
 *     soft_deletes: true
 *     fields:
 *       title: string
 *       content: text nullable
 *       views: { type: integer, default: 0 }
 *     relations:
 *       category: belongsTo Category
 *       tags: belongsToMany Tag
 * ```
 */
class SchemaParser
{
    /**
     * Default file names looked up at the project root, in order.
     *
     * @var array<int, string>
     */
    public const DEFAULT_FILES = ['api-schema.yaml', 'api-schema.yml', 'api-schema.json'];

    /**
     * @var array<int, string>
     */
    public const RELATION_KEYWORDS = ['belongsTo', 'hasOne', 'hasMany', 'belongsToMany', 'morphTo', 'morphOne', 'morphMany'];

    private const RELATION_TYPES = [
        'belongsto' => 'manyToOne',
        'hasmany' => 'oneToMany',
        'hasone' => 'oneToOne',
        'belongstomany' => 'manyToMany',
        'manytoone' => 'manyToOne',
        'onetomany' => 'oneToMany',
        'onetoone' => 'oneToOne',
        'manytomany' => 'manyToMany',
        'morphto' => 'morphTo',
        'morphone' => 'morphOne',
        'morphmany' => 'morphMany',
    ];

    /** @var array<int, array{code: string, message: string}> */
    private array $warnings = [];

    /**
     * Warnings of the last parse.
     *
     * @return array<int, array{code: string, message: string}>
     */
    public function getWarnings(): array
    {
        return $this->warnings;
    }

    /**
     * @param  array<string, mixed>  $extraOptions  options merged into every entity (CLI flags)
     * @return Collection<int, EntityDefinition>
     */
    public function parseFile(string $path, array $extraOptions = []): Collection
    {
        if (! File::exists($path)) {
            throw CodeGeneratorException::fileNotFound($path);
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if (! in_array($extension, ['json', 'yaml', 'yml'], true)) {
            throw CodeGeneratorException::invalidSchema($path, "unsupported extension .{$extension} (expected .yaml, .yml or .json)");
        }

        return $this->parseArray(self::decode(File::get($path), $extension === 'json', $path), $extraOptions, $path);
    }

    /**
     * A schema sent on stdin: JSON when it starts with "{", YAML otherwise.
     *
     * @param  array<string, mixed>  $extraOptions
     * @return Collection<int, EntityDefinition>
     */
    public function parseString(string $content, array $extraOptions = [], string $source = 'stdin'): Collection
    {
        return $this->parseArray(self::decodeString($content, $source), $extraOptions, $source);
    }

    /**
     * JSON when the text starts with "{", YAML otherwise.
     *
     * @return array<mixed>
     */
    public static function decodeString(string $content, string $source): array
    {
        $trimmed = ltrim($content);

        if ($trimmed === '') {
            throw CodeGeneratorException::invalidSchema($source, 'the document is empty');
        }

        return self::decode($content, str_starts_with($trimmed, '{'), $source);
    }

    /**
     * @return array<mixed>
     */
    private static function decode(string $content, bool $json, string $source): array
    {
        if ($json) {
            $data = json_decode($content, true);
            if (! is_array($data)) {
                throw CodeGeneratorException::invalidSchema($source, json_last_error_msg());
            }

            return $data;
        }

        if (! class_exists(Yaml::class)) {
            throw CodeGeneratorException::invalidSchema($source, 'YAML support requires symfony/yaml. Run: composer require symfony/yaml');
        }

        try {
            $data = Yaml::parse($content);
        } catch (\Throwable $e) {
            throw CodeGeneratorException::invalidSchema($source, $e->getMessage());
        }

        if (! is_array($data)) {
            throw CodeGeneratorException::invalidSchema($source, 'the document must be a YAML mapping');
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $extraOptions
     * @return Collection<int, EntityDefinition>
     */
    public function parseArray(array $data, array $extraOptions = [], string $source = 'schema'): Collection
    {
        $this->warnings = [];

        if (! isset($data['entities']) || ! is_array($data['entities']) || $data['entities'] === []) {
            throw CodeGeneratorException::invalidSchema($source, "missing or empty 'entities' section");
        }

        $globalOptions = is_array($data['options'] ?? null) ? $data['options'] : [];

        $entities = collect();
        foreach ($data['entities'] as $name => $definition) {
            if (! is_string($name)) {
                throw CodeGeneratorException::invalidSchema($source, 'entity names must be strings (mapping keys)');
            }
            $entities->push($this->parseEntity(
                $name,
                is_array($definition) ? $definition : [],
                $globalOptions,
                $extraOptions,
                $source
            ));
        }

        [$entities, $warnings] = RelationshipSynthesizer::absorbForeignKeyFields(
            RelationshipSynthesizer::resolveRelatedKeys(RelationshipSynthesizer::addInverses($entities)),
            $source
        );
        array_push($this->warnings, ...$warnings);
        $entities->each(fn (EntityDefinition $entity) => $this->warnAboutMissingValues($entity->name, $entity->fields));

        return EntitySorter::sortByDependencies($entities);
    }

    /**
     * Fields written as in a schema file, to add to an existing entity.
     *
     * @param  array<mixed>  $fields
     * @return Collection<int, FieldDefinition>
     */
    public function parseFields(string $entity, array $fields, string $source = 'fields'): Collection
    {
        $this->warnings = [];

        if ($fields === [] || array_is_list($fields)) {
            throw CodeGeneratorException::invalidSchema($source, "the fields to add to '{$entity}' must be a mapping of names to types");
        }

        $parsed = collect();
        foreach ($fields as $fieldName => $fieldDef) {
            $parsed->push($this->parseField($entity, (string) $fieldName, $fieldDef, $source));
        }
        $this->warnAboutMissingValues($entity, $parsed);

        return $parsed;
    }

    /**
     * @param  array<string, mixed>  $definition
     * @param  array<string, mixed>  $globalOptions
     * @param  array<string, mixed>  $extraOptions
     */
    private function parseEntity(string $name, array $definition, array $globalOptions, array $extraOptions, string $source): EntityDefinition
    {
        $fieldsData = $definition['fields'] ?? [];
        if (! is_array($fieldsData) || $fieldsData === []) {
            throw CodeGeneratorException::invalidSchema($source, "entity '{$name}' has no fields");
        }

        $fields = collect();
        foreach ($fieldsData as $fieldName => $fieldDef) {
            $fields->push($this->parseField($name, (string) $fieldName, $fieldDef, $source));
        }

        $relationships = collect();
        $relationsData = $definition['relations'] ?? $definition['relationships'] ?? [];
        if (is_array($relationsData)) {
            foreach ($relationsData as $role => $relationDef) {
                $relationships->push($this->parseRelation($name, (string) $role, $relationDef, $source));
            }
        }

        return new EntityDefinition(
            name: ucfirst($name),
            fields: $fields,
            relationships: $relationships,
            options: array_merge(
                $this->normalizeOptions($globalOptions),
                $this->normalizeOptions($definition),
                $extraOptions
            )
        );
    }

    /**
     * @param  Collection<int, FieldDefinition>  $fields
     */
    private function warnAboutMissingValues(string $entity, Collection $fields): void
    {
        foreach ($fields as $field) {
            if ($field->canMissItsValue()) {
                $this->warnings[] = [
                    'code' => 'field_may_be_absent',
                    'message' => "{$entity}.{$field->name}: its rules accept a request without it, but its column is NOT NULL, so the API would answer 500. Make the field nullable or give it a default.",
                ];
            }
        }
    }

    /**
     * Accepts the shorthand string form ("string nullable unique default=x")
     * or the mapping form ({ type: string, nullable: true, ... }).
     */
    private function parseField(string $entity, string $fieldName, mixed $fieldDef, string $source): FieldDefinition
    {
        $type = 'string';
        $nullable = false;
        $unique = false;
        $default = null;
        $rules = [];
        $enumValues = null;
        $primary = false;

        if (is_string($fieldDef)) {
            $tokens = preg_split('/\s+/', trim($fieldDef)) ?: [];
            if ($tokens === [] || $tokens[0] === '') {
                throw CodeGeneratorException::invalidSchema($source, "field '{$entity}.{$fieldName}' has an empty definition");
            }

            if (preg_match('/^enum\((.*)\)$/', $tokens[0], $matches)) {
                $type = 'string';
                $enumValues = array_map('trim', explode(',', $matches[1]));
            } else {
                $type = $tokens[0];
            }

            foreach (array_slice($tokens, 1) as $token) {
                $lower = strtolower($token);
                if ($lower === 'nullable') {
                    $nullable = true;
                } elseif ($lower === 'required') {
                    $nullable = false;
                } elseif ($lower === 'unique') {
                    $unique = true;
                } elseif ($lower === 'primary' || $lower === 'pk') {
                    $primary = true;
                } elseif (str_starts_with($lower, 'default=')) {
                    $default = substr($token, strlen('default='));
                } elseif (preg_match('/^enum\((.*)\)$/', $token, $matches)) {
                    $enumValues = array_map('trim', explode(',', $matches[1]));
                } else {
                    throw CodeGeneratorException::invalidSchema($source, "field '{$entity}.{$fieldName}': unknown modifier '{$token}'");
                }
            }
        } elseif (is_array($fieldDef)) {
            $type = (string) ($fieldDef['type'] ?? 'string');
            $nullable = (bool) ($fieldDef['nullable'] ?? false);
            $unique = (bool) ($fieldDef['unique'] ?? false);
            $primary = (bool) ($fieldDef['primary'] ?? false);
            $default = $this->stringifyDefault($fieldDef['default'] ?? null);
            $rules = array_map('strval', (array) ($fieldDef['rules'] ?? []));

            if (isset($fieldDef['enum']) && is_array($fieldDef['enum'])) {
                $enumValues = array_map('strval', $fieldDef['enum']);
                $type = 'string';
            }
        } else {
            throw CodeGeneratorException::invalidSchema($source, "field '{$entity}.{$fieldName}' must be a string or a mapping");
        }

        if ($enumValues === null && ! TypeNormalizer::isKnownSchemaType($type)) {
            $this->warnings[] = [
                'code' => 'unknown_field_type',
                'message' => "{$entity}.{$fieldName}: unknown type '{$type}', generated as a string column.",
            ];
        }

        $attributes = $enumValues ? ['enum' => $enumValues] : [];
        if ($primary) {
            $attributes['primary'] = true;
        }

        return new FieldDefinition(
            name: $fieldName,
            type: TypeNormalizer::fromSchemaType($type),
            nullable: $nullable,
            unique: $unique,
            default: $default,
            validationRules: $rules,
            attributes: $attributes
        );
    }

    /**
     * Accepts "belongsTo Category", "belongsTo:Category" or
     * { type: belongsTo, model: Category }.
     */
    private function parseRelation(string $entity, string $role, mixed $relationDef, string $source): RelationshipDefinition
    {
        $type = null;
        $model = null;
        $foreignKey = null;
        $pivotTable = null;
        $morphName = null;

        if (is_string($relationDef)) {
            $parts = preg_split('/[\s:]+/', trim($relationDef)) ?: [];
            if (count($parts) === 1) {
                [$type] = $parts;
            } elseif (count($parts) === 2) {
                [$type, $model] = $parts;
            } elseif (count($parts) === 3) {
                [$type, $model, $morphName] = $parts;
            }
        } elseif (is_array($relationDef)) {
            $type = $relationDef['type'] ?? null;
            $model = $relationDef['model'] ?? $relationDef['relatedModel'] ?? null;
            $foreignKey = isset($relationDef['foreignKey']) ? (string) $relationDef['foreignKey'] : null;
            $pivotTable = isset($relationDef['pivotTable']) ? (string) $relationDef['pivotTable'] : null;
            $morphName = isset($relationDef['name']) ? (string) $relationDef['name'] : null;
        }

        if (! is_string($type)) {
            throw CodeGeneratorException::invalidSchema($source, "relation '{$entity}.{$role}' must look like 'belongsTo ModelName'");
        }

        $normalized = self::RELATION_TYPES[strtolower($type)] ?? null;
        if ($normalized === null) {
            throw CodeGeneratorException::invalidSchema($source, "relation '{$entity}.{$role}': unknown type '{$type}' (expected belongsTo, hasOne, hasMany, belongsToMany, morphTo, morphOne or morphMany)");
        }

        // morphTo has no target model: the morph name is the role itself
        if ($normalized === 'morphTo') {
            $model = is_string($model) && $model !== '' ? $model : Str::studly($role);
        }

        if (! is_string($model) || $model === '') {
            throw CodeGeneratorException::invalidSchema($source, "relation '{$entity}.{$role}' must look like 'belongsTo ModelName'");
        }

        return new RelationshipDefinition(
            type: $normalized,
            relatedModel: ucfirst($model),
            role: $role,
            foreignKey: $foreignKey,
            pivotTable: $pivotTable,
            morphName: $morphName
        );
    }

    /**
     * Extract generator options from an entity definition or the global
     * options block, accepting both snake_case and camelCase keys.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizeOptions(array $data): array
    {
        $options = [];

        foreach (['soft_deletes' => 'softDeletes', 'query_builder' => 'queryBuilder', 'pest' => 'pest', 'json_api' => 'jsonApi', 'mcp' => 'mcp'] as $snake => $camel) {
            if (array_key_exists($snake, $data)) {
                $options[$snake] = (bool) $data[$snake];
            } elseif (array_key_exists($camel, $data)) {
                $options[$snake] = (bool) $data[$camel];
            }
        }

        return $options;
    }

    private function stringifyDefault(mixed $default): ?string
    {
        if ($default === null) {
            return null;
        }
        if (is_bool($default)) {
            return $default ? '1' : '0';
        }

        return (string) $default;
    }
}
