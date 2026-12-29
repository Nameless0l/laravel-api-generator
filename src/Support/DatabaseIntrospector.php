<?php

declare(strict_types=1);

namespace nameless\CodeGenerator\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use nameless\CodeGenerator\ValueObjects\EntityDefinition;
use nameless\CodeGenerator\ValueObjects\FieldDefinition;
use nameless\CodeGenerator\ValueObjects\RelationshipDefinition;

/**
 * Reads the project database schema and turns existing tables into
 * EntityDefinition objects, so a complete API can be generated from
 * a legacy database with a single command.
 *
 * @phpstan-type Column array{name: string, type: string, nullable: bool, unique: bool, default: ?string, rules: array<int, string>, enum: array<int, string>, auto_increment: bool}
 */
class DatabaseIntrospector
{
    /**
     * System tables we never want to expose as user entities.
     *
     * @var array<int, string>
     */
    public const HIDDEN_TABLES = [
        'migrations',
        'password_reset_tokens',
        'password_resets',
        'failed_jobs',
        'jobs',
        'job_batches',
        'cache',
        'cache_locks',
        'sessions',
        'personal_access_tokens',
    ];

    /**
     * Tables skipped by default because generating them would overwrite
     * application files (e.g. App\Models\User). They are still generated
     * when explicitly requested via --tables=.
     *
     * @var array<int, string>
     */
    public const PROTECTED_TABLES = ['users'];

    /** @var array<int, array{code: string, message: string}> */
    private array $warnings = [];

    /**
     * @return array<int, array{name: string, columns: int}>
     */
    public function listTables(): array
    {
        $result = [];
        foreach ($this->getAllTableNames() as $name) {
            if (in_array($name, self::HIDDEN_TABLES, true)) {
                continue;
            }
            $result[] = [
                'name' => $name,
                'columns' => count(Schema::getColumnListing($name)),
            ];
        }

        return $result;
    }

    /**
     * The columns come without the id, an auto-increment key and the timestamps.
     *
     * @return array{table: string, primary_key: ?Column, columns: array<int, Column>, soft_deletes: bool}
     */
    public function describeTable(string $table): array
    {
        $skip = ['id', 'created_at', 'updated_at', 'deleted_at'];
        $columns = collect($this->getColumns($table));
        $keyColumns = $this->getPrimaryKeyColumns($table);

        return [
            'table' => $table,
            'primary_key' => count($keyColumns) === 1 ? $columns->firstWhere('name', $keyColumns[0]) : null,
            'columns' => $columns->reject(fn (array $col) => $col['auto_increment'] || in_array($col['name'], $skip, true))->values()->all(),
            'soft_deletes' => $columns->contains('name', 'deleted_at'),
        ];
    }

    /**
     * Tables left out of the last build, with the reason.
     *
     * @return array<int, array{code: string, message: string}>
     */
    public function getWarnings(): array
    {
        return $this->warnings;
    }

