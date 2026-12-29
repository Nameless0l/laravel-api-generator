<?php

declare(strict_types=1);

namespace nameless\CodeGenerator\EntitiesGenerator;

use Illuminate\Support\Str;
use nameless\CodeGenerator\Support\LaravelVersion;
use nameless\CodeGenerator\ValueObjects\EntityDefinition;
use nameless\CodeGenerator\ValueObjects\FieldDefinition;
use nameless\CodeGenerator\ValueObjects\RelationshipDefinition;

class ModelGeneratorRefactored extends AbstractGenerator
{
    public function getType(): string
    {
        return 'Model';
    }

    public function getOutputPath(EntityDefinition $definition): string
    {
        return app_path("Models/{$definition->name}.php");
    }

    protected function generateContent(EntityDefinition $definition): string
    {
        return $this->processStub($definition);
    }

    protected function getStubName(): string
    {
        return 'model';
    }

    /**
     * members and classAttributes feed the 4.0 stub; traits, fillable and
     * relationships keep stubs published before 4.0 working.
     *
     * @return array<string, string>
     */
    protected function getReplacements(EntityDefinition $definition): array
    {
        $attributes = app(LaravelVersion::class)->hasModelAttributes();
        $tableProperties = $this->tableProperties($definition);
        $fillable = '    protected $fillable = ['.$this->quotedFillable($definition).'];';
        $casts = $this->castsMethod($definition);
        $relationships = $definition->relationships
            ->map(fn (RelationshipDefinition $rel) => $this->relationshipMethod($rel, $definition))
            ->all();

        $traits = $definition->hasSoftDeletes() ? 'HasFactory, SoftDeletes' : 'HasFactory';
        $members = [
            "    use {$traits};",
            ...$this->timestampConstants($definition),
            ...($attributes ? [] : [...$tableProperties, $fillable]),
            ...array_filter([$casts]),
            ...$relationships,
        ];

        return [
            'modelName' => $definition->name,
            'parentClass' => $this->getParentClass($definition),
            'imports' => implode("\n", array_map(fn (string $class) => "use {$class};", $this->imports($definition, $attributes))),
            'phpdoc' => $this->generatePhpDoc($definition),
            'classAttributes' => $attributes ? $this->classAttributes($definition) : '',
            'members' => implode("\n\n", $members),
            'traits' => $definition->hasSoftDeletes() ? '    use SoftDeletes;' : '',
            'fillable' => ltrim(implode("\n\n", [...$this->timestampConstants($definition), $fillable, ...$tableProperties, ...array_filter([$casts])])),
            'relationships' => implode("\n\n", $relationships),
        ];
    }

    private function quotedFillable(EntityDefinition $definition): string
    {
        return implode(', ', array_map(fn (string $name) => "'{$name}'", $definition->getFillableFields()));
    }

    /**
     * What Eloquent would not guess of the table, as arguments of #[Table].
     *
     * @return array<string, string>
     */
    private function tableArguments(EntityDefinition $definition): array
    {
        $primary = $definition->getPrimaryField();
        $table = $definition->getOwnTableName();
        $key = $primary->name ?? $definition->getOwnIncrementingKey();

        return array_filter([
            'name' => $table === null ? null : "'{$table}'",
            'key' => $key === null ? null : "'{$key}'",
            'keyType' => $primary?->getKeyType() === 'string' ? "'string'" : null,
            'incrementing' => $primary === null ? null : 'false',
            'timestamps' => $definition->getTimestampColumns() === [] ? 'false' : null,
        ], fn (?string $value) => $value !== null);
    }

    /**
     * The same as properties, for the versions before Laravel 13.
     *
     * @return array<int, string>
     */
    private function tableProperties(EntityDefinition $definition): array
    {
        $arguments = $this->tableArguments($definition);
        $properties = array_intersect_key([
            'name' => 'protected $table',
            'key' => 'protected $primaryKey',
            'incrementing' => 'public $incrementing',
            'keyType' => 'protected $keyType',
            'timestamps' => 'public $timestamps',
        ], $arguments);

        return array_map(
            fn (string $name, string $property) => "    {$property} = {$arguments[$name]};",
            array_keys($properties),
            $properties
        );
    }

