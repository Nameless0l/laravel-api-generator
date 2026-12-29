<?php

declare(strict_types=1);

namespace nameless\CodeGenerator\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use nameless\CodeGenerator\EntitiesGenerator\DTOGenerator;
use nameless\CodeGenerator\EntitiesGenerator\EnumGenerator;
use nameless\CodeGenerator\EntitiesGenerator\McpToolGenerator;
use nameless\CodeGenerator\EntitiesGenerator\MigrationGenerator;
use nameless\CodeGenerator\EntitiesGenerator\RequestGenerator;
use nameless\CodeGenerator\Exceptions\CodeGeneratorException;
use nameless\CodeGenerator\Support\PhpImports;
use nameless\CodeGenerator\Support\StubLoader;
use nameless\CodeGenerator\Support\Workspace;
use nameless\CodeGenerator\Support\WorkspaceFactory;
use nameless\CodeGenerator\ValueObjects\EntityDefinition;
use nameless\CodeGenerator\ValueObjects\FieldDefinition;

/**
 * Adds fields to an already generated entity without regenerating it,
 * so manual changes in the existing files survive: incremental migration,
 * then in-place patches of fillable/casts/PHPDoc, validation rules,
 * factory definition, resource fields, DTO properties and MCP tools.
 */
class EntityEvolutionService
{
    private const FILLABLE = '/(protected \$fillable = \[|#\[Fillable\(\[)([^\]]*)\]/s';

    private const MORPH_TO = '/function (\w+)\(\)[^{]*\{[^}]*\$this->morphTo\(\)/';

    /** @var array<int, string> */
    private array $changed = [];

    /** @var array<int, string> */
    private array $warnings = [];

    private string $table = '';

    public function __construct(
        private readonly StubLoader $stubLoader,
        private readonly WorkspaceFactory $workspaces
    ) {}

    /**
     * Writes immediately unless a workspace is given.
     *
     * @param  Collection<int, FieldDefinition>  $fields
     * @return array{changed: array<int, string>, warnings: array<int, string>}
     */
    public function addFields(string $name, Collection $fields, ?Workspace $workspace = null, ?string $table = null): array
    {
        if (! preg_match(EntityDefinition::NAME_PATTERN, $name)) {
            throw CodeGeneratorException::invalidEntityName($name);
        }

        $this->changed = [];
        $this->warnings = [];
        $this->table = $table ?? EntityDefinition::conventionalTable($name);
        $target = $workspace ?? $this->workspaces->make();

        $modelPath = app_path("Models/{$name}.php");
        if (! $target->exists($modelPath)) {
            throw CodeGeneratorException::fileNotFound($modelPath);
        }

        $existing = $this->existingColumns($target->get($modelPath));
        $fields = $fields->reject(fn (FieldDefinition $f) => in_array($f->name, $existing, true))->values();

        if ($fields->isEmpty()) {
            $this->warnings[] = 'All requested fields already exist on the model; nothing to do.';

            return ['changed' => [], 'warnings' => $this->warnings];
        }

        $this->createMigration($target, $name, $fields);
        $required = $fields->filter(fn (FieldDefinition $f) => ! $f->nullable && $f->default === null)->map(fn (FieldDefinition $f) => $f->name);
        if ($required->isNotEmpty()) {
            $this->warnings[] = $required->implode(', ').': required and without a default, so the migration fails on PostgreSQL and SQLite when the table already has rows. Make the column nullable or give it a default in the migration.';
        }
        $this->generateEnums($target, $name, $fields);
        $this->patchModel($target, $name, $modelPath, $fields);
        $this->patchRequests($target, $name, $fields);
        $this->patchAfterReturnArray(
            $target,
            $name,
            'Factory',
            database_path("factories/{$name}Factory.php"),
            'definition',
            $fields->map(fn (FieldDefinition $f) => "            '{$f->name}' => {$f->getFakeValue($name)},"),
            $this->enumClasses($name, $fields)
        );
        $this->patchAfterReturnArray(
            $target,
            $name,
            'Resource',
            app_path("Http/Resources/{$name}Resource.php"),
            'toArray',
            $fields->map(fn (FieldDefinition $f) => "            '{$f->name}' => \$this->{$f->name},")
        );

        $this->patchDto($target, $name, $fields);
        $this->patchMcpTools($target, $name, $fields);

        $this->warnings[] = 'Generated tests were not patched: new required fields may break the create/update tests.';

        if ($workspace === null) {
            $target->commit();
        }

        return ['changed' => array_values(array_unique($this->changed)), 'warnings' => $this->warnings];
    }