    /**
     * Build EntityDefinition objects for the given tables (or every
     * non-system table when $onlyTables is null).
     *
     * Detected foreign keys become belongsTo relationships (with the
     * matching hasMany added on the parent when it is generated too),
     * and pure pivot tables become belongsToMany relationships instead
     * of entities.
     *
     * @param  array<int, string>|null  $onlyTables
     * @param  array<string, mixed>  $options  merged into each entity's options
     * @return Collection<int, EntityDefinition>
     */
    public function buildEntityDefinitions(?array $onlyTables = null, array $options = []): Collection
    {
        $this->warnings = [];

        $allTables = array_values(array_filter(
            $this->getAllTableNames(),
            fn (string $t) => ! in_array($t, self::HIDDEN_TABLES, true)
        ));

        if ($onlyTables !== null) {
            $selected = array_values(array_intersect($allTables, $onlyTables));
        } else {
            $selected = array_values(array_filter(
                $allTables,
                fn (string $t) => ! in_array($t, self::PROTECTED_TABLES, true)
            ));
        }

        $tables = $this->readTables($allTables);

        // First pass: split pivot tables from real entities.
        $pivotTables = [];
        $entityTables = [];
        foreach ($selected as $table) {
            $pivot = $this->detectPivotTable($tables[$table]);
            if ($pivot !== null) {
                $pivotTables[$table] = $pivot;
            } elseif ($tables[$table]['key'] === null) {
                $this->warnings[] = [
                    'code' => 'table_left_out',
                    'message' => "{$table} was left out: {$tables[$table]['problem']}. Eloquent needs a key of one column that belongs to the table: add an auto-increment id, or write this resource by hand.",
                ];
            } else {
                $entityTables[] = $table;
            }
        }

        // Second pass: build raw entity data (fields + belongsTo relations).
        /** @var array<string, array{name: string, fields: array<int, FieldDefinition>, relations: array<int, RelationshipDefinition>, options: array<string, mixed>}> $entities */
        $entities = [];
        foreach ($entityTables as $table) {
            $entities[$this->tableToModelName($table)] = $this->buildRawEntity($table, $tables);
        }

        // Third pass: add inverse hasMany relations on parents that are generated too.
        foreach ($entities as $childName => $child) {
            foreach ($child['relations'] as $relation) {
                if ($relation->type !== 'manyToOne' || ! isset($entities[$relation->relatedModel])) {
                    continue;
                }
                $role = Str::camel(Str::plural($childName));
                if ($this->hasRole($entities[$relation->relatedModel]['relations'], $role)) {
                    continue;
                }
                $entities[$relation->relatedModel]['relations'][] = new RelationshipDefinition(
                    type: 'oneToMany',
                    relatedModel: $childName,
                    role: $role,
                    foreignKey: $relation->foreignKey
                );
            }
        }

        // Fourth pass: pivot tables become belongsToMany on both sides.
        foreach ($pivotTables as $pivotTable => [$sideA, $sideB]) {
            foreach ([[$sideA, $sideB], [$sideB, $sideA]] as [$own, $other]) {
                $model = $this->tableToModelName($own['table']);
                $related = $this->tableToModelName($other['table']);
                $role = Str::camel(Str::plural($related));

                if (isset($entities[$model]) && ! $this->hasRole($entities[$model]['relations'], $role)) {
                    $entities[$model]['relations'][] = new RelationshipDefinition(...[
                        'type' => 'manyToMany',
                        'relatedModel' => $related,
                        'role' => $role,
                        'foreignKey' => $own['column'],
                        'pivotTable' => $pivotTable,
                        'relatedPivotKey' => $other['column'],
                        ...$this->describeParent($other['table'], $tables),
                    ]);
                }
            }
        }

        $definitions = collect($entities)->map(fn (array $entity) => new EntityDefinition(
            name: $entity['name'],
            fields: collect($entity['fields']),
            relationships: collect($entity['relations']),
            options: array_merge($options, $entity['options'])
        ))->values();

        return EntitySorter::sortByDependencies($definitions);
    }

    /**
     * The columns, the foreign keys and the primary key of each table. The key is
     * null, and the problem says why, when Eloquent cannot work with it.
     *
     * @param  array<int, string>  $names
     * @return array<string, array{columns: array<int, Column>, foreignKeys: array<string, string>, key: ?Column, problem: string}>
     */
    private function readTables(array $names): array
    {
        $tables = [];
        foreach ($names as $name) {
            $columns = $this->getColumns($name);
            $foreignKeys = $this->getForeignKeys($name, $names, $columns);
            $keyColumns = $this->getPrimaryKeyColumns($name);
            $key = count($keyColumns) === 1 ? collect($columns)->firstWhere('name', $keyColumns[0]) : null;

            $shared = $key !== null && isset($foreignKeys[$key['name']]);
            $tables[$name] = [
                'columns' => $columns,
                'foreignKeys' => $foreignKeys,
                'key' => $shared ? null : $key,
                'problem' => match (true) {
                    $shared => "its primary key {$keyColumns[0]} is also a foreign key",
                    $keyColumns === [] => 'it has no primary key',
                    default => 'its primary key has several columns ('.implode(', ', $keyColumns).')',
                },
            ];
        }

        // A relation needs a model on the other side
        return array_map(function (array $table) use ($tables) {
            $table['foreignKeys'] = array_filter($table['foreignKeys'], fn (string $parent) => ($tables[$parent]['key'] ?? null) !== null);

            return $table;
        }, $tables);
    }

    /**
     * What a relation has to know of the table it points at, where Eloquent would guess wrong.
     *
     * @param  array<string, array{columns: array<int, Column>, foreignKeys: array<string, string>, key: ?Column, problem: string}>  $tables
     * @return array{relatedKey?: string, relatedKeyType?: string, relatedTable?: string}
     */
    private function describeParent(string $table, array $tables): array
    {
        $key = $tables[$table]['key'] ?? null;
        $parent = [];

        if ($key !== null && (! $key['auto_increment'] || $key['name'] !== 'id')) {
            $parent['relatedKey'] = $key['name'];
            $parent['relatedKeyType'] = $key['auto_increment'] ? 'id' : $this->fieldFrom($key, primary: true)->getKeyColumnType();
        }
        if ($table !== EntityDefinition::conventionalTable($this->tableToModelName($table))) {
            $parent['relatedTable'] = $table;
        }

        return $parent;
    }