    /**
     * Eloquent fills both columns, unless one is said not to exist.
     *
     * @return array<int, string>
     */
    private function timestampConstants(EntityDefinition $definition): array
    {
        return match ($definition->getTimestampColumns()) {
            ['created_at'] => ['    const UPDATED_AT = null;'],
            ['updated_at'] => ['    const CREATED_AT = null;'],
            default => [],
        };
    }

    private function classAttributes(EntityDefinition $definition): string
    {
        $lines = [];

        $arguments = $this->tableArguments($definition);
        if ($arguments !== []) {
            $lines[] = '#[Table('.implode(', ', array_map(
                fn (string $name, string $value) => "{$name}: {$value}",
                array_keys($arguments),
                $arguments
            )).')]';
        }

        if ($definition->getFillableFields() !== []) {
            $lines[] = '#[Fillable(['.$this->quotedFillable($definition).'])]';
        }

        return implode('', array_map(fn (string $line) => $line."\n", $lines));
    }

    private function castsMethod(EntityDefinition $definition): string
    {
        $casts = $definition->fields
            ->map(fn (FieldDefinition $field) => $field->getCastType($definition->name) === null
                ? null
                : "            '{$field->name}' => {$field->getCastType($definition->name)},")
            ->filter()
            ->implode("\n");

        if ($casts === '') {
            return '';
        }

        return "    protected function casts(): array\n    {\n        return [\n{$casts}\n        ];\n    }";
    }

    private function relationshipMethod(RelationshipDefinition $relationship, EntityDefinition $owner): string
    {
        $eloquentMethod = $relationship->getEloquentMethod();
        $signature = "    public function {$relationship->getMethodName()}(): ".Str::studly($eloquentMethod);

        if ($relationship->type === 'morphTo') {
            $morph = $relationship->getMorphName();
            $arguments = $morph === Str::snake($relationship->getMethodName()) ? '' : "__FUNCTION__, '{$morph}_type', '{$morph}_id'";

            return "{$signature}\n    {\n        return \$this->morphTo({$arguments});\n    }";
        }

        $arguments = "{$relationship->relatedModel}::class";

        if ($relationship->isPolymorphic()) {
            $arguments .= ", '{$relationship->getMorphName()}'";
        }

        // What Eloquent guesses is left out
        [$name, $guessed] = match ($relationship->type) {
            'oneToMany', 'oneToOne' => [$relationship->foreignKey, Str::snake($owner->name).'_'.$owner->getPrimaryKeyName()],
            'manyToOne' => [$relationship->getForeignKeyName(), Str::snake($relationship->getMethodName()).'_'.($relationship->relatedKey ?? 'id')],
            'manyToMany' => [$relationship->pivotTable, RelationshipDefinition::defaultPivotTable($owner->name, $relationship->relatedModel)],
            default => [null, null],
        };
        $pivotKeys = $this->pivotKeys($relationship, $owner);
        if ($name !== null && ($name !== $guessed || $pivotKeys !== '')) {
            $arguments .= ", '{$name}'".$pivotKeys;
        }

        return "{$signature}\n    {\n        return \$this->{$eloquentMethod}({$arguments});\n    }";
    }

    /**
     * The columns of a pivot table that Eloquent would not guess.
     */
    private function pivotKeys(RelationshipDefinition $relationship, EntityDefinition $owner): string
    {
        $related = $relationship->relatedPivotKey;
        if ($relationship->type !== 'manyToMany' || $related === null) {
            return '';
        }

        $guessed = [
            Str::snake($owner->name).'_'.$owner->getPrimaryKeyName(),
            Str::snake($relationship->relatedModel).'_'.($relationship->relatedKey ?? 'id'),
        ];

        return [$relationship->foreignKey, $related] === $guessed ? '' : ", '{$relationship->foreignKey}', '{$related}'";
    }

