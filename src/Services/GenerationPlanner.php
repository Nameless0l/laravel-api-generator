<?php

declare(strict_types=1);

namespace nameless\CodeGenerator\Services;

use Illuminate\Http\Resources\JsonApi\JsonApiResource;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Laravel\Mcp\Server;
use nameless\CodeGenerator\EntitiesGenerator\McpToolGenerator;
use nameless\CodeGenerator\Exceptions\CodeGeneratorException;
use nameless\CodeGenerator\Support\ApiRoutesRegistrar;
use nameless\CodeGenerator\Support\Manifest;
use nameless\CodeGenerator\Support\McpRegistrar;
use nameless\CodeGenerator\Support\Workspace;
use nameless\CodeGenerator\Support\WorkspaceFactory;
use nameless\CodeGenerator\ValueObjects\EntityDefinition;
use nameless\CodeGenerator\ValueObjects\FieldDefinition;
use nameless\CodeGenerator\ValueObjects\FileChange;
use nameless\CodeGenerator\ValueObjects\GenerationPlan;
use nameless\CodeGenerator\ValueObjects\GenerationRequest;
use nameless\CodeGenerator\ValueObjects\RelationshipDefinition;
use Spatie\QueryBuilder\QueryBuilder;

final class GenerationPlanner
{
    public const JSON_API_UNSUPPORTED = 'JSON:API resources need Laravel 12.45+ (Illuminate\Http\Resources\JsonApi\JsonApiResource); generating standard resources instead.';

    public function __construct(
        private readonly ApiGenerationService $apiGenerationService,
        private readonly AuthGenerator $authGenerator,
        private readonly PostmanExporter $postmanExporter,
        private readonly EntityEvolutionService $entityEvolutionService,
        private readonly ApiRoutesRegistrar $apiRoutesRegistrar,
        private readonly WorkspaceFactory $workspaces,
        private readonly McpRegistrar $mcpRegistrar,
    ) {}

    public function plan(GenerationRequest $request): GenerationPlan
    {
        $workspace = $this->workspaces->make();
        $warnings = [];
        $entities = $request->entities;

        if ($entities->contains(fn (EntityDefinition $entity) => $entity->usesJsonApi()) && ! class_exists(JsonApiResource::class)) {
            $warnings[] = ['code' => 'json_api_unsupported', 'message' => self::JSON_API_UNSUPPORTED];
            $entities = $entities->map(fn (EntityDefinition $entity) => $entity->withOptions(['json_api' => false]));
        }

        $manifest = Manifest::load(base_path());
        $this->refuseEnumCollisions($manifest, $entities->mapWithKeys(fn (EntityDefinition $entity) => [$entity->name => $entity->fields])->all());

        $warnings = array_merge($warnings, $this->hasOneWarnings($entities), $this->legacyRequestWarnings($entities, $request->only), $this->legacyEnumWarnings($entities, $request->only));

        if ($request->auth) {
            $this->authGenerator->generate($workspace);
        }

        foreach ($entities as $entity) {
            $this->apiGenerationService->generateCompleteApi($entity, $request->only, $workspace);
        }

        if ($request->only === null || in_array('Migration', $request->only, true)) {
            $this->apiGenerationService->generatePivotMigrations($entities, $workspace);
        }

        if ($request->auth) {
            $this->authGenerator->wrapRoutesInAuthMiddleware($workspace);
        }

        $mcpWritten = $request->only === null || in_array('McpTool', $request->only, true);
        $exposed = $entities->filter(fn (EntityDefinition $entity) => $mcpWritten && $entity->exposesMcp())->values();
        $warnings = array_merge($warnings, $this->registerMcpTools($exposed, $workspace));

        if ($request->postman) {
            $this->postmanExporter->export($entities, base_path('postman_collection.json'), $workspace);
        }

        if ($entities->contains(fn (EntityDefinition $entity) => $entity->usesQueryBuilder()) && ! class_exists(QueryBuilder::class)) {
            $warnings[] = [
                'code' => 'query_builder_missing',
                'message' => 'The generated services use Spatie QueryBuilder. Install it with: composer require spatie/laravel-query-builder',
            ];
        }

        $warnings = array_merge($warnings, $this->apiRoutesRegistrar->register($workspace));
        $kept = $request->force ? [] : $this->editedFiles($workspace, $manifest);

        foreach ($kept as $path) {
            $warnings[] = [
                'code' => 'modified_file_kept',
                'message' => "{$path} was edited since it was generated, so it was kept. Use --force to overwrite it.",
            ];
        }

        foreach ($exposed as $entity) {
            $dto = "app/DTO/{$entity->name}DTO.php";
            $written = ! in_array($dto, $kept, true) && ($request->only === null || in_array('DTO', $request->only, true));
            $content = $written ? $workspace->get(base_path($dto)) : (File::exists(base_path($dto)) ? File::get(base_path($dto)) : '');

            if (! str_contains($content, 'function fromArray(')) {
                $warnings[] = [
                    'code' => 'mcp_dto_outdated',
                    'message' => "{$dto} has no fromArray(), which the MCP tools of {$entity->name} call. Regenerate it with --only=DTO (and --force if you edited it), or add the method.",
                ];
            }
        }

        return new GenerationPlan($workspace, $warnings, $manifest, $kept, definitions: $entities->values()->all());
    }

