<?php

declare(strict_types=1);

namespace nameless\CodeGenerator\EntitiesGenerator;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use nameless\CodeGenerator\ValueObjects\EntityDefinition;
use nameless\CodeGenerator\ValueObjects\FieldDefinition;
use nameless\CodeGenerator\ValueObjects\RelationshipDefinition;

class UnitTestGenerator extends AbstractGenerator
{
    public function getType(): string
    {
        return 'UnitTest';
    }

    public function getOutputPath(EntityDefinition $definition): string
    {
        return base_path("tests/Unit/{$definition->name}ServiceTest.php");
    }

    protected function generateContent(EntityDefinition $definition): string
    {
        $replacements = $this->getReplacements($definition);

        if (! $definition->usesPest()) {
            return $this->stubLoader->load('test.unit', $replacements);
        }

        // Pest closures sit one level shallower than PHPUnit methods
        foreach (['dtoConstructorArgs', 'createRelatedModels', 'dtoFkArgs', 'updateCreateRelatedOrUseExisting', 'updateDtoFkArgs'] as $key) {
            $replacements[$key] = (string) preg_replace('/^ {4}/m', '', $replacements[$key]);
        }

        return $this->stubLoader->load('test.unit.pest', $replacements);
    }

    protected function getStubName(): string
    {
        return 'test.unit';
    }

    /**
     * @return array<string, string>
     */
    protected function getReplacements(EntityDefinition $definition): array
    {
        $deleteAssertion = $definition->hasSoftDeletes()
            ? "\$this->assertSoftDeleted('{$definition->getTableName()}', ['{$definition->getPrimaryKeyName()}' => \${$definition->getNameLower()}->getKey()]);"
            : "\$this->assertDatabaseCount('{$definition->getTableName()}', 0);";

        $belongsToRels = $definition->relationships
            ->filter(fn (RelationshipDefinition $rel) => $rel->requiresForeignKey());
        $requiredRels = $belongsToRels->reject(fn (RelationshipDefinition $rel) => $rel->nullable);
        $pk = $definition->getPrimaryKeyName();

        return [
            'filterField' => collect($definition->getFilterableColumns())->first(fn (string $column) => $column !== $pk) ?? $pk,
            'modelName' => $definition->name,
            'modelNameLower' => $definition->getNameLower(),
            'pluralName' => $definition->getPluralName(),
            'tableName' => $definition->getTableName(),
            'dtoConstructorArgs' => $this->generateDtoArgs($definition),
            'deleteAssertion' => $deleteAssertion,
            'relatedImports' => $this->generateRelatedImports($requiredRels, $definition->name),
            'createRelatedModels' => $this->generateCreateRelatedModels($requiredRels),
            'dtoFkArgs' => $this->generateDtoFkArgs($belongsToRels),
            'updateCreateRelatedOrUseExisting' => $this->generateUpdateRelatedSetup($definition, $belongsToRels),
            'updateDtoFkArgs' => $this->generateUpdateDtoFkArgs($definition, $belongsToRels),
        ];
    }

    private function generateDtoArgs(EntityDefinition $definition): string
    {
        $args = $definition->fields->map(function (FieldDefinition $field) {
            $value = $field->isEnum()
                ? var_export($field->getEnumValues()[0] ?? 'test', true)
                : match ($field->type) {
                    'string' => "'{$field->shorten("test_{$field->name}")}'",
                    'text' => "'{$field->shorten('Test text')}'",
                    'integer', 'int', 'bigint' => $field->getSampleNumber(),
                    'boolean', 'bool' => 'true',
                    'float', 'decimal' => $field->getPhpType() === 'string' ? "'{$field->getSampleNumber()}'" : $field->getSampleNumber(),
                    'json' => "['key' => 'value']",
                    'date', 'datetime', 'timestamp' => "'2025-01-01 00:00:00'",
                    'time' => "'10:30:00'",
                    'uuid', 'UUID' => "'550e8400-e29b-41d4-a716-446655440000'",
                    default => "'test'",
                };

            return "            {$field->name}: {$value},";
        })->toArray();

        return implode("\n", $args);
    }

    /**
     * @param  Collection<int, RelationshipDefinition>  $belongsToRels
     */
    private function generateRelatedImports($belongsToRels, string $selfModel): string
    {
        if ($belongsToRels->isEmpty()) {
            return '';
        }

        // Self-referential relations must not re-import the entity's own
        // model: the stub already imports it, and a duplicate use is fatal.
        return $belongsToRels
            ->filter(fn (RelationshipDefinition $rel) => $rel->relatedModel !== $selfModel)
            ->map(fn (RelationshipDefinition $rel) => "use App\\Models\\{$rel->relatedModel};")
            ->unique()
            ->map(fn (string $import) => "\n".$import)
            ->implode('');
    }

    /**
     * @param  Collection<int, RelationshipDefinition>  $belongsToRels
     */
    private function generateCreateRelatedModels($belongsToRels): string
    {
        if ($belongsToRels->isEmpty()) {
            return '';
        }

        return "\n".$belongsToRels
            ->map(function (RelationshipDefinition $rel) {
                $varName = Str::camel($rel->relatedModel);

                return "        \${$varName} = {$rel->relatedModel}::factory()->create();";
            })
            ->implode("\n")."\n";
    }

    /**
     * @param  Collection<int, RelationshipDefinition>  $belongsToRels
     */
    private function generateDtoFkArgs($belongsToRels): string
    {
        if ($belongsToRels->isEmpty()) {
            return '';
        }

        return "\n".$belongsToRels
            ->map(function (RelationshipDefinition $rel) {
                $value = $rel->nullable ? 'null' : '$'.Str::camel($rel->relatedModel).'->getKey()';

                return "            {$rel->getForeignKeyName()}: {$value},";
            })
            ->implode("\n");
    }

    /**
     * @param  Collection<int, RelationshipDefinition>  $belongsToRels
     */
    private function generateUpdateRelatedSetup(EntityDefinition $definition, $belongsToRels): string
    {
        if ($belongsToRels->isEmpty()) {
            return '';
        }

        // For update tests, we reuse FKs from the existing model created by factory
        return '';
    }

    /**
     * @param  Collection<int, RelationshipDefinition>  $belongsToRels
     */
    private function generateUpdateDtoFkArgs(EntityDefinition $definition, $belongsToRels): string
    {
        if ($belongsToRels->isEmpty()) {
            return '';
        }

        $modelVar = $definition->getNameLower();

        return "\n".$belongsToRels
            ->map(fn (RelationshipDefinition $rel) => "            {$rel->getForeignKeyName()}: \${$modelVar}->{$rel->getForeignKeyName()},")
            ->implode("\n");
    }
}