    private function getParentClass(EntityDefinition $definition): string
    {
        return $definition->hasParent() ? ($definition->parent ?? 'Model') : 'Model';
    }

    /**
     * @return array<int, string>
     */
    private function imports(EntityDefinition $definition, bool $attributes): array
    {
        $imports = ['Illuminate\\Database\\Eloquent\\Factories\\HasFactory'];

        if ($definition->hasSoftDeletes()
            || $definition->getTimestampColumns() !== []
            || $definition->fields->contains(fn (FieldDefinition $field) => $field->getAttributePhpType($definition->name) === 'Carbon')) {
            $imports[] = 'Illuminate\\Support\\Carbon';
        }

        $morphTo = $definition->relationships->contains(fn (RelationshipDefinition $rel) => $rel->type === 'morphTo');
        if (! $definition->hasParent() || $morphTo) {
            $imports[] = 'Illuminate\\Database\\Eloquent\\Model';
        }

        if ($definition->hasSoftDeletes()) {
            $imports[] = 'Illuminate\\Database\\Eloquent\\SoftDeletes';
        }

        if ($definition->relationships->contains(fn (RelationshipDefinition $rel) => in_array($rel->getEloquentMethod(), ['hasMany', 'belongsToMany', 'morphMany'], true))) {
            $imports[] = 'Illuminate\\Database\\Eloquent\\Collection';
        }

        foreach ($definition->relationships as $relationship) {
            $imports[] = 'Illuminate\\Database\\Eloquent\\Relations\\'.Str::studly($relationship->getEloquentMethod());
        }

        foreach ($definition->fields as $field) {
            if ($field->isEnum()) {
                $imports[] = 'App\\Enums\\'.$field->getEnumClass($definition->name);
            }
        }

        if ($attributes) {
            if ($this->tableArguments($definition) !== []) {
                $imports[] = 'Illuminate\\Database\\Eloquent\\Attributes\\Table';
            }
            if ($definition->getFillableFields() !== []) {
                $imports[] = 'Illuminate\\Database\\Eloquent\\Attributes\\Fillable';
            }
        }

        return array_values(array_unique($imports));
    }

    private function generatePhpDoc(EntityDefinition $definition): string
    {
        $lines = ['/**'];
        if ($definition->getPrimaryField() === null) {
            $lines[] = " * @property int \${$definition->getPrimaryKeyName()}";
        }

        foreach ($definition->fields as $field) {
            $nullable = $field->nullable ? '|null' : '';
            $lines[] = " * @property {$field->getAttributePhpType($definition->name)}{$nullable} \${$field->name}";
        }

        foreach ($definition->relationships as $rel) {
            if ($rel->requiresForeignKey()) {
                $nullable = $rel->nullable ? '|null' : '';
                $lines[] = " * @property {$rel->getForeignKeyPhpType()}{$nullable} \${$rel->getForeignKeyName()}";
            }
        }

        foreach ($definition->relationships as $rel) {
            $phpType = match ($rel->getEloquentMethod()) {
                'belongsTo', 'hasOne', 'morphOne' => $rel->relatedModel,
                'hasMany', 'belongsToMany', 'morphMany' => "Collection<int, {$rel->relatedModel}>",
                'morphTo' => 'Model|null',
                default => 'mixed',
            };

            $nullable = $rel->nullable ? '|null' : '';
            $lines[] = " * @property-read {$phpType}{$nullable} \${$rel->getMethodName()}";
        }

        foreach ($definition->getTimestampColumns() as $column) {
            $lines[] = " * @property Carbon|null \${$column}";
        }

        if ($definition->hasSoftDeletes()) {
            $lines[] = ' * @property Carbon|null $deleted_at';
        }

        $lines[] = ' */';

        return implode("\n", $lines);
    }
}
