<?php

declare(strict_types=1);

namespace nameless\CodeGenerator\Tests\Feature;

use nameless\CodeGenerator\Services\GenerationPlanner;
use nameless\CodeGenerator\Support\SchemaParser;
use nameless\CodeGenerator\Tests\TestCase;
use nameless\CodeGenerator\ValueObjects\GenerationRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class CustomKeyRelationTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $entities
     */
    private function planned(array $entities, string $pathEnd): string
    {
        $plan = app(GenerationPlanner::class)->plan(new GenerationRequest(
            (new SchemaParser)->parseArray(['entities' => $entities]),
        ));

        foreach ($plan->changes() as $change) {
            if (str_ends_with($change->path, $pathEnd)) {
                return $change->content;
            }
        }

        $this->fail("Nothing planned for {$pathEnd}");
    }

    /**
     * @return array<string, array{string, string, string, string, string}>
     */
    public static function keys(): array
    {
        return [
            'integer' => ['number', 'integer primary', 'integer', 'integer', 'int'],
            'bigint' => ['number', 'bigint primary', 'bigInteger', 'integer', 'int'],
            'integer id' => ['id', 'integer primary', 'integer', 'integer', 'int'],
            'uuid' => ['uuid', 'uuid primary', 'uuid', 'uuid', 'string'],
            'uuid id' => ['id', 'uuid primary', 'uuid', 'uuid', 'string'],
            'string id' => ['id', 'string primary', 'string', 'string', 'string'],
        ];
    }

    #[Test]
    #[DataProvider('keys')]
    public function a_foreign_key_has_the_type_of_the_key_it_references(string $key, string $definition, string $column, string $rule, string $php): void
    {
        $entities = [
            'Shelf' => ['fields' => [$key => $definition, 'label' => 'string']],
            'Book' => ['fields' => ['title' => 'string'], 'relations' => ['shelf' => 'belongsTo Shelf']],
        ];
        $migration = $this->planned($entities, 'create_books_table.php');

        $this->assertStringContainsString("\$table->{$column}('shelf_{$key}');", $migration);
        $this->assertStringContainsString("\$table->foreign('shelf_{$key}')->references('{$key}')->on('shelves')->cascadeOnDelete();", $migration);
        $this->assertStringNotContainsString('foreignId', $migration);
        $this->assertStringContainsString("'shelf_{$key}' => 'required|{$rule}|exists:shelves,{$key}',", $this->planned($entities, 'StoreBookRequest.php'));
        $this->assertStringContainsString("@property {$php} \$shelf_{$key}", $this->planned($entities, 'Models/Book.php'));
    }

    #[Test]
    public function an_integer_key_widened_by_its_rules_widens_the_foreign_key(): void
    {
        $entities = [
            'Shelf' => ['fields' => ['number' => ['type' => 'integer', 'primary' => true, 'rules' => 'max:9999999999']]],
            'Book' => ['fields' => ['title' => 'string'], 'relations' => ['shelf' => 'belongsTo Shelf']],
        ];

        $this->assertStringContainsString("\$table->bigInteger('number')->primary();", $this->planned($entities, 'create_shelves_table.php'));
        $this->assertStringContainsString("\$table->bigInteger('shelf_number');", $this->planned($entities, 'create_books_table.php'));
    }

    #[Test]
    public function an_automatic_id_keeps_its_foreign_id(): void
    {
        $entities = [
            'Shelf' => ['fields' => ['label' => 'string']],
            'Book' => ['fields' => ['title' => 'string'], 'relations' => ['shelf' => 'belongsTo Shelf', 'tags' => 'belongsToMany Tag']],
            'Tag' => ['fields' => ['name' => 'string']],
        ];

        $this->assertStringContainsString("\$table->foreignId('shelf_id')->constrained('shelves')->cascadeOnDelete();", $this->planned($entities, 'create_books_table.php'));

        $pivot = $this->planned($entities, 'create_book_tag_table.php');
        $this->assertStringContainsString("\$table->foreignId('book_id')->constrained('books')->cascadeOnDelete();", $pivot);
        $this->assertStringContainsString("\$table->foreignId('tag_id')->constrained('tags')->cascadeOnDelete();", $pivot);
    }

    #[Test]
    public function a_pivot_table_follows_the_keys_of_both_sides(): void
    {
        $entities = [
            'Book' => ['fields' => ['id' => 'uuid primary'], 'relations' => ['tags' => 'belongsToMany Tag']],
            'Tag' => ['fields' => ['number' => 'integer primary']],
        ];

        $pivot = $this->planned($entities, 'create_book_tag_table.php');
        $this->assertStringContainsString("\$table->uuid('book_id');", $pivot);
        $this->assertStringContainsString("\$table->foreign('book_id')->references('id')->on('books')->cascadeOnDelete();", $pivot);
        $this->assertStringContainsString("\$table->integer('tag_number');", $pivot);
        $this->assertStringContainsString("\$table->foreign('tag_number')->references('number')->on('tags')->cascadeOnDelete();", $pivot);
        $this->assertStringContainsString("\$table->primary(['book_id', 'tag_number']);", $pivot);
    }

    #[Test]
    public function a_declared_foreign_key_reaches_both_models(): void
    {
        $entities = [
            'Reader' => ['fields' => ['name' => 'string']],
            'Rental' => ['fields' => ['days' => 'integer'], 'relations' => ['borrower' => ['type' => 'belongsTo', 'model' => 'Reader', 'foreignKey' => 'reader_id']]],
        ];

        $this->assertStringContainsString("belongsTo(Reader::class, 'reader_id')", $this->planned($entities, 'Models/Rental.php'));
        $this->assertStringContainsString('hasMany(Rental::class);', $this->planned($entities, 'Models/Reader.php'));
    }

    #[Test]
    public function a_foreign_key_declared_on_the_parent_names_the_column_of_the_child(): void
    {
        foreach (['hasMany', 'hasOne'] as $type) {
            $entities = [
                'Reader' => ['fields' => ['name' => 'string'], 'relations' => ['rentals' => ['type' => $type, 'model' => 'Rental', 'foreignKey' => 'borrower_id']]],
                'Rental' => ['fields' => ['days' => 'integer']],
            ];

            $this->assertStringContainsString("{$type}(Rental::class, 'borrower_id')", $this->planned($entities, 'Models/Reader.php'));
            $this->assertStringContainsString("belongsTo(Reader::class, 'borrower_id')", $this->planned($entities, 'Models/Rental.php'));
            $this->assertStringContainsString("foreignId('borrower_id')", $this->planned($entities, 'create_rentals_table.php'));
        }
    }

    #[Test]
    public function a_declared_pivot_table_reaches_both_models(): void
    {
        $relation = fn (string $table) => [
            'Shelf' => ['fields' => ['label' => 'string'], 'relations' => ['stickers' => ['type' => 'belongsToMany', 'model' => 'Sticker', 'pivotTable' => $table]]],
            'Sticker' => ['fields' => ['name' => 'string']],
        ];

        $this->assertStringContainsString("belongsToMany(Sticker::class, 'shelf_labels')", $this->planned($relation('shelf_labels'), 'Models/Shelf.php'));
        $this->assertStringContainsString("belongsToMany(Shelf::class, 'shelf_labels')", $this->planned($relation('shelf_labels'), 'Models/Sticker.php'));
        $this->assertStringContainsString('belongsToMany(Sticker::class);', $this->planned($relation('shelf_sticker'), 'Models/Shelf.php'));
    }

    #[Test]
    public function the_resource_gives_the_foreign_keys_the_requests_take(): void
    {
        $entities = [
            'Shelf' => ['fields' => ['uuid' => 'uuid primary']],
            'Reader' => ['fields' => ['name' => 'string']],
            'Tag' => ['fields' => ['name' => 'string']],
            'Book' => ['fields' => ['title' => 'string', 'reader_id' => 'bigint nullable'], 'relations' => [
                'shelf' => 'belongsTo Shelf',
                'borrower' => ['type' => 'belongsTo', 'model' => 'Reader', 'foreignKey' => 'reader_id'],
                'tags' => 'belongsToMany Tag',
            ]],
        ];

        preg_match_all("/'(\w+)' => /", $this->planned($entities, 'BookResource.php'), $keys);
        $this->assertSame(['id', 'title', 'shelf_uuid', 'reader_id', 'created_at', 'updated_at'], $keys[1]);

        preg_match_all("/'(\w+)' => /", $this->planned($entities, 'ReaderResource.php'), $keys);
        $this->assertSame(['id', 'name', 'created_at', 'updated_at'], $keys[1]);
    }

    /**
     * @return array<string, array{array<int, string>, string}>
     */
    public static function morphParents(): array
    {
        return [
            'automatic ids' => [['string'], "nullableMorphs('commentable')"],
            'uuids' => [['uuid primary', 'uuid primary'], "nullableUuidMorphs('commentable')"],
            'a code' => [['string primary'], "string('commentable_id')->nullable()"],
            'an id and a uuid' => [['string', 'uuid primary'], "string('commentable_id')->nullable()"],
        ];
    }

    /**
     * @param  array<int, string>  $keys
     */
    #[Test]
    #[DataProvider('morphParents')]
    public function a_morph_to_holds_the_keys_of_its_parents(array $keys, string $column): void
    {
        $entities = ['Comment' => ['fields' => ['body' => 'text'], 'relations' => ['commentable' => 'morphTo']]];
        foreach ($keys as $index => $key) {
            $entities[['Post', 'Video'][$index]] = ['fields' => ['ref' => $key], 'relations' => ['comments' => 'morphMany Comment']];
        }

        $this->assertStringContainsString($column, $this->planned($entities, '_create_comments_table.php'));
    }

    #[Test]
    public function a_relation_to_the_same_entity_is_optional(): void
    {
        $entities = ['Folder' => ['fields' => ['name' => 'string'], 'relations' => ['parent' => 'belongsTo Folder']]];

        $this->assertStringContainsString("foreignId('parent_id')->nullable()", $this->planned($entities, '_create_folders_table.php'));
        $this->assertStringContainsString("'parent_id' => null", $this->planned($entities, 'FolderFactory.php'));
    }

    #[Test]
    public function a_morph_to_with_its_own_name_passes_its_columns(): void
    {
        $entities = fn (string|array $relation) => ['Remark' => ['fields' => ['body' => 'text'], 'relations' => ['subject' => $relation]]];

        $this->assertStringContainsString("morphTo(__FUNCTION__, 'remarkable_type', 'remarkable_id')", $this->planned($entities(['type' => 'morphTo', 'name' => 'remarkable']), 'Models/Remark.php'));
        $this->assertStringContainsString('morphTo();', $this->planned($entities('morphTo'), 'Models/Remark.php'));
    }
}
