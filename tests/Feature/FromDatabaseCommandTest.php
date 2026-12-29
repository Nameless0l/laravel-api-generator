<?php

declare(strict_types=1);

namespace nameless\CodeGenerator\Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\PendingCommand;
use nameless\CodeGenerator\Support\DatabaseIntrospector;
use PHPUnit\Framework\Attributes\Test;

class FromDatabaseCommandTest extends GeneratorTestCase
{
    protected array $generatedEntities = ['Category', 'Post', 'Tag'];

    protected array $generatedTables = ['categories', 'posts', 'tags', 'post_tag'];

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('content')->nullable();
            $table->foreignId('category_id')->constrained('categories');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('post_tag', function (Blueprint $table) {
            $table->foreignId('post_id')->constrained('posts');
            $table->foreignId('tag_id')->constrained('tags');
        });
    }

    protected function tearDown(): void
    {
        File::delete((array) glob(database_path('migrations/*_to_posts_table.php')));

        parent::tearDown();
    }

    #[Test]
    public function it_reads_sizes_booleans_and_unique_indexes(): void
    {
        Schema::getConnection()->statement('create table places (id integer primary key autoincrement, code varchar(5) not null, city varchar(120) not null, country char(2) not null, budget decimal(12,4) not null, open tinyint(1) not null)');
        Schema::table('places', function (Blueprint $table) {
            $table->unique('code');
            $table->unique(['city', 'country']);
        });

        $columns = collect(app(DatabaseIntrospector::class)->describeTable('places')['columns'])->keyBy('name');
        Schema::drop('places');

        $this->assertSame(['name' => 'code', 'type' => 'string', 'nullable' => false, 'unique' => true, 'default' => null, 'rules' => ['max:5'], 'enum' => [], 'auto_increment' => false], $columns['code']);
        $this->assertSame(['max:120'], $columns['city']['rules']);
        $this->assertFalse($columns['city']['unique']);
        $this->assertSame(['between:-99999999.9999,99999999.9999'], $columns['budget']['rules']);
        $this->assertSame('boolean', $columns['open']['type']);
    }

    #[Test]
    public function it_generates_apis_from_the_existing_database(): void
    {
        /** @var PendingCommand $result */
        $result = $this->artisan('make:fullapi', ['--from-database' => true]);
        $result->expectsOutputToContain('API generation completed successfully');
        $result->assertSuccessful();
        $result->run();

        foreach (['Category', 'Post', 'Tag'] as $entity) {
            $this->assertFileExists(app_path("Models/{$entity}.php"), "{$entity} model");
            $this->assertFileExists(app_path("Http/Controllers/{$entity}Controller.php"));
            $this->assertFileExists(app_path("Services/{$entity}Service.php"));
        }
    }

    #[Test]
    public function it_detects_relationships_soft_deletes_and_pivot_tables(): void
    {
        /** @var PendingCommand $command */
        $command = $this->artisan('make:fullapi', ['--from-database' => true]);
        $command->run();

        $post = (string) file_get_contents(app_path('Models/Post.php'));

        // FK column → belongsTo, pivot table → belongsToMany
        $this->assertStringContainsString('belongsTo(Category::class', $post);
        $this->assertStringContainsString('belongsToMany(Tag::class', $post);
        // deleted_at column → SoftDeletes
        $this->assertStringContainsString('SoftDeletes', $post);

        // Inverse hasMany on the parent
        $category = (string) file_get_contents(app_path('Models/Category.php'));
        $this->assertStringContainsString('hasMany(Post::class', $category);

        // The pivot table is not generated as an entity
        $this->assertFileDoesNotExist(app_path('Models/PostTag.php'));
    }

    #[Test]
    public function the_relations_keep_the_names_of_their_columns(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->constrained('categories');
        });
        Schema::table('posts', function (Blueprint $table) {
            $table->foreignId('created_by')->nullable()->constrained('users');
        });

        /** @var PendingCommand $command */
        $command = $this->artisan('make:fullapi', ['--from-database' => true]);
        $command->run();

        $post = (string) file_get_contents(app_path('Models/Post.php'));
        $this->assertStringContainsString("belongsTo(User::class, 'created_by')", $post);
        $this->assertStringContainsString('belongsTo(Category::class);', $post);
        $this->assertStringContainsString('belongsToMany(Tag::class);', $post);

        $category = (string) file_get_contents(app_path('Models/Category.php'));
        $this->assertStringContainsString("hasMany(Category::class, 'parent_id')", $category);
        $this->assertStringContainsString('hasMany(Post::class);', $category);
    }

    #[Test]
    public function it_skips_migrations_and_the_users_table_by_default(): void
    {
        /** @var PendingCommand $result */
        $result = $this->artisan('make:fullapi', ['--from-database' => true]);
        $result->expectsOutputToContain('users table is skipped');
        $result->run();

        // Tables already exist: no migrations generated
        $this->assertSame([], $this->migrationsFor('posts'));

        // users is protected: no API generated for it
        $this->assertFileDoesNotExist(app_path('Http/Controllers/UserController.php'));
    }

    #[Test]
    public function it_generates_migrations_when_requested(): void
    {
        /** @var PendingCommand $command */
        $command = $this->artisan('make:fullapi', ['--from-database' => true, '--with-migrations' => true]);
        $command->run();

        $this->assertNotEmpty($this->migrationsFor('posts'));
        $this->assertNotEmpty($this->migrationsFor('post_tag'));
    }

    #[Test]
    public function it_limits_generation_to_the_requested_tables(): void
    {
        /** @var PendingCommand $command */
        $command = $this->artisan('make:fullapi', ['--from-database' => true, '--tables' => 'categories']);
        $command->run();

        $this->assertFileExists(app_path('Models/Category.php'));
        $this->assertFileDoesNotExist(app_path('Models/Post.php'));
    }

    #[Test]
    public function a_nullable_foreign_key_column_gives_an_optional_relation(): void
    {
        Schema::table('posts', fn (Blueprint $table) => $table->foreignId('tag_id')->nullable()->constrained('tags'));

        /** @var PendingCommand $command */
        $command = $this->artisan('make:fullapi', ['--from-database' => true, '--with-migrations' => true]);
        $command->run();

        $request = (string) file_get_contents(app_path('Http/Requests/StorePostRequest.php'));
        $this->assertStringContainsString("'category_id' => 'required|integer|exists:categories,id',", $request);
        $this->assertStringContainsString("'tag_id' => 'nullable|integer|exists:tags,id',", $request);
        $this->assertStringContainsString(
            "\$table->foreignId('tag_id')->nullable()->constrained('tags')->nullOnDelete();",
            (string) file_get_contents($this->firstMigrationFor('posts'))
        );
    }

    #[Test]
    public function only_the_columns_the_package_writes_bound_a_decimal(): void
    {
        Schema::table('posts', fn (Blueprint $table) => $table->decimal('price', 12, 4)->default(0));
        $request = fn () => (string) file_get_contents(app_path('Http/Requests/StorePostRequest.php'));

        Artisan::call('make:fullapi', ['--from-database' => true]);
        $this->assertStringContainsString("'price' => 'required|numeric',", $request());

        Artisan::call('make:fullapi', ['name' => 'Post', '--add-fields' => 'fee:decimal']);
        Artisan::call('make:fullapi', ['name' => 'Post', '--only' => 'Request', '--force' => true]);
        $this->assertStringContainsString("'price' => 'required|numeric',", $request());
        $this->assertStringContainsString("'fee' => 'required|numeric|between:-999999.99,999999.99',", $request());

        Artisan::call('make:fullapi', ['--from-database' => true, '--with-migrations' => true]);
        $this->assertStringContainsString("'price' => 'required|numeric|between:-999999.99,999999.99',", $request());
    }
}
