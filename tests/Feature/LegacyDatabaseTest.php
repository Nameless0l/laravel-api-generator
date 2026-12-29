<?php

declare(strict_types=1);

namespace nameless\CodeGenerator\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use nameless\CodeGenerator\Support\DatabaseIntrospector;
use nameless\CodeGenerator\Support\LaravelVersion;
use PHPUnit\Framework\Attributes\Test;

class LegacyDatabaseTest extends GeneratorTestCase
{
    protected array $generatedEntities = ['Actor', 'Country', 'Customer', 'Document', 'Film', 'Rental'];

    protected array $generatedTables = ['actor', 'country', 'customer', 'documents', 'film', 'film_actor', 'rental'];

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'create table country (code char(2) not null primary key, name varchar(60) not null)',
            "create table customer (customer_id integer primary key autoincrement, country_code char(2) not null references country(code), email varchar(80) not null, status varchar(20) not null default 'it''s new', points integer not null default 0, seen_at datetime not null default CURRENT_TIMESTAMP, created_at timestamp null)",
            'create table film (film_id integer primary key autoincrement, title varchar(120) not null, name_length integer generated always as (length(title)) virtual)',
            'create table actor (actor_id integer primary key autoincrement, first_name varchar(45) not null)',
            'create table film_actor (film_id integer not null references film(film_id), actor_id integer not null references actor(actor_id), primary key (film_id, actor_id))',
            'create table rental (rental_id integer primary key autoincrement, customer_id integer not null references customer(customer_id), customer_email varchar(80) null references customer(email), days integer not null)',
            'create table documents (id char(36) not null primary key, title varchar(255) not null, created_at timestamp null, updated_at timestamp null)',
            'create table rental_line (rental_id integer not null, line_no integer not null, label varchar(50) not null, primary key (rental_id, line_no))',
            'create table customer_profile (customer_id integer not null primary key references customer(customer_id), bio varchar(200) not null)',
            'create table audit (message varchar(200) not null)',
        ] as $statement) {
            Schema::getConnection()->statement($statement);
        }
    }

    protected function tearDown(): void
    {
        File::delete((array) glob(database_path('migrations/*_to_customer_table.php')));

        parent::tearDown();
    }

    /**
     * @param  array<string, bool|string>  $options
     */
    private function generate(array $options = [], string $laravel = '12.0.0'): string
    {
        $this->instance(LaravelVersion::class, new LaravelVersion($laravel));
        Artisan::call('make:fullapi', ['--from-database' => true, ...$options]);

        return Artisan::output();
    }

    private function app(string $path): string
    {
        return (string) file_get_contents(app_path($path));
    }

    #[Test]
    public function the_models_follow_the_table_its_key_and_its_timestamps(): void
    {
        $this->generate();

        $customer = $this->app('Models/Customer.php');
        $this->assertStringContainsString(<<<'PHP'
                use HasFactory;

                const UPDATED_AT = null;

                protected $table = 'customer';

                protected $primaryKey = 'customer_id';

                protected $fillable = ['email', 'status', 'points', 'seen_at', 'country_code'];
            PHP, $customer);
        $this->assertStringContainsString('@property int $customer_id', $customer);
        $this->assertStringNotContainsString('$updated_at', $customer);
        $this->assertStringContainsString("hasMany(Rental::class, 'customer_id')", $customer);
        $this->assertStringContainsString('belongsTo(Country::class);', $customer);

        $country = $this->app('Models/Country.php');
        $this->assertStringContainsString("protected \$keyType = 'string';", $country);
        $this->assertStringContainsString('public $timestamps = false;', $country);
        $this->assertStringNotContainsString('Carbon', $country);

        $document = $this->app('Models/Document.php');
        $this->assertStringContainsString("protected \$primaryKey = 'id';", $document);
        $this->assertStringNotContainsString('$table', $document);
        $this->assertStringNotContainsString('$timestamps', $document);
    }

    #[Test]
    public function a_laravel_13_model_declares_its_table_as_an_attribute(): void
    {
        $this->generate(laravel: '13.0.0');

        $this->assertStringContainsString("#[Table(name: 'country', key: 'code', keyType: 'string', incrementing: false, timestamps: false)]", $this->app('Models/Country.php'));
        $this->assertStringContainsString("#[Table(name: 'film', key: 'film_id', timestamps: false)]", $this->app('Models/Film.php'));
        $this->assertStringContainsString("#[Table(name: 'customer', key: 'customer_id')]", $this->app('Models/Customer.php'));
        $this->assertStringContainsString('const UPDATED_AT = null;', $this->app('Models/Customer.php'));
    }

    #[Test]
    public function requests_and_resources_use_the_real_names(): void
    {
        $this->generate();

        $customer = $this->app('Http/Requests/StoreCustomerRequest.php');
        $this->assertStringContainsString("'country_code' => 'required|string|exists:country,code',", $customer);
        $this->assertStringNotContainsString("'customer_id'", $customer);

        $this->assertStringContainsString("'code' => ['required', 'string', 'max:2', Rule::unique('country')],", $this->app('Http/Requests/StoreCountryRequest.php'));
        $this->assertStringContainsString("'id' => ['required', 'string', 'max:36', Rule::unique('documents')],", $this->app('Http/Requests/StoreDocumentRequest.php'));

        $rental = $this->app('Http/Requests/StoreRentalRequest.php');
        $this->assertStringContainsString("'customer_id' => 'required|integer|exists:customer,customer_id',", $rental);
        $this->assertStringContainsString("'customer_email' => 'nullable|string|max:80',", $rental);

        $resource = $this->app('Http/Resources/CustomerResource.php');
        $this->assertStringContainsString("'customer_id' => \$this->customer_id,", $resource);
        $this->assertStringContainsString("'created_at' => \$this->created_at,", $resource);
        $this->assertStringNotContainsString('updated_at', $resource);

        $this->assertStringNotContainsString('name_length', $this->app('Models/Film.php'));
        $this->assertStringContainsString("const SORTS = ['film_id', 'title'];", $this->app('Services/FilmService.php'));
    }

    #[Test]
    public function a_pivot_table_gives_its_own_columns(): void
    {
        $this->generate(['--with-migrations' => true]);

        $this->assertStringContainsString("belongsToMany(Actor::class, 'film_actor', 'film_id', 'actor_id')", $this->app('Models/Film.php'));
        $this->assertStringContainsString("belongsToMany(Film::class, 'film_actor', 'actor_id', 'film_id')", $this->app('Models/Actor.php'));

        $pivot = (string) file_get_contents($this->firstMigrationFor('film_actor'));
        $this->assertStringContainsString("\$table->foreignId('actor_id')->constrained('actor', 'actor_id')->cascadeOnDelete();", $pivot);
        $this->assertStringContainsString("\$table->primary(['actor_id', 'film_id']);", $pivot);
    }

    #[Test]
    public function the_migrations_write_the_keys_the_defaults_and_the_timestamps(): void
    {
        $this->generate(['--with-migrations' => true]);

        $customer = (string) file_get_contents($this->firstMigrationFor('customer'));
        foreach ([
            "Schema::create('customer'",
            "\$table->id('customer_id');",
            "\$table->string('status')->default('it\\'s new');",
            "\$table->integer('points')->default('0');",
            "\$table->dateTime('seen_at')->useCurrent();",
            "\$table->timestamp('created_at')->nullable();",
            "\$table->foreign('country_code')->references('code')->on('country')",
        ] as $line) {
            $this->assertStringContainsString($line, $customer);
        }
        $this->assertStringNotContainsString('$table->timestamps()', $customer);

        $this->assertStringContainsString(
            "\$table->foreignId('customer_id')->constrained('customer', 'customer_id')->cascadeOnDelete();",
            (string) file_get_contents($this->firstMigrationFor('rental'))
        );
    }

    #[Test]
    public function a_table_eloquent_cannot_use_is_left_out_with_a_warning(): void
    {
        $output = $this->generate();

        $this->assertStringContainsString('audit was left out: it has no primary key', $output);
        $this->assertStringContainsString('rental_line was left out: its primary key has several columns (rental_id, line_no)', $output);
        $this->assertStringContainsString('customer_profile was left out: its primary key customer_id is also a foreign key', $output);
        $this->assertFileDoesNotExist(app_path('Models/RentalLine.php'));

        $this->assertStringContainsString('audit was left out', $this->generate(['--tables' => 'audit']));
    }

    #[Test]
    public function the_recorded_definition_keeps_the_table(): void
    {
        $this->generate();
        $model = $this->app('Models/Customer.php');

        Artisan::call('make:fullapi', ['name' => 'Customer', '--only' => 'Model', '--force' => true]);
        $this->assertSame($model, $this->app('Models/Customer.php'));

        Artisan::call('make:fullapi', ['name' => 'Customer', '--add-fields' => 'vat:string:unique']);
        $migration = (string) file_get_contents((string) current((array) glob(database_path('migrations/*_add_vat_to_customer_table.php'))));
        $this->assertStringContainsString("Schema::table('customer'", $migration);
        $this->assertStringContainsString("Rule::unique('customer')", $this->app('Http/Requests/StoreCustomerRequest.php'));
    }

    #[Test]
    public function a_described_table_gives_its_key_apart(): void
    {
        $introspector = app(DatabaseIntrospector::class);

        $customer = $introspector->describeTable('customer');
        $this->assertNotNull($customer['primary_key']);
        $this->assertSame('customer_id', $customer['primary_key']['name']);
        $this->assertTrue($customer['primary_key']['auto_increment']);
        $this->assertSame(['country_code', 'email', 'status', 'points', 'seen_at'], array_column($customer['columns'], 'name'));

        $document = $introspector->describeTable('documents')['primary_key'];
        $this->assertNotNull($document);
        $this->assertFalse($document['auto_increment']);
        $this->assertNull($introspector->describeTable('rental_line')['primary_key']);
    }
}
