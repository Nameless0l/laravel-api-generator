<?php

declare(strict_types=1);

namespace nameless\CodeGenerator\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use nameless\CodeGenerator\Support\Manifest;
use PHPUnit\Framework\Attributes\Test;

class OptionalRelationTest extends GeneratorTestCase
{
    private const SCHEMA = <<<'YAML'
    entities:
      Customer:
        fields:
          name: string
      Branch:
        fields:
          uuid: uuid primary
          city: string
      Invoice:
        fields:
          number: string
          customer_id: bigint nullable
          branch_uuid: uuid nullable
        relations:
          customer: belongsTo Customer
          branch: belongsTo Branch
    YAML;

    protected array $generatedEntities = ['Customer', 'Branch', 'Invoice', 'Section', 'Student', 'Enrollment', 'Remark'];

    protected array $generatedTables = ['customers', 'branches', 'invoices', 'sections', 'students', 'enrollments', 'remarks'];

    private string $routes = '';

    private string $seeder = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->routes = (string) file_get_contents(base_path('routes/api.php'));
        $this->seeder = (string) file_get_contents(database_path('seeders/DatabaseSeeder.php'));
        File::put(app_path('Http/Controllers/Controller.php'), "<?php\n\nnamespace App\\Http\\Controllers;\n\nabstract class Controller {}\n");
        spl_autoload_register([self::class, 'loadGenerated']);
    }

    protected function tearDown(): void
    {
        spl_autoload_unregister([self::class, 'loadGenerated']);
        File::delete([app_path('Http/Controllers/Controller.php'), $this->schemaPath(), base_path('class_data.json')]);
        File::put(base_path('routes/api.php'), $this->routes);
        File::put(database_path('seeders/DatabaseSeeder.php'), $this->seeder);
        File::delete([...File::glob(database_path('migrations/*_to_invoices_table.php')), ...File::glob(database_path('migrations/*_to_remarks_table.php'))]);

        parent::tearDown();
    }

    private static function loadGenerated(string $class): void
    {
        $file = app_path(str_replace('\\', '/', substr($class, strlen('App\\'))).'.php');

        if (str_starts_with($class, 'App\\') && is_file($file)) {
            require $file;
        }
    }

    private function schemaPath(): string
    {
        return base_path('api-schema-optional-relation-test.yaml');
    }

    private function generate(string $schema = self::SCHEMA): void
    {
        File::put($this->schemaPath(), $schema);

        $this->assertSame(0, Artisan::call('make:fullapi', ['--schema' => $this->schemaPath()]), Artisan::output());
    }

    private function migrate(string ...$tables): void
    {
        foreach ($tables as $table) {
            (require $this->firstMigrationFor($table))->up();
        }
        Schema::enableForeignKeyConstraints();
        Route::prefix('api')->middleware('api')->group(base_path('routes/api.php'));
    }

    private function read(string $path): string
    {
        return (string) file_get_contents(base_path($path));
    }

    #[Test]
    public function the_relation_writes_the_column_once(): void
    {
        $this->generate();
        $migration = (string) file_get_contents($this->firstMigrationFor('invoices'));

        $this->assertStringContainsString("\$table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();", $migration);
        $this->assertStringContainsString("\$table->uuid('branch_uuid')->nullable();", $migration);
        $this->assertStringContainsString("\$table->foreign('branch_uuid')->references('uuid')->on('branches')->nullOnDelete();", $migration);
        $this->assertStringNotContainsString('bigInteger', $migration);

        $this->migrate('customers', 'branches', 'invoices');
        $this->assertSame(['id', 'number', 'created_at', 'updated_at', 'customer_id', 'branch_uuid'], Schema::getColumnListing('invoices'));
    }

    #[Test]
    public function the_generated_code_says_that_the_parent_is_optional(): void
    {
        $this->generate();

        foreach (['Store' => '', 'Update' => 'sometimes|'] as $kind => $sometimes) {
            $request = $this->read("app/Http/Requests/{$kind}InvoiceRequest.php");
            $this->assertStringContainsString("'customer_id' => '{$sometimes}nullable|integer|exists:customers,id',", $request);
            $this->assertStringContainsString("'branch_uuid' => '{$sometimes}nullable|uuid|exists:branches,uuid',", $request);
            $this->assertSame(1, substr_count($request, "'customer_id'"));
        }

        $model = $this->read('app/Models/Invoice.php');
        $this->assertStringContainsString("protected \$fillable = ['number', 'customer_id', 'branch_uuid'];", $model);
        $this->assertStringContainsString(' * @property int|null $customer_id', $model);
        $this->assertStringContainsString(' * @property string|null $branch_uuid', $model);
        $this->assertStringContainsString(' * @property-read Customer|null $customer', $model);
        $this->assertStringContainsString(' * @property-read Branch|null $branch', $model);

        $factory = $this->read('database/factories/InvoiceFactory.php');
        $this->assertStringContainsString("'customer_id' => null,", $factory);
        $this->assertStringContainsString("'branch_uuid' => null,", $factory);
        $this->assertStringNotContainsString('App\Models\Customer', $factory);
    }

    #[Test]
    public function a_parent_stays_required_unless_its_field_is_nullable(): void
    {
        $this->generate(str_replace('customer_id: bigint nullable', 'customer_id: bigint', self::SCHEMA));
        $this->migrate('customers', 'branches', 'invoices');

        $this->assertStringContainsString("\$table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();", (string) file_get_contents($this->firstMigrationFor('invoices')));
        $this->assertStringContainsString("'customer_id' => 'required|integer|exists:customers,id',", $this->read('app/Http/Requests/StoreInvoiceRequest.php'));
        $this->assertStringContainsString(' * @property int $customer_id', $this->read('app/Models/Invoice.php'));
        $this->assertStringContainsString(' * @property-read Customer $customer', $this->read('app/Models/Invoice.php'));
        $this->assertStringContainsString("'customer_id' => Customer::factory(),", $this->read('database/factories/InvoiceFactory.php'));
    }

    #[Test]
    public function the_api_accepts_and_shows_a_row_without_its_parent(): void
    {
        $this->generate();
        $this->migrate('customers', 'branches', 'invoices');
        $customer = DB::table('customers')->insertGetId(['name' => 'Ada']);

        $this->postJson('/api/invoices', ['number' => 'A1'])->assertCreated();
        $this->postJson('/api/invoices', ['number' => 'A2', 'customer_id' => null, 'branch_uuid' => null])->assertCreated();
        $this->postJson('/api/invoices', ['number' => 'A3', 'customer_id' => $customer])->assertCreated();
        $this->postJson('/api/invoices', ['number' => 'A4', 'customer_id' => 99, 'branch_uuid' => 'x'])->assertJsonValidationErrors(['customer_id', 'branch_uuid']);

        $this->assertSame([null, null, $customer], DB::table('invoices')->orderBy('id')->pluck('customer_id')->all());
        $this->getJson('/api/invoices/1')->assertOk()->assertJsonPath('data.number', 'A1');
        $this->getJson('/api/invoices')->assertOk()->assertJsonPath('meta.total', 3);

        $this->patchJson('/api/invoices/1', ['customer_id' => $customer])->assertOk();
        $this->assertSame($customer, DB::table('invoices')->where('id', 1)->value('customer_id'));
        $this->patchJson('/api/invoices/1', ['customer_id' => null])->assertOk();
        $this->assertNull(DB::table('invoices')->where('id', 1)->value('customer_id'));

        $this->deleteJson("/api/customers/{$customer}")->assertNoContent();
        $this->assertSame([null, null, null], DB::table('invoices')->pluck('customer_id')->all());
    }

    #[Test]
    public function a_tree_starts_with_a_row_without_parent(): void
    {
        $this->generate(<<<'YAML'
        entities:
          Section:
            fields:
              title: string
              parent_id: bigint nullable
            relations:
              parent: belongsTo Section
        YAML);

        $this->assertStringContainsString("\$table->foreignId('parent_id')->nullable()->constrained('sections')->nullOnDelete();", (string) file_get_contents($this->firstMigrationFor('sections')));
        $this->assertStringContainsString("'parent_id' => null,", $this->read('database/factories/SectionFactory.php'));
        $this->assertStringContainsString(<<<'PHP'
            public function test_can_create_section(): void
            {
                $dto = new SectionDTO(
                    title: 'test_title',
                    parent_id: null,
                );
        PHP, $this->read('tests/Unit/SectionServiceTest.php'));

        $this->migrate('sections');
        $this->postJson('/api/sections', ['title' => 'Root'])->assertCreated();
        $this->postJson('/api/sections', ['title' => 'Leaf', 'parent_id' => 1])->assertCreated();
        $this->assertSame([null, 1], DB::table('sections')->orderBy('id')->pluck('parent_id')->all());
    }

    #[Test]
    public function a_morph_to_writes_its_columns_once(): void
    {
        $this->generate(<<<'YAML'
        entities:
          Remark:
            fields:
              body: text
              remarkable_id: bigint nullable
              remarkable_type: string nullable
            relations:
              remarkable: morphTo
        YAML);
        $this->migrate('remarks');

        $this->assertEqualsCanonicalizing(['id', 'body', 'created_at', 'updated_at', 'remarkable_type', 'remarkable_id'], Schema::getColumnListing('remarks'));
        $this->postJson('/api/remarks', ['body' => 'Clear'])->assertCreated();
        $this->getJson('/api/remarks/1')->assertOk()->assertJsonPath('data.body', 'Clear');
    }

    #[Test]
    public function the_warning_reaches_the_json_document(): void
    {
        File::put($this->schemaPath(), str_replace('customer_id: bigint nullable', 'customer_id: bigint nullable unique', self::SCHEMA));

        Artisan::call('make:fullapi', ['--schema' => $this->schemaPath(), '--dry-run' => true, '--json' => true]);
        $document = json_decode(Artisan::output(), true);

        $this->assertIsArray($document);
        $this->assertIsArray($document['warnings']);
        $this->assertContains([
            'code' => 'foreign_key_field',
            'message' => "Invoice.customer_id: the relation 'customer' creates this column, only 'nullable' was kept from the field",
        ], $document['warnings']);
    }

    #[Test]
    public function class_data_json_writes_the_column_once(): void
    {
        File::put(base_path('class_data.json'), (string) json_encode([
            ['name' => 'Customer', 'attributes' => [['name' => 'name', '_type' => 'string']]],
            [
                'name' => 'Invoice',
                'attributes' => [['name' => 'number', '_type' => 'string'], ['name' => 'customer_id', '_type' => 'bigint']],
                'manyToOneRelationships' => [['comodel' => 'Customer', 'role' => 'customer']],
            ],
        ]));

        $this->assertSame(0, Artisan::call('make:fullapi'));
        $migration = (string) file_get_contents($this->firstMigrationFor('invoices'));
        $this->assertStringContainsString("\$table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();", $migration);
        $this->assertStringNotContainsString('bigInteger', $migration);
    }

    #[Test]
    public function the_wizard_writes_the_column_once(): void
    {
        $this->pendingArtisan('make:fullapi', ['--interactive' => true])
            ->expectsQuestion('Entity name (PascalCase)', 'Invoice')
            ->expectsQuestion('  Field name', 'number')
            ->expectsQuestion('  Type', 'string')
            ->expectsConfirmation('  Nullable?')
            ->expectsConfirmation('  Unique?')
            ->expectsConfirmation('  Has default value?')
            ->expectsQuestion('  Field name', 'customer_id')
            ->expectsQuestion('  Type', 'bigint')
            ->expectsConfirmation('  Nullable?', 'yes')
            ->expectsConfirmation('  Unique?', 'yes')
            ->expectsConfirmation('  Has default value?')
            ->expectsQuestion('  Field name', '')
            ->expectsConfirmation('Add relationships?', 'yes')
            ->expectsQuestion('  Relationship type', 'belongsTo')
            ->expectsQuestion('  Related model (PascalCase)', 'Customer')
            ->expectsQuestion('  Role/method name', 'customer')
            ->expectsConfirmation('  Add another relationship?')
            ->expectsConfirmation('Enable soft deletes?')
            ->expectsConfirmation('Add Sanctum authentication?')
            ->expectsConfirmation('Export Postman collection?')
            ->expectsConfirmation('Confirm generation?', 'yes')
            ->expectsOutputToContain("Invoice.customer_id: the relation 'customer' creates this column")
            ->assertSuccessful()
            ->run();

        $migration = (string) file_get_contents($this->firstMigrationFor('invoices'));
        $this->assertStringContainsString("foreignId('customer_id')->nullable()", $migration);
        $this->assertStringNotContainsString('bigInteger', $migration);
    }

    #[Test]
    public function adding_a_field_named_like_the_foreign_key_changes_nothing(): void
    {
        $this->generate((string) preg_replace('/^ +(customer_id|branch_uuid): .*\n/m', '', self::SCHEMA));
        $recorded = Manifest::load(base_path())->definition('Invoice');
        $model = $this->read('app/Models/Invoice.php');

        Artisan::call('make:fullapi', ['name' => 'Invoice', '--add-fields' => 'customer_id:bigint,branch_uuid:uuid']);

        $this->assertStringContainsString('All requested fields already exist on the model; nothing to do.', Artisan::output());
        $this->assertSame([], File::glob(database_path('migrations/*_to_invoices_table.php')));
        $this->assertSame($model, $this->read('app/Models/Invoice.php'));
        $this->assertEquals($recorded, Manifest::load(base_path())->definition('Invoice'));
    }

    #[Test]
    public function the_columns_of_a_morph_to_are_not_added_again(): void
    {
        $this->generate(<<<'YAML'
        entities:
          Remark:
            fields:
              body: text
            relations:
              remarkable: morphTo
        YAML);

        Artisan::call('make:fullapi', ['name' => 'Remark', '--add-fields' => 'remarkable_id:bigint,remarkable_type:string,note:text:nullable']);
        $this->migrate('remarks');
        $added = File::glob(database_path('migrations/*_to_remarks_table.php'));
        $this->assertCount(1, $added);
        (require $added[0])->up();

        $this->assertEqualsCanonicalizing(['id', 'body', 'created_at', 'updated_at', 'remarkable_type', 'remarkable_id', 'note'], Schema::getColumnListing('remarks'));
        $this->assertSame(['body', 'note'], Manifest::load(base_path())->definition('Remark')?->fields->pluck('name')->all());

        Artisan::call('make:fullapi', ['name' => 'Remark', '--add-fields' => 'remarkable_id:bigint']);
        $this->assertStringContainsString('All requested fields already exist on the model; nothing to do.', Artisan::output());
    }

    #[Test]
    public function an_entity_may_hold_nothing_but_its_foreign_keys(): void
    {
        $this->generate(<<<'YAML'
        entities:
          Student:
            fields:
              name: string
          Enrollment:
            fields:
              student_id: bigint
            relations:
              student: belongsTo Student
        YAML);
        $this->migrate('students', 'enrollments');

        $this->assertSame(['id', 'created_at', 'updated_at', 'student_id'], Schema::getColumnListing('enrollments'));
        $this->assertStringContainsString("protected \$fillable = ['student_id'];", $this->read('app/Models/Enrollment.php'));
    }
}
