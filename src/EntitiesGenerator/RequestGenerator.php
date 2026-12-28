<?php

declare(strict_types=1);

namespace nameless\CodeGenerator\EntitiesGenerator;

use Illuminate\Support\Str;
use nameless\CodeGenerator\Support\Workspace;
use nameless\CodeGenerator\ValueObjects\DeclaredRule;
use nameless\CodeGenerator\ValueObjects\EntityDefinition;
use nameless\CodeGenerator\ValueObjects\FieldDefinition;
use nameless\CodeGenerator\ValueObjects\RelationshipDefinition;

class RequestGenerator extends AbstractGenerator
{
    public function getType(): string
    {
        return 'Request';
    }

    public function getOutputPath(EntityDefinition $definition): string
    {
        return app_path("Http/Requests/Store{$definition->name}Request.php");
    }

    public function render(EntityDefinition $definition, Workspace $workspace): void
    {
        parent::render($definition, $workspace);

        $workspace->put(
            app_path("Http/Requests/Update{$definition->name}Request.php"),
            $this->stubLoader->load('request.update', $this->replacements($definition, update: true)),
            $this->getType(),
            $definition->name
        );
    }

    /**
     * The rule of a field that is neither unique nor the primary key. It names
     * Rule and enum classes without their namespace: see imports().
     */
    public static function fieldRule(FieldDefinition $field, bool $update, string $entity): string
    {
        [$derived, $declared] = self::rulesOf($field, $update);

        if ($field->isEnum()) {
            return '['.implode(', ', [
                ...array_map(self::quote(...), $derived),
                "Rule::enum({$field->getEnumClass($entity)}::class)",
                ...array_map(self::quote(...), $declared),
            ]).']';
        }

        $rules = [...$derived, ...$declared];

        return preg_grep("/[|']/", $rules) === []
            ? self::quote(implode('|', $rules))
            : '['.implode(', ', array_map(self::quote(...), $rules)).']';
    }

    /**
     * @param  iterable<FieldDefinition>  $fields
     * @return array<int, string>
     */
    public static function imports(iterable $fields, string $entity, bool $unique = false): array
    {
        $imports = $unique ? ['Illuminate\\Validation\\Rule'] : [];
        foreach ($fields as $field) {
            if ($field->isEnum()) {
                $imports[] = 'Illuminate\\Validation\\Rule';
                $imports[] = 'App\\Enums\\'.$field->getEnumClass($entity);
            }
        }

        return array_values(array_unique($imports));
    }

    protected function generateContent(EntityDefinition $definition): string
    {
        return $this->processStub($definition);
    }

    protected function getStubName(): string
    {
        return 'request.store';
    }

    /**
     * @return array<string, string>
     */
    protected function getReplacements(EntityDefinition $definition): array
    {
        return $this->replacements($definition, update: false);
    }

    /**
     * @return array<string, string>
     */
    private function replacements(EntityDefinition $definition, bool $update): array
    {
        $unique = $definition->fields->contains(fn (FieldDefinition $field) => ! $field->isEnum() && ($field->unique || $field->isPrimary()));

        return [
            'modelName' => $definition->name,
            'rules' => $this->generateRules($definition, $update),
            'imports' => implode('', array_map(fn (string $class) => "\nuse {$class};", self::imports($definition->fields, $definition->name, $unique))),
        ];
    }

    private function generateRules(EntityDefinition $definition, bool $update): string
    {
        return implode("\n            ", self::ruleLines($definition, $update, "\$this->route('{$definition->getRouteParameter()}')"));
    }

    /**
     * @param  string  $current  the expression of the row an update leaves out of its unique rules
     * @return array<int, string>
     */
    public static function ruleLines(EntityDefinition $definition, bool $update, string $current): array
    {
        $sometimes = $update ? 'sometimes|' : '';

        $fkRules = $definition->relationships
            ->filter(fn (RelationshipDefinition $rel) => $rel->requiresForeignKey())
            ->map(function (RelationshipDefinition $rel) use ($sometimes) {
                $fk = $rel->getForeignKeyName();
                $table = Str::plural(Str::snake($rel->relatedModel));
                $column = $rel->relatedKey ?? 'id';
                $type = match (true) {
                    ! $rel->referencesCustomKey() => 'integer',
                    in_array($rel->relatedKeyType, ['integer', 'int', 'bigint'], true) => 'integer',
                    in_array($rel->relatedKeyType, ['uuid', 'UUID'], true) => 'uuid',
                    default => 'string',
                };

                $presence = $rel->nullable ? 'nullable' : 'required';

                return "'{$fk}' => '{$sometimes}{$presence}|{$type}|exists:{$table},{$column}',";
            });

        $rules = $definition->fields->map(function (FieldDefinition $field) use ($definition, $update, $current) {
            // The definition of an existing table does not hold the size of its columns
            $field = $definition->skipsMigration() && ! $field->wasAdded() ? $field : $field->withColumnBounds();
            $rule = $field->isEnum() || (! $field->unique && ! $field->isPrimary())
                ? self::fieldRule($field, $update, $definition->name)
                : self::uniqueRule($field, $definition->getTableName(), $update, $current, $definition->getPrimaryKeyName());

            return "'{$field->name}' => {$rule},";
        });

        return $fkRules->concat($rules)->values()->all();
    }

    /**
     * @param  string  $current  the expression of the row an update leaves out: a model, or a key with $keyName
     */
    public static function uniqueRule(FieldDefinition $field, string $table, bool $update, string $current, string $keyName = 'id'): string
    {
        $parts = array_map(self::quote(...), array_merge(...self::rulesOf($field, $update)));
        $unique = "Rule::unique('{$table}')";

        if ($update) {
            $unique .= "->ignore({$current}".($keyName === 'id' ? '' : ", '{$keyName}'").')';
        }

        $parts[] = $unique;

        return '['.implode(', ', $parts).']';
    }

    /**
     * Laravel stops at a failed `required` and at an exclusion, so these come before the type.
     *
     * @return array{array<int, string>, array<int, string>} the rules on both sides of Rule::enum()
     */
    private static function rulesOf(FieldDefinition $field, bool $update): array
    {
        [$first, $others] = collect($field->validationRules)
            ->reject(fn (string $rule) => $update && DeclaredRule::parse($rule)->name === 'sometimes')
            ->partition(fn (string $rule) => Str::is(['required', 'exclude*'], DeclaredRule::parse($rule)->name));

        return [
            [...($update ? ['sometimes'] : []), ...$first, ...$field->getDerivedRules()],
            [...$others],
        ];
    }

    /**
     * Doubles only the backslashes that PHP would read as an escape.
     */
    private static function quote(string $rule): string
    {
        return "'".preg_replace('/\\\\(?=[\\\\\']|\z)|\'/', '\\\\$0', $rule)."'";
    }
}