    /**
     * @param  array<string, array{columns: array<int, Column>, foreignKeys: array<string, string>, key: ?Column, problem: string}>  $tables
     * @return array{name: string, fields: array<int, FieldDefinition>, relations: array<int, RelationshipDefinition>, options: array<string, mixed>}
     */
    private function buildRawEntity(string $table, array $tables): array
    {
        ['columns' => $columns, 'foreignKeys' => $foreignKeys, 'key' => $key] = $tables[$table];
        $names = array_column($columns, 'name');
        $timestamps = array_values(array_intersect(['created_at', 'updated_at'], $names));
        $incrementing = $key !== null && $key['auto_increment'] ? $key['name'] : null;
        $skip = [...$timestamps, 'deleted_at', $incrementing];

        $fields = [];
        $relations = [];

        foreach ($columns as $column) {
            $morphName = Str::beforeLast($column['name'], '_id');
            if ($morphName === $column['name'] || ! in_array("{$morphName}_type", $names, true)) {
                continue;
            }

            $relations[] = new RelationshipDefinition(
                type: 'morphTo',
                relatedModel: Str::studly($morphName),
                role: Str::camel($morphName),
                morphName: $morphName,
                relatedKeyType: in_array($column['type'], ['uuid', 'string'], true) ? $column['type'] : null
            );
            array_push($skip, "{$morphName}_id", "{$morphName}_type");
        }

        foreach ($columns as $column) {
            $name = $column['name'];
            if (in_array($name, $skip, true)) {
                continue;
            }

            if (! isset($foreignKeys[$name])) {
                $fields[] = $this->fieldFrom($column, primary: $name === ($key['name'] ?? null));

                continue;
            }

            $parent = $this->describeParent($foreignKeys[$name], $tables);
            $relations[] = new RelationshipDefinition(...[
                'type' => 'manyToOne',
                'relatedModel' => $this->tableToModelName($foreignKeys[$name]),
                'role' => Str::camel(Str::beforeLast(Str::beforeLast($name, '_'.($parent['relatedKey'] ?? 'id')), '_id')),
                'foreignKey' => $name,
                'nullable' => $column['nullable'],
                ...$parent,
            ]);
        }

        $model = $this->tableToModelName($table);
        $options = ['soft_deletes' => in_array('deleted_at', $names, true)];
        if ($table !== EntityDefinition::conventionalTable($model)) {
            $options['table'] = $table;
        }
        if ($incrementing !== null && $incrementing !== 'id') {
            $options['primary_key'] = $incrementing;
        }
        if (count($timestamps) < 2) {
            $options['timestamps'] = $timestamps;
        }

        return ['name' => $model, 'fields' => $fields, 'relations' => $relations, 'options' => $options];
    }

    /**
     * @param  Column  $column
     */
    private function fieldFrom(array $column, bool $primary): FieldDefinition
    {
        return new FieldDefinition(
            name: $column['name'],
            type: $column['type'],
            nullable: ! $primary && $column['nullable'],
            unique: ! $primary && $column['unique'],
            default: $primary ? null : $column['default'],
            validationRules: $column['rules'],
            attributes: array_filter(['enum' => $column['enum'], 'primary' => $primary])
        );
    }

    /**
     * A pivot table is a table whose non-timestamp columns are exactly two
     * foreign keys (an auto-increment key is tolerated).
     *
     * @param  array{columns: array<int, Column>, foreignKeys: array<string, string>, key: ?Column, problem: string}  $table
     * @return array{0: array{table: string, column: string}, 1: array{table: string, column: string}}|null the two referenced tables, each with the column that points at it
     */
    private function detectPivotTable(array $table): ?array
    {
        $sides = [];
        foreach ($table['columns'] as $column) {
            $name = $column['name'];
            if ($column['auto_increment'] || in_array($name, ['id', 'created_at', 'updated_at', 'deleted_at'], true)) {
                continue;
            }
            if (! isset($table['foreignKeys'][$name])) {
                return null;
            }
            $sides[] = ['table' => $table['foreignKeys'][$name], 'column' => $name];
        }

        return count($sides) === 2 ? [$sides[0], $sides[1]] : null;
    }