    /**
     * @return array<int, string>
     */
    private function existingColumns(string $modelContent): array
    {
        preg_match(self::FILLABLE, $modelContent, $fillable);
        preg_match_all("/'([^']+)'/", $fillable[2] ?? '', $names);
        preg_match_all(self::MORPH_TO, $modelContent, $relations);

        return [
            ...$names[1],
            ...collect($relations[1])->flatMap(fn (string $relation) => [Str::snake($relation).'_id', Str::snake($relation).'_type']),
        ];
    }

    /**
     * @param  Collection<int, FieldDefinition>  $fields
     */
    private function createMigration(Workspace $workspace, string $entity, Collection $fields): void
    {
        $columns = $fields
            ->map(fn (FieldDefinition $f) => '            '.MigrationGenerator::columnDefinition($f))
            ->implode("\n");
        $dropColumns = $fields
            ->map(fn (FieldDefinition $f) => "'{$f->name}'")
            ->implode(', ');

        $content = $this->stubLoader->load('migration.add-fields', [
            'tableName' => $this->table,
            'columns' => $columns,
            'dropColumns' => $dropColumns,
            'dropIndexes' => $fields
                ->filter(fn (FieldDefinition $f) => $f->unique)
                ->map(fn (FieldDefinition $f) => "\n            \$table->dropUnique(['{$f->name}']);")
                ->implode(''),
        ]);

        $slug = $fields->count() === 1
            ? $fields->first()?->name
            : 'fields';
        $path = database_path('migrations/'.$workspace->migrationTimestamp()."_add_{$slug}_to_{$this->table}_table.php");

        $workspace->put($path, $content, 'Migration', $entity);
        $this->changed[] = $path;
    }

    /**
     * @param  Collection<int, FieldDefinition>  $fields
     */
    private function generateEnums(Workspace $workspace, string $entity, Collection $fields): void
    {
        foreach ($fields as $field) {
            if (! $field->isEnum()) {
                continue;
            }

            $class = $field->getEnumClass($entity);
            $path = app_path("Enums/{$class}.php");

            $workspace->put($path, EnumGenerator::source($class, $field->getEnumValues()), 'Enum', $entity);
            $this->changed[] = $path;
        }
    }