    /**
     * @param  Collection<int, FieldDefinition>  $fields
     */
    public function planFieldAddition(string $entity, Collection $fields, bool $auth = false): GenerationPlan
    {
        $workspace = $this->workspaces->make();
        $manifest = Manifest::load(base_path());
        $this->refuseEnumCollisions($manifest, [$entity => $fields]);

        if ($auth) {
            $this->authGenerator->generate($workspace);
        }

        $recorded = $manifest->definition($entity);
        $result = $this->entityEvolutionService->addFields($entity, $fields, $workspace, $recorded?->getTableName());

        return new GenerationPlan(
            $workspace,
            array_map(fn (string $message) => ['code' => 'field_addition', 'message' => $message], $result['warnings']),
            $manifest->exists() ? $manifest : null,
            patchesInPlace: true,
            definitions: $recorded === null ? [] : [$recorded->withFields($fields)]
        );
    }

    /**
     * The web route follows the REST API: it is only written behind Sanctum.
     *
     * @param  Collection<int, EntityDefinition>  $exposed
     * @return array<int, array{code: string, message: string}>
     */
    private function registerMcpTools(Collection $exposed, Workspace $workspace): array
    {
        if ($exposed->isEmpty()) {
            return [];
        }

        $warnings = [];
        $unregistered = $this->mcpRegistrar->register($workspace, $exposed->flatMap(fn (EntityDefinition $entity) => array_map(
            fn (string $class) => "App\\Mcp\\Tools\\{$entity->name}\\{$class}",
            array_values(McpToolGenerator::toolClasses($entity))
        ))->all());

        if ($unregistered !== null) {
            $warnings[] = ['code' => 'mcp_server_not_patched', 'message' => $unregistered];
        }

        $api = base_path('routes/api.php');
        if ($workspace->exists($api) && str_contains($workspace->get($api), "Route::middleware('auth:sanctum')")) {
            $this->mcpRegistrar->exposeOverHttp($workspace);
        }

        if (! class_exists(Server::class)) {
            $warnings[] = [
                'code' => 'mcp_missing',
                'message' => 'The generated MCP tools need laravel/mcp. Install it with: composer require laravel/mcp',
            ];
        } elseif ($this->onlyInRequireDev('laravel/mcp')) {
            $warnings[] = [
                'code' => 'mcp_dev_dependency',
                'message' => 'laravel/mcp is in require-dev, so the MCP tools stop working wherever Composer skips dev dependencies. Move it with: composer require laravel/mcp --no-interaction',
            ];
        }

        return $warnings;
    }

    private function onlyInRequireDev(string $package): bool
    {
        $path = base_path('composer.json');
        $composer = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        if (! is_array($composer) || ! is_array($composer['require-dev'] ?? null)) {
            return false;
        }
        $require = is_array($composer['require'] ?? null) ? $composer['require'] : [];

        return array_key_exists($package, $composer['require-dev']) && ! array_key_exists($package, $require);
    }

