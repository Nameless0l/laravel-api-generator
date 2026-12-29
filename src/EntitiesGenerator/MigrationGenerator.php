<?php

declare(strict_types=1);

namespace nameless\CodeGenerator\EntitiesGenerator;

use Illuminate\Support\Facades\File;
use nameless\CodeGenerator\Support\Workspace;
use nameless\CodeGenerator\ValueObjects\EntityDefinition;
use nameless\CodeGenerator\ValueObjects\FieldDefinition;
use nameless\CodeGenerator\ValueObjects\RelationshipDefinition;

class MigrationGenerator extends AbstractGenerator
{
    /**
     * Offset added to each generated migration timestamp so migrations
     * created in the same second keep their generation order (parents
     * before children, pivots last), which foreign keys rely on.
     */
    private static int $sequence = 0;

    public function getType(): string
    {
        return 'Migration';
    }

    /**
     * Skipped when the entity is generated from an existing database
     * (--from-database without --with-migrations).
     */
    public function supports(EntityDefinition $definition): bool
    {
        return ! $definition->skipsMigration();
    }

    public static function nextTimestamp(): string
    {
        return date('Y_m_d_His', time() + self::$sequence++);
    }

    public function getOutputPath(EntityDefinition $definition): string
    {
        $tableName = $definition->getTableName();

        // Check if a migration for this table already exists
        $existing = $this->findExistingMigration($tableName);
        if ($existing !== null) {
            return $existing;
        }

        $timestamp = self::nextTimestamp();

        return database_path("migrations/{$timestamp}_create_{$tableName}_table.php");
    }

    public function render(EntityDefinition $definition, Workspace $workspace): void
    {
        $table = $definition->getTableName();
        $existing = $workspace->glob(database_path("migrations/*_create_{$table}_table.php"));
        $path = $existing[0] ?? database_path("migrations/{$workspace->migrationTimestamp()}_create_{$table}_table.php");

        $workspace->put($path, $this->generateContent($definition), $this->getType(), $definition->name);
    }

    /**
     * Find an existing migration file for the given table name.
     */
    private function findExistingMigration(string $tableName): ?string
    {
        $migrationsPath = database_path('migrations');
        if (! File::isDirectory($migrationsPath)) {
            return null;
        }

        $pattern = $migrationsPath.DIRECTORY_SEPARATOR."*_create_{$tableName}_table.php";
        $files = glob($pattern);

        if ($files !== false && count($files) > 0) {
            return $files[0];
        }

        return null;
    }

    protected function generateContent(EntityDefinition $definition): string
    {
        return $this->processStub($definition);
    }

    protected function getStubName(): string
    {
        return 'migrations';
    }

    /**
     * @return array<string, string>
     */
    protected function getReplacements(EntityDefinition $definition): array
    {
        $key = $definition->getOwnIncrementingKey();
        $idColumn = $definition->getPrimaryField() === null ? '            $table->id('.($key === null ? '' : "'{$key}'").');' : '';
        $timestamps = $definition->getTimestampColumns();
        $fields = $this->generateFields($definition);
        $softDeletes = $definition->hasSoftDeletes() ? '            $table->softDeletes();' : '';
        $foreignKeys = $this->generateForeignKeys($definition);

        // columns feeds the 4.0 stub, the other keys stubs published before it
        return [
            'tableName' => $definition->getTableName(),
            'columns' => implode("\n", array_filter([
                $idColumn,
                $fields,
                ...(count($timestamps) === 2
                    ? ['            $table->timestamps();']
                    : array_map(fn (string $column) => "            \$table->timestamp('{$column}')->nullable();", $timestamps)),
                $softDeletes,
                $foreignKeys,
            ])),
            'idColumn' => $idColumn,
            'fields' => ltrim($fields),
            'foreignKeys' => $foreignKeys,
            'softDeletes' => $softDeletes,
        ];
    }

    private function generateFields(EntityDefinition $definition): string
    {
        $fields = $definition->fields->reject(fn (FieldDefinition $field) => $field->wasAdded())->map(
            fn (FieldDefinition $field) => '            '.self::columnDefinition($field)
        )->toArray();

        return implode("\n", $fields);
    }

    public static function columnDefinition(FieldDefinition $field): string
    {
        $modifiers = '';
        if ($field->isPrimary()) {
            $modifiers .= '->primary()';
        }
        if ($field->nullable) {
            $modifiers .= '->nullable()';
        }
        if ($field->unique && ! $field->isPrimary()) {
            $modifiers .= '->unique()';
        }
        if ($field->default !== null) {
            $modifiers .= $field->defaultsToNow() ? '->useCurrent()' : '->default('.var_export($field->default, true).')';
        }

        if ($field->isEnum()) {
            // Laravel puts these values between quotes without escaping them.
            $values = implode(', ', array_map(fn (string $value) => var_export(str_replace("'", "''", $value), true), $field->getEnumValues()));

            return "\$table->enum('{$field->name}', [{$values}]){$modifiers};";
        }

        $arguments = implode(', ', ["'{$field->name}'", ...$field->getColumnArguments()]);

        return "\$table->{$field->getDatabaseType()}({$arguments}){$modifiers};";
    }

    /**
     * The lines that create a column with the key of the related model.
     */
    public static function foreignKeyDefinition(RelationshipDefinition $rel, string $column): string
    {
        $type = $rel->getForeignKeyColumnType();
        $table = $rel->getRelatedTable();
        [$nullable, $onDelete] = $rel->nullable ? ['->nullable()', 'nullOnDelete'] : ['', 'cascadeOnDelete'];

        if ($type === 'foreignId') {
            $references = $rel->referencesCustomKey() ? "'{$table}', '{$rel->relatedKey}'" : "'{$table}'";

            return "            \$table->foreignId('{$column}'){$nullable}->constrained({$references})->{$onDelete}();";
        }

        return "            \$table->{$type}('{$column}'){$nullable};\n".
            "            \$table->foreign('{$column}')->references('{$rel->relatedKey}')->on('{$table}')->{$onDelete}();";
    }

    private static function morphDefinition(RelationshipDefinition $rel): string
    {
        $name = $rel->getMorphName();

        return match ($rel->relatedKeyType) {
            'uuid' => "            \$table->nullableUuidMorphs('{$name}');",
            'string' => "            \$table->string('{$name}_type')->nullable();\n".
                "            \$table->string('{$name}_id')->nullable();\n".
                "            \$table->index(['{$name}_type', '{$name}_id']);",
            default => "            \$table->nullableMorphs('{$name}');",
        };
    }

    private function generateForeignKeys(EntityDefinition $definition): string
    {
        $foreignKeys = $definition->relationships
            ->filter(fn (RelationshipDefinition $rel) => $rel->requiresForeignKey())
            ->map(fn (RelationshipDefinition $rel) => self::foreignKeyDefinition($rel, $rel->getForeignKeyName()))
            ->toArray();

        $morphs = $definition->relationships
            ->filter(fn (RelationshipDefinition $rel) => $rel->type === 'morphTo')
            ->map(fn (RelationshipDefinition $rel) => self::morphDefinition($rel))
            ->toArray();

        return implode("\n", array_merge($foreignKeys, $morphs));
    }
}
