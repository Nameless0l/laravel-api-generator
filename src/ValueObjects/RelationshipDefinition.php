<?php

declare(strict_types=1);

namespace nameless\CodeGenerator\ValueObjects;

use Illuminate\Support\Str;
use InvalidArgumentException;

final readonly class RelationshipDefinition
{
    public function __construct(
        public string $type,
        public string $relatedModel,
        public string $role,
        public ?string $foreignKey = null,
        public ?string $localKey = null,
        public ?string $pivotTable = null,
        public ?string $morphName = null,
        public ?string $relatedKey = null,
        public ?string $relatedKeyType = null,
        public bool $nullable = false,
        public ?string $relatedTable = null,
        public ?string $relatedPivotKey = null
    ) {
        $this->validateType($type);
        $this->validateRelatedModel($relatedModel);
        $this->validateRole($role);
    }

    /**
     * @return array<string, string|true>
     */
    public function toArray(): array
    {
        return array_filter([
            'type' => $this->type,
            'relatedModel' => $this->relatedModel,
            'role' => $this->role,
            'foreignKey' => $this->foreignKey,
            'localKey' => $this->localKey,
            'pivotTable' => $this->pivotTable,
            'morphName' => $this->morphName,
            'relatedKey' => $this->relatedKey,
            'relatedKeyType' => $this->relatedKeyType,
            'nullable' => $this->nullable ?: null,
            'relatedTable' => $this->relatedTable,
            'relatedPivotKey' => $this->relatedPivotKey,
        ], fn (string|true|null $value) => $value !== null);
    }

    /**
     * @param  array<mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $value = function (string $key) use ($data): ?string {
            $value = $data[$key] ?? null;

            return is_string($value) ? $value : null;
        };

        $type = $value('type');
        $relatedModel = $value('relatedModel');
        $role = $value('role');
        if ($type === null || $relatedModel === null || $role === null) {
            throw new InvalidArgumentException('A relationship needs a type, a related model and a role');
        }

        return new self(
            $type,
            $relatedModel,
            $role,
            $value('foreignKey'),
            $value('localKey'),
            $value('pivotTable'),
            $value('morphName'),
            $value('relatedKey'),
            $value('relatedKeyType'),
            ($data['nullable'] ?? false) === true,
            $value('relatedTable'),
            $value('relatedPivotKey'),
        );
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    public function with(array $changes): self
    {
        return new self(...[...get_object_vars($this), ...$changes]);
    }

    private function validateType(string $type): void
    {
        $allowedTypes = ['oneToOne', 'oneToMany', 'manyToOne', 'manyToMany', 'morphTo', 'morphOne', 'morphMany'];

        if (! in_array($type, $allowedTypes, true)) {
            throw new InvalidArgumentException("Invalid relationship type: {$type}");
        }
    }

    private function validateRelatedModel(string $relatedModel): void
    {
        if (empty(trim($relatedModel))) {
            throw new InvalidArgumentException('Related model cannot be empty');
        }
    }

    private function validateRole(string $role): void
    {
        if (empty(trim($role))) {
            throw new InvalidArgumentException('Role cannot be empty');
        }
    }

    public function getEloquentMethod(): string
    {
        return match ($this->type) {
            'oneToOne' => 'hasOne',
            'oneToMany' => 'hasMany',
            'manyToOne' => 'belongsTo',
            'manyToMany' => 'belongsToMany',
            'morphTo' => 'morphTo',
            'morphOne' => 'morphOne',
            'morphMany' => 'morphMany',
            default => throw new InvalidArgumentException("Unknown relationship type: {$this->type}"),
        };
    }

    public function requiresForeignKey(): bool
    {
        return $this->type === 'manyToOne';
    }

    public function isPolymorphic(): bool
    {
        return in_array($this->type, ['morphTo', 'morphOne', 'morphMany'], true);
    }

    public function getMorphName(): string
    {
        if ($this->morphName !== null) {
            return $this->morphName;
        }

        return $this->type === 'morphTo'
            ? Str::snake($this->role)
            : Str::snake(Str::singular($this->relatedModel)).'able';
    }

    public function getForeignKeyName(): string
    {
        if ($this->foreignKey !== null) {
            return $this->foreignKey;
        }

        return Str::snake($this->role).'_'.($this->relatedKey ?? 'id');
    }

    public static function defaultPivotTable(string $modelA, string $modelB): string
    {
        return collect([Str::snake($modelA), Str::snake($modelB)])->sort()->implode('_');
    }

    public function getRelatedTable(): string
    {
        return $this->relatedTable ?? EntityDefinition::conventionalTable($this->relatedModel);
    }

    /**
     * The column of a pivot table that holds the key of the related model.
     */
    public function getRelatedPivotKey(): string
    {
        return $this->relatedPivotKey ?? Str::snake($this->relatedModel).'_'.($this->relatedKey ?? 'id');
    }

    /**
     * The columns the relation adds to the table of its entity.
     *
     * @return array<int, string>
     */
    public function getColumnNames(): array
    {
        return match (true) {
            $this->requiresForeignKey() => [$this->getForeignKeyName()],
            $this->type === 'morphTo' => ["{$this->getMorphName()}_id", "{$this->getMorphName()}_type"],
            default => [],
        };
    }

    /**
     * A declared key may be named id too, `id: uuid primary` for example.
     */
    public function referencesCustomKey(): bool
    {
        return $this->relatedKey !== null && ($this->relatedKey !== 'id' || $this->relatedKeyType !== null);
    }

    /**
     * The type of the column that holds the key of the related model. MySQL
     * wants the exact type of that key, signed or not. An auto-increment key,
     * whatever its name, has the type `id`.
     */
    public function getForeignKeyColumnType(): string
    {
        return match (true) {
            ! $this->referencesCustomKey(), $this->relatedKeyType === 'id' => 'foreignId',
            in_array($this->relatedKeyType, ['integer', 'int'], true) => 'integer',
            $this->relatedKeyType === 'bigint' => 'bigInteger',
            in_array($this->relatedKeyType, ['uuid', 'UUID'], true) => 'uuid',
            default => 'string',
        };
    }

    public function getForeignKeyPhpType(): string
    {
        return in_array($this->getForeignKeyColumnType(), ['uuid', 'string'], true) ? 'string' : 'int';
    }

    public function getMethodName(): string
    {
        return Str::camel($this->role);
    }
}