    /**
     * @param  Collection<int, FieldDefinition>  $fields
     * @return array<int, string>
     */
    private function enumClasses(string $entity, Collection $fields): array
    {
        return $fields
            ->filter(fn (FieldDefinition $f) => $f->isEnum())
            ->map(fn (FieldDefinition $f) => 'App\\Enums\\'.$f->getEnumClass($entity))
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, FieldDefinition>  $fields
     */
    private function patchModel(Workspace $workspace, string $entity, string $modelPath, Collection $fields): void
    {
        $content = $workspace->get($modelPath);

        $entries = $fields->map(fn (FieldDefinition $f) => "'{$f->name}'")->implode(', ');
        $patched = preg_replace_callback(
            self::FILLABLE,
            fn (array $m) => $m[1].rtrim($m[2]).(trim($m[2]) === '' ? '' : ', ').$entries.']',
            $content,
            1,
            $count
        );

        if ($patched === null || $count === 0) {
            $this->warnings[] = basename($modelPath).': neither $fillable nor #[Fillable] found, model left untouched.';

            return;
        }

        $casts = $fields
            ->filter(fn (FieldDefinition $f) => $f->getCastType($entity) !== null)
            ->map(fn (FieldDefinition $f) => "            '{$f->name}' => {$f->getCastType($entity)},");
        $content = $casts->isEmpty() ? $patched : $this->patchCasts($patched, $casts->implode("\n"));

        $phpdocLines = $fields->map(function (FieldDefinition $f) use ($entity) {
            $nullable = $f->nullable ? '|null' : '';

            return " * @property {$f->getAttributePhpType($entity)}{$nullable} \${$f->name}";
        })->implode("\n");

        if (preg_match('/\/\*\*\R(?: \* @property[^\r\n]*\R)+/', $content)) {
            $content = (string) preg_replace_callback(
                '/((?: \* @property[^\r\n]*\R)+)( \*\/)/',
                fn (array $m) => $m[1].$phpdocLines."\n".$m[2],
                $content,
                1
            );
        }

        $dates = $fields->contains(fn (FieldDefinition $f) => in_array($f->type, ['date', 'datetime', 'timestamp'], true));
        $imports = [...$this->enumClasses($entity, $fields), ...($dates ? ['Illuminate\\Support\\Carbon'] : [])];

        $workspace->put($modelPath, PhpImports::add($content, $imports), 'Model', $entity);
        $this->changed[] = $modelPath;
    }

    /**
     * Adds to casts(), to a $casts property written before 4.0, or creates casts().
     */
    private function patchCasts(string $content, string $lines): string
    {
        if (preg_match('/protected function casts\(\): array\s*\{\s*return \[\R/', $content)) {
            return (string) preg_replace_callback(
                '/(protected function casts\(\): array\s*\{\s*return \[\R)/',
                fn (array $m) => $m[1].$lines."\n",
                $content,
                1
            );
        }

        if (preg_match('/protected \$casts = \[\R/', $content)) {
            return (string) preg_replace_callback(
                '/(protected \$casts = \[\R)/',
                fn (array $m) => $m[1].preg_replace('/^    /m', '', $lines)."\n",
                $content,
                1
            );
        }

        $method = "    protected function casts(): array\n    {\n        return [\n{$lines}\n        ];\n    }";

        if (preg_match('/^    public function /m', $content, $m, PREG_OFFSET_CAPTURE)) {
            return substr_replace($content, $method."\n\n", (int) $m[0][1], 0);
        }

        $close = (int) strrpos($content, '}');

        return rtrim(substr($content, 0, $close))."\n\n".$method."\n}\n";
    }

    /**
     * @param  Collection<int, string>  $lines
     * @param  array<int, string>  $imports
     */
    private function patchAfterReturnArray(Workspace $workspace, string $entity, string $kind, string $path, string $method, Collection $lines, array $imports = []): void
    {
        if (! $workspace->exists($path)) {
            $this->warnings[] = basename($path).': file not found, skipped.';

            return;
        }

        $content = $workspace->get($path);
        $pattern = '/(function '.$method.'\([^)]*\)(?::\s*array)?\s*\{\s*return \[\R)/';

        $patched = preg_replace($pattern, '$1'.str_replace(['\\', '$'], ['\\\\', '\\$'], $lines->implode("\n"))."\n", $content, 1, $count);

        if ($patched === null || $count === 0) {
            $this->warnings[] = basename($path).": could not locate {$method}() return array, skipped.";

            return;
        }

        $workspace->put($path, PhpImports::add($patched, $imports), $kind, $entity);
        $this->changed[] = $path;
    }

    /**
     * A DTO written before 4.0 has no $provided to anchor on and is left alone.
     *
     * @param  Collection<int, FieldDefinition>  $fields
     */
    private function patchDto(Workspace $workspace, string $entity, Collection $fields): void
    {
        $path = app_path("DTO/{$entity}DTO.php");

        if (! $workspace->exists($path)) {
            $this->warnings[] = basename($path).': file not found, skipped.';

            return;
        }

        $content = $this->insertBefore(
            $workspace->get($path),
            '/^([ \t]*)private \?array \$provided = null/m',
            $fields->map(fn (FieldDefinition $f) => DTOGenerator::propertyLine($f->name, $f->getPhpType()))
        );
        $content = $content === null ? null : $this->insertBefore(
            $content,
            '/^([ \t]*)provided: array_keys\(\$data\)/m',
            $fields->map(fn (FieldDefinition $f) => DTOGenerator::argumentLine($f->name, $f->getPhpType(), $f))
        );

        if ($content === null) {
            $this->warnings[] = basename($path).': could not locate the $provided parameter, add the new properties manually.';

            return;
        }

        $workspace->put($path, DTOGenerator::withDateReader($content, $fields), 'DTO', $entity);
        $this->changed[] = $path;
    }

    /**
     * @param  Collection<int, FieldDefinition>  $fields
     */
    private function patchMcpTools(Workspace $workspace, string $entity, Collection $fields): void
    {
        foreach (['Create' => false, 'Update' => true] as $action => $update) {
            $path = McpToolGenerator::path($entity, "{$action}{$entity}Tool");

            if (! $workspace->exists($path)) {
                continue;
            }

            $this->patchAfterReturnArray($workspace, $entity, 'McpTool', $path, 'rules', $this->ruleLines($entity, $fields, $update, '$'.McpToolGenerator::variable($entity)), $this->ruleImports($entity, $fields));
            $this->patchAfterReturnArray(
                $workspace,
                $entity,
                'McpTool',
                $path,
                'schema',
                $fields->map(fn (FieldDefinition $f) => '            '.McpToolGenerator::schemaLine($f, $entity, $update))
            );
        }
    }

    /**
     * @param  Collection<int, string>  $lines
     */
    private function insertBefore(string $content, string $anchor, Collection $lines): ?string
    {
        $patched = preg_replace_callback(
            $anchor,
            fn (array $m) => $lines->map(fn (string $line) => $m[1].$line."\n")->implode('').$m[0],
            $content,
            1,
            $count
        );

        return $count === 1 ? $patched : null;
    }

    /**
     * Entities generated before 4.0 have a single request, patched like a store request.
     *
     * @param  Collection<int, FieldDefinition>  $fields
     */
    private function patchRequests(Workspace $workspace, string $entity, Collection $fields): void
    {
        $store = app_path("Http/Requests/Store{$entity}Request.php");
        $legacy = app_path("Http/Requests/{$entity}Request.php");
        $current = "\$this->route('".(new EntityDefinition($entity, $fields, collect()))->getRouteParameter()."')";
        $imports = $this->ruleImports($entity, $fields);

        if (! $workspace->exists($store) && $workspace->exists($legacy)) {
            $this->patchAfterReturnArray($workspace, $entity, 'Request', $legacy, 'rules', $this->ruleLines($entity, $fields, false, $current), $imports);

            return;
        }

        $this->patchAfterReturnArray($workspace, $entity, 'Request', $store, 'rules', $this->ruleLines($entity, $fields, false, $current), $imports);
        $this->patchAfterReturnArray($workspace, $entity, 'Request', app_path("Http/Requests/Update{$entity}Request.php"), 'rules', $this->ruleLines($entity, $fields, true, $current), $imports);
    }

    /**
     * @param  Collection<int, FieldDefinition>  $fields
     * @param  string  $current  the expression of the model an update leaves out of its unique rules
     * @return Collection<int, string>
     */
    private function ruleLines(string $entity, Collection $fields, bool $update, string $current): Collection
    {
        return $fields
            ->map(fn (FieldDefinition $f) => $f->withColumnBounds())
            ->map(fn (FieldDefinition $f) => "            '{$f->name}' => ".($f->unique && ! $f->isEnum()
                ? RequestGenerator::uniqueRule($f, $this->table, $update, $current)
                : RequestGenerator::fieldRule($f, $update, $entity)).',');
    }

    /**
     * @param  Collection<int, FieldDefinition>  $fields
     * @return array<int, string>
     */
    private function ruleImports(string $entity, Collection $fields): array
    {
        return RequestGenerator::imports($fields, $entity, $fields->contains(fn (FieldDefinition $f) => $f->unique && ! $f->isEnum()));
    }
}