    /**
     * Enums are named {Entity}{Field}, so Post.tag_status and PostTag.status
     * would write the same class.
     *
     * @param  array<string, Collection<int, FieldDefinition>>  $fieldsByEntity
     */
    private function refuseEnumCollisions(Manifest $manifest, array $fieldsByEntity): void
    {
        $owners = [];
        foreach ($manifest->entries() as $path => $entry) {
            if ($entry['kind'] === 'Enum' && $entry['entity'] !== null) {
                $owners[basename($path, '.php')] = $entry['entity'];
            }
        }

        foreach ($fieldsByEntity as $entity => $fields) {
            foreach ($fields as $field) {
                if (! $field->isEnum()) {
                    continue;
                }

                $class = $field->getEnumClass($entity);
                $owner = $owners[$class] ?? $entity;

                if ($owner !== $entity) {
                    throw new CodeGeneratorException(
                        "{$entity}.{$field->name} would generate App\\Enums\\{$class}, which {$owner} already uses.",
                        'enum_name_collision',
                        'Rename one of the two fields.'
                    );
                }

                $owners[$class] = $entity;
            }
        }
    }

    /**
     * Files the plan would overwrite although they changed since the last
     * generation. Entities the manifest has never seen were generated before
     * it existed: they are regenerated as before, then tracked.
     *
     * @return array<int, string>
     */
    private function editedFiles(Workspace $workspace, Manifest $manifest): array
    {
        if (! $manifest->exists()) {
            return [];
        }

        $edited = [];

        foreach ($workspace->changes() as $change) {
            if ($change->action !== FileChange::UPDATE || ! Manifest::tracks($change->kind)) {
                continue;
            }

            $pristine = $manifest->isPristine($change->path, File::get(base_path($change->path)));
            $tracked = $change->entity !== null && $manifest->filesOf($change->entity) !== [];

            if ($pristine === false || ($pristine === null && $tracked)) {
                $edited[] = $change->path;
            }
        }

        return $edited;
    }

    /**
     * @param  Collection<int, EntityDefinition>  $entities
     * @param  array<int, string>|null  $only
     * @return array<int, array{code: string, message: string}>
     */
    private function legacyRequestWarnings(Collection $entities, ?array $only): array
    {
        if ($only !== null && ! in_array('Request', $only, true)) {
            return [];
        }

        return $entities
            ->filter(fn (EntityDefinition $entity) => File::exists(app_path("Http/Requests/{$entity->name}Request.php")))
            ->map(fn (EntityDefinition $entity) => [
                'code' => 'legacy_request',
                'message' => "app/Http/Requests/{$entity->name}Request.php is no longer used: Store{$entity->name}Request and Update{$entity->name}Request replace it since 4.0. Move your changes there, then delete it.",
            ])
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, EntityDefinition>  $entities
     * @param  array<int, string>|null  $only
     * @return array<int, array{code: string, message: string}>
     */
    private function legacyEnumWarnings(Collection $entities, ?array $only): array
    {
        if ($only !== null && ! in_array('Enum', $only, true)) {
            return [];
        }

        $warnings = [];
        foreach ($entities as $entity) {
            foreach ($entity->fields as $field) {
                $legacy = Str::studly($field->name);
                if ($field->isEnum() && File::exists(app_path("Enums/{$legacy}.php"))) {
                    $warnings[] = [
                        'code' => 'legacy_enum',
                        'message' => "app/Enums/{$legacy}.php: {$entity->name}.{$field->name} uses {$field->getEnumClass($entity->name)} since 4.0. Delete the old enum once nothing else uses it.",
                    ];
                }
            }
        }

        return $warnings;
    }

    /**
     * @param  Collection<int, EntityDefinition>  $entities
     * @return array<int, array{code: string, message: string}>
     */
    private function hasOneWarnings(Collection $entities): array
    {
        $warnings = [];
        $byName = $entities->keyBy(fn (EntityDefinition $entity) => $entity->name);

        foreach ($entities as $entity) {
            foreach ($entity->relationships as $relation) {
                if ($relation->type !== 'oneToOne') {
                    continue;
                }

                $pointsBack = $byName->get($relation->relatedModel)?->relationships
                    ->contains(fn (RelationshipDefinition $back) => $back->type === 'manyToOne' && $back->relatedModel === $entity->name);

                if ($pointsBack === true) {
                    continue;
                }

                $column = Str::snake($entity->name).'_'.$entity->getPrimaryKeyName();
                $article = in_array($column[0], ['a', 'e', 'i', 'o', 'u'], true) ? 'an' : 'a';
                $table = $relation->getRelatedTable();
                $warnings[] = [
                    'code' => 'has_one_foreign_key',
                    'message' => "{$entity->name} hasOne {$relation->relatedModel}: add {$article} {$column} column to {$table}, or generate {$relation->relatedModel} with belongsTo {$entity->name}.",
                ];
            }
        }

        return $warnings;
    }
}
