<?php

declare(strict_types=1);

namespace nameless\CodeGenerator\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use nameless\CodeGenerator\Services\GenerationPlanner;
use nameless\CodeGenerator\Support\FieldParser;
use nameless\CodeGenerator\Support\Manifest;
use nameless\CodeGenerator\Support\WorkspaceFactory;
use nameless\CodeGenerator\ValueObjects\EntityDefinition;
use nameless\CodeGenerator\ValueObjects\FieldDefinition;
use nameless\CodeGenerator\ValueObjects\FileChange;
use nameless\CodeGenerator\ValueObjects\GenerationPlan;
use nameless\CodeGenerator\ValueObjects\GenerationRequest;
use nameless\CodeGenerator\ValueObjects\RelationshipDefinition;
use PHPUnit\Framework\Attributes\Test;

class ManifestGenerationTest extends GeneratorTestCase
{
    private const MODEL = 'app/Models/Ticket.php';

    protected array $generatedEntities = ['Ticket'];

    protected array $generatedTables = ['tickets'];

    private string $routes = '';

    private string $seeder = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->instance(WorkspaceFactory::class, new WorkspaceFactory(fn (): int => 1767225600));
        $this->routes = (string) file_get_contents(base_path('routes/api.php'));
        $this->seeder = (string) file_get_contents(database_path('seeders/DatabaseSeeder.php'));
    }

    protected function tearDown(): void
    {
        file_put_contents(base_path('routes/api.php'), $this->routes);
        file_put_contents(database_path('seeders/DatabaseSeeder.php'), $this->seeder);
        foreach ((array) glob(database_path('migrations/*_to_tickets_table.php')) as $migration) {
            @unlink((string) $migration);
        }

        parent::tearDown();
    }

    private function generate(string $fields = 'title:string', bool $force = false): GenerationPlan
    {
        $ticket = new EntityDefinition(
            'Ticket',
            collect(FieldParser::parseFieldsString($fields))->map(fn (string $type, string $name) => new FieldDefinition($name, $type))->values(),
            collect()
        );
        $plan = app(GenerationPlanner::class)->plan(new GenerationRequest(collect([$ticket]), force: $force));
        $plan->apply();

        return $plan;
    }

    private function detailedTicket(): EntityDefinition
    {
        return new EntityDefinition(
            'Ticket',
            collect([
                new FieldDefinition('title', 'string', unique: true),
                new FieldDefinition('body', 'text', nullable: true),
                new FieldDefinition('views', 'integer', default: '0'),
                new FieldDefinition('status', 'string', attributes: ['enum' => ['open', 'closed']]),
            ]),
            collect([new RelationshipDefinition('manyToOne', 'Project', 'project')]),
            options: ['soft_deletes' => true]
        );
    }

    private function addField(string $name): void
    {
        app(GenerationPlanner::class)->planFieldAddition('Ticket', collect([new FieldDefinition($name, 'text')]))->apply();
    }

    private function editByHand(string $path): void
    {
        file_put_contents(base_path($path), file_get_contents(base_path($path))."\n// edited by hand\n");
    }

    private function manifest(): Manifest
    {
        return Manifest::load(base_path());
    }

    private function pristine(string $path): ?bool
    {
        return $this->manifest()->isPristine($path, (string) file_get_contents(base_path($path)));
    }

    /**
     * @return array<string, FileChange>
     */
    private function byPath(GenerationPlan $plan): array
    {
        return collect($plan->changes())->keyBy('path')->all();
    }

    #[Test]
    public function the_first_generation_records_every_generated_file(): void
    {
        $this->generate();

        $this->assertTrue($this->manifest()->exists());
        $this->assertContains(self::MODEL, $this->manifest()->filesOf('Ticket'));
        $this->assertTrue($this->pristine(self::MODEL));
        $this->assertNull($this->pristine('routes/api.php'));
    }

    #[Test]
    public function a_file_edited_by_hand_is_kept_on_the_next_run(): void
    {
        $this->generate();
        $this->editByHand(self::MODEL);

        $plan = $this->generate('title:string,priority:integer');

        $this->assertStringContainsString('// edited by hand', (string) file_get_contents(base_path(self::MODEL)));
        $this->assertTrue($this->byPath($plan)[self::MODEL]->kept);
        $this->assertStringContainsString('priority', (string) file_get_contents(app_path('Http/Requests/StoreTicketRequest.php')));
        $this->assertContains('modified_file_kept', array_column($plan->warnings, 'code'));
        $this->assertFalse($this->pristine(self::MODEL));
    }

    #[Test]
    public function force_overwrites_an_edited_file_and_tracks_it_again(): void
    {
        $this->generate();
        $this->editByHand(self::MODEL);

        $this->generate('title:string,priority:integer', force: true);

        $this->assertStringNotContainsString('// edited by hand', (string) file_get_contents(base_path(self::MODEL)));
        $this->assertTrue($this->pristine(self::MODEL));
    }

    #[Test]
    public function an_unknown_file_of_a_tracked_entity_is_kept(): void
    {
        $this->generate();
        $manifest = $this->manifest();
        $manifest->forget(self::MODEL);
        $manifest->save();

        $plan = $this->generate('title:string,priority:integer');

        $this->assertTrue($this->byPath($plan)[self::MODEL]->kept);
    }

    #[Test]
    public function an_entity_generated_before_the_manifest_is_regenerated_as_before_then_tracked(): void
    {
        $this->generate();
        File::deleteDirectory(base_path('.api-generator'));
        $this->editByHand(self::MODEL);

        $plan = $this->generate('title:string,priority:integer');

        $this->assertFalse($this->byPath($plan)[self::MODEL]->kept);
        $this->assertStringNotContainsString('// edited by hand', (string) file_get_contents(base_path(self::MODEL)));
        $this->assertTrue($this->pristine(self::MODEL));
    }

    #[Test]
    public function adding_fields_keeps_pristine_files_pristine_and_edited_files_edited(): void
    {
        $this->generate();
        $this->editByHand('app/Http/Requests/StoreTicketRequest.php');

        $this->addField('excerpt');

        $this->assertTrue($this->pristine(self::MODEL));
        $this->assertTrue($this->pristine('app/Http/Requests/UpdateTicketRequest.php'));
        $this->assertStringContainsString('excerpt', (string) file_get_contents(app_path('Http/Requests/StoreTicketRequest.php')));
        $this->assertFalse($this->pristine('app/Http/Requests/StoreTicketRequest.php'));
    }

    #[Test]
    public function the_definition_of_a_generated_entity_is_recorded(): void
    {
        app(GenerationPlanner::class)->plan(new GenerationRequest(collect([$this->detailedTicket()])))->apply();

        $this->assertEquals($this->detailedTicket(), $this->manifest()->definition('Ticket'));
    }

    #[Test]
    public function a_recorded_entity_is_regenerated_without_its_fields(): void
    {
        app(GenerationPlanner::class)->plan(new GenerationRequest(collect([$this->detailedTicket()])))->apply();
        $paths = [self::MODEL, 'app/Http/Requests/StoreTicketRequest.php'];
        $generated = array_map(fn (string $path) => (string) file_get_contents(base_path($path)), $paths);
        array_map(fn (string $path) => File::delete(base_path($path)), $paths);

        $exitCode = Artisan::call('make:fullapi', ['name' => 'Ticket', '--only' => 'Model,Request']);

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('from its recorded definition', Artisan::output());
        $this->assertSame($generated, array_map(fn (string $path) => (string) file_get_contents(base_path($path)), $paths));
    }

    #[Test]
    public function an_entity_without_recorded_definition_still_needs_its_fields(): void
    {
        $this->generate();
        $manifest = $this->manifest();
        $manifest->forgetDefinition('Ticket');
        $manifest->save();

        $exitCode = Artisan::call('make:fullapi', ['name' => 'Ticket', '--only' => 'Model', '--json' => true]);
        $document = json_decode(trim(Artisan::output()), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(1, $exitCode);
        $this->assertSame('invalid_request', $document['errors'][0]['code']);
        $this->assertStringContainsString('no definition recorded', $document['errors'][0]['message']);
    }

    #[Test]
    public function adding_fields_extends_the_recorded_definition(): void
    {
        $this->generate();

        $this->addField('excerpt');

        $this->assertSame(['title', 'excerpt'], $this->manifest()->definition('Ticket')?->fields->pluck('name')->all());
    }

    #[Test]
    public function a_field_added_later_stays_out_of_the_create_migration(): void
    {
        $this->generate();
        $this->addField('excerpt');

        Artisan::call('make:fullapi', ['name' => 'Ticket', '--only' => 'Migration,Model']);

        $this->assertStringNotContainsString('excerpt', (string) file_get_contents($this->firstMigrationFor('tickets')));
        $this->assertStringContainsString("'excerpt'", (string) file_get_contents(base_path(self::MODEL)));
    }

    #[Test]
    public function a_definition_recorded_with_the_field_of_a_foreign_key_writes_its_column_once_and_warns(): void
    {
        $manifest = $this->manifest();
        $manifest->define(new EntityDefinition(
            'Ticket',
            collect([new FieldDefinition('title', 'string'), new FieldDefinition('project_id', 'bigint', nullable: true, unique: true)]),
            collect([new RelationshipDefinition('manyToOne', 'Project', 'project')])
        ));
        $manifest->save();

        Artisan::call('make:fullapi', ['name' => 'Ticket', '--only' => 'Migration']);
        $this->assertStringContainsString("Ticket.project_id: the relation 'project' creates this column, only 'nullable' was kept from the field", Artisan::output());
        $migration = (string) file_get_contents($this->firstMigrationFor('tickets'));

        $this->assertStringContainsString("foreignId('project_id')->nullable()", $migration);
        $this->assertStringNotContainsString('bigInteger', $migration);
    }
}