    /**
     * Map of foreign key column => referenced table.
     *
     * Uses real constraint metadata, and always complements it with the
     * `<singular>_id` naming convention so databases without declared
     * constraints (common on legacy MySQL/MyISAM) still work. A constraint
     * toward another column than the primary key is left out: Eloquent joins on the key.
     *
     * @param  array<int, string>  $allTables
     * @param  array<int, Column>|null  $columns  those of the table, when already read
     * @return array<string, string>
     */
    public function getForeignKeys(string $table, array $allTables, ?array $columns = null): array
    {
        $map = [];

        try {
            /** @var array<int, array{columns: array<int, string>, foreign_table: string, foreign_columns: array<int, ?string>}> $constraints */
            $constraints = Schema::getForeignKeys($table);
            foreach ($constraints as $constraint) {
                if (count($constraint['columns']) === 1) {
                    $referenced = array_map('strtolower', array_filter($constraint['foreign_columns']));
                    $key = array_map('strtolower', $this->getPrimaryKeyColumns($constraint['foreign_table']));
                    $map[$constraint['columns'][0]] = $referenced === [] || $referenced === $key ? $constraint['foreign_table'] : null;
                }
            }
        } catch (\Throwable) {
            // best effort, fall through to the naming convention
        }

        foreach ($columns ?? $this->getColumns($table) as ['name' => $column, 'auto_increment' => $counter]) {
            if ($counter || array_key_exists($column, $map) || ! str_ends_with($column, '_id')) {
                continue;
            }
            $base = Str::beforeLast($column, '_id');
            foreach ([Str::plural($base), $base] as $candidate) {
                if ($candidate !== $table && in_array($candidate, $allTables, true)) {
                    $map[$column] = $candidate;
                    break;
                }
            }
        }

        return array_filter($map);
    }

    /**
     * The columns a request can write: those the database computes are left out.
     *
     * @return array<int, Column>
     */
    public function getColumns(string $table): array
    {
        /** @var array<int, array{name: string, type_name?: string, type: string, nullable: bool, default: mixed, auto_increment?: bool, generation?: ?array<string, ?string>}> $columns */
        $columns = Schema::getColumns($table);
        $driver = Schema::getConnection()->getDriverName();
        $unique = $this->getUniqueColumns($table);
        $identity = $driver === 'pgsql' ? $this->getIdentityColumns($table) : [];

        return collect($columns)
            ->filter(fn (array $col) => ($col['generation'] ?? null) === null)
            ->map(function (array $col) use ($driver, $unique, $identity) {
                $type = TypeNormalizer::fromDatabaseType(str_starts_with($col['type'], 'tinyint(1)') ? $col['type'] : $col['type_name'] ?? $col['type']);

                return [
                    'name' => $col['name'],
                    'type' => $type,
                    'nullable' => (bool) $col['nullable'],
                    'unique' => in_array($col['name'], $unique, true),
                    'default' => TypeNormalizer::databaseDefault(is_scalar($col['default']) ? (string) $col['default'] : null, $type, $driver),
                    'rules' => TypeNormalizer::databaseSizeRules($col['type'], $driver),
                    'enum' => TypeNormalizer::databaseEnumValues($col['type']),
                    'auto_increment' => ($col['auto_increment'] ?? false) || in_array($col['name'], $identity, true),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private function getPrimaryKeyColumns(string $table): array
    {
        /** @var array<int, array{columns: array<int, string>, primary: bool}> $indexes */
        $indexes = Schema::getIndexes($table);

        return collect($indexes)->firstWhere('primary', true)['columns'] ?? [];
    }

    /**
     * Laravel tells the serial columns of PostgreSQL, not the identity ones.
     *
     * @return array<int, string>
     */
    private function getIdentityColumns(string $table): array
    {
        return array_column(
            Schema::getConnection()->select("select column_name from information_schema.columns where table_schema = current_schema() and table_name = ? and is_identity = 'YES'", [$table]),
            'column_name'
        );
    }

    /**
     * The columns with a unique index of their own.
     *
     * @return array<int, string>
     */
    private function getUniqueColumns(string $table): array
    {
        /** @var array<int, array{columns: array<int, string>, unique: bool, primary: bool}> $indexes */
        $indexes = Schema::getIndexes($table);

        return collect($indexes)
            ->filter(fn (array $index) => $index['unique'] && ! $index['primary'] && count($index['columns']) === 1)
            ->map(fn (array $index) => $index['columns'][0])
            ->values()
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public function getAllTableNames(): array
    {
        /** @var array<int, array{name: string}> $tables */
        $tables = Schema::getTables();

        return collect($tables)->pluck('name')->all();
    }

    public function tableToModelName(string $table): string
    {
        return Str::studly(Str::singular($table));
    }

    /**
     * @param  array<int, RelationshipDefinition>  $relations
     */
    private function hasRole(array $relations, string $role): bool
    {
        foreach ($relations as $relation) {
            if ($relation->role === $role) {
                return true;
            }
        }

        return false;
    }
}
