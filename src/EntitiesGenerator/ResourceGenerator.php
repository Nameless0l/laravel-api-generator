<?php

declare(strict_types=1);

namespace nameless\CodeGenerator\EntitiesGenerator;

use nameless\CodeGenerator\ValueObjects\EntityDefinition;
use nameless\CodeGenerator\ValueObjects\FieldDefinition;
use nameless\CodeGenerator\ValueObjects\RelationshipDefinition;

class ResourceGenerator extends AbstractGenerator
{
    public function getType(): string
    {
        return 'Resource';
    }

    public function getOutputPath(EntityDefinition $definition): string
    {
        return app_path("Http/Resources/{$definition->name}Resource.php");
    }

    protected function generateContent(EntityDefinition $definition): string
    {
        $stubName = $definition->usesJsonApi() ? 'resource.json-api' : 'resource';

        return $this->stubLoader->load($stubName, $this->getReplacements($definition));
    }

    protected function getStubName(): string
    {
        return 'resource';
    }

    /**
     * @return array<string, string>
     */
    protected function getReplacements(EntityDefinition $definition): array
    {
        if ($definition->usesJsonApi()) {
            return [
                'modelName' => $definition->name,
                'attributes' => $this->generateJsonApiAttributes($definition),
                'relationships' => $this->generateJsonApiRelationships($definition),
            ];
        }

        return [
            'modelName' => $definition->name,
            'fields' => $this->generateFields($definition),
        ];
    }

    private function generateFields(EntityDefinition $definition): string
    {
        $key = $definition->getPrimaryKeyName();
        $fields = $definition->getPrimaryField() === null ? ["            '{$key}' => \$this->{$key},"] : [];

        $definition->fields->each(function (FieldDefinition $field) use (&$fields) {
            $fields[] = "            '{$field->name}' => \$this->{$field->name},";
        });

        foreach ($definition->relationships as $relation) {
            if ($relation->requiresForeignKey()) {
                $fields[] = "            '{$relation->getForeignKeyName()}' => \$this->{$relation->getForeignKeyName()},";
            }
        }

        foreach ($definition->getTimestampColumns() as $column) {
            $fields[] = "            '{$column}' => \$this->{$column},";
        }

        return ltrim(implode("\n", $fields));
    }

    /**
     * JSON:API keeps foreign keys out of the attributes: the relationships give them.
     */
    private function generateJsonApiAttributes(EntityDefinition $definition): string
    {
        $names = $definition->fields
            ->map(fn (FieldDefinition $field) => $field->name)
            ->push(...$definition->getTimestampColumns());

        return $names
            ->map(fn (string $name) => "        '{$name}',")
            ->implode("\n");
    }

    private function generateJsonApiRelationships(EntityDefinition $definition): string
    {
        if ($definition->relationships->isEmpty()) {
            return '';
        }

        $lines = $definition->relationships
            ->map(fn (RelationshipDefinition $rel) => "        '{$rel->role}',")
            ->implode("\n");

        return "\n    /** @var array<int, string> */\n    public \$relationships = [\n{$lines}\n    ];\n";
    }
}
