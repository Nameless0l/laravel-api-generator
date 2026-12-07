<?php

declare(strict_types=1);

namespace nameless\CodeGenerator\Tests\Unit\Support;

use nameless\CodeGenerator\Exceptions\CodeGeneratorException;
use nameless\CodeGenerator\Support\MermaidParser;
use nameless\CodeGenerator\Support\OpenApiConverter;
use nameless\CodeGenerator\Support\SchemaParser;
use nameless\CodeGenerator\Tests\TestCase;
use nameless\CodeGenerator\ValueObjects\EntityDefinition;
use nameless\CodeGenerator\ValueObjects\RelationshipDefinition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class ForeignKeyFieldTest extends TestCase
{
    private SchemaParser $parser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->parser = new SchemaParser;
    }

    /**
     * @param  array<string, mixed>  $customer
     * @param  array<string, mixed>  $invoice
     */
    private function invoice(array $invoice, array $customer = ['fields' => ['name' => 'string']]): EntityDefinition
    {
        return $this->parser
            ->parseArray(['entities' => ['Customer' => $customer, 'Invoice' => $invoice]], source: 'api-schema.yaml')
            ->firstOrFail(fn (EntityDefinition $entity) => $entity->name === 'Invoice');
    }

    /**
     * @param  array<string, mixed>  $fields
     * @param  string|array<string, string>  $relation
     */
    private function remark(array $fields, string|array $relation = 'morphTo'): EntityDefinition
    {
        return $this->parser
            ->parseArray(['entities' => ['Remark' => ['fields' => ['body' => 'text', ...$fields], 'relations' => ['remarkable' => $relation]]]], source: 'api-schema.yaml')
            ->firstOrFail();
    }

    /**
     * @param  array<int, string>  $fields
     */
    private function assertForeignKey(EntityDefinition $entity, string $column, bool $nullable, array $fields): void
    {
        $relation = $entity->relationships->firstOrFail(fn (RelationshipDefinition $relation) => $relation->requiresForeignKey());

        $this->assertSame($column, $relation->getForeignKeyName());
        $this->assertSame($nullable, $relation->nullable);
        $this->assertSame($fields, $entity->fields->pluck('name')->all());
        $this->assertSame([], $this->parser->getWarnings());
    }

    #[Test]
    public function a_field_named_like_the_foreign_key_leaves_its_column_to_the_relation(): void
    {
        $relations = ['customer' => 'belongsTo Customer'];

        $this->assertForeignKey($this->invoice(['fields' => ['number' => 'string', 'customer_id' => 'bigint nullable'], 'relations' => $relations]), 'customer_id', true, ['number']);
        $this->assertForeignKey($this->invoice(['fields' => ['number' => 'string', 'customer_id' => 'bigint'], 'relations' => $relations]), 'customer_id', false, ['number']);
        $this->assertForeignKey($this->invoice(['fields' => ['number' => 'string'], 'relations' => $relations]), 'customer_id', false, ['number']);
    }

    #[Test]
    public function the_column_follows_the_key_of_the_parent(): void
    {
        $invoice = ['fields' => ['number' => 'string', 'customer_id' => 'bigint nullable', 'customer_uuid' => 'uuid nullable'], 'relations' => ['customer' => 'belongsTo Customer']];

        $this->assertForeignKey($this->invoice($invoice, ['fields' => ['uuid' => 'uuid primary']]), 'customer_uuid', true, ['number', 'customer_id']);
    }

    #[Test]
    public function a_declared_foreign_key_names_the_column(): void
    {
        $invoice = ['fields' => ['number' => 'string', 'payer' => 'bigint nullable'], 'relations' => ['customer' => ['type' => 'belongsTo', 'model' => 'Customer', 'foreignKey' => 'payer']]];

        $this->assertForeignKey($this->invoice($invoice), 'payer', true, ['number']);
    }

    #[Test]
    public function a_relation_declared_on_the_parent_takes_the_column_too(): void
    {
        foreach (['hasMany', 'hasOne'] as $type) {
            $customer = ['fields' => ['name' => 'string'], 'relations' => ['invoices' => "{$type} Invoice"]];

            $this->assertForeignKey($this->invoice(['fields' => ['number' => 'string', 'customer_id' => 'bigint nullable']], $customer), 'customer_id', true, ['number']);
        }
    }

    #[Test]
    public function the_fields_named_like_the_columns_of_a_morph_to_leave_them_to_the_relation(): void
    {
        $fields = ['remarkable_id' => 'bigint nullable', 'remarkable_type' => 'string'];

        $this->assertEquals($this->remark([]), $this->remark($fields));
        $this->assertSame([], $this->parser->getWarnings());
        $this->assertSame(['body', 'remarkable_id'], $this->remark(['remarkable_id' => 'bigint', 'owner_id' => 'bigint'], ['type' => 'morphTo', 'name' => 'owner'])->fields->pluck('name')->all());
    }

    #[Test]
    public function what_a_morph_to_cannot_keep_is_reported_for_each_column(): void
    {
        $this->remark(['remarkable_id' => ['type' => 'bigint', 'rules' => 'min:1'], 'remarkable_type' => ['enum' => ['post', 'video']]]);

        $this->assertSame([
            ['code' => 'foreign_key_field', 'message' => "Remark.remarkable_id: the relation 'remarkable' creates this column, only 'nullable' was kept from the field"],
            ['code' => 'foreign_key_field', 'message' => "Remark.remarkable_type: the relation 'remarkable' creates this column, only 'nullable' was kept from the field"],
        ], $this->parser->getWarnings());
    }

    /**
     * @param  array<string, mixed>  $field
     */
    #[Test]
    #[DataProvider('whatARelationCannotKeep')]
    public function what_the_relation_cannot_keep_is_reported(array $field): void
    {
        $this->invoice(['fields' => ['number' => 'string', 'customer_id' => ['type' => 'bigint', 'nullable' => true] + $field], 'relations' => ['customer' => 'belongsTo Customer']]);

        $this->assertSame([[
            'code' => 'foreign_key_field',
            'message' => "Invoice.customer_id: the relation 'customer' creates this column, only 'nullable' was kept from the field",
        ]], $this->parser->getWarnings());
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function whatARelationCannotKeep(): array
    {
        return [
            'unique' => [['unique' => true]],
            'a default' => [['default' => 1]],
            'rules' => [['rules' => 'min:1']],
            'the values of an enum' => [['enum' => [1, 2]]],
        ];
    }

    #[Test]
    public function empty_rules_are_not_reported(): void
    {
        $this->invoice(['fields' => ['number' => 'string', 'customer_id' => ['type' => 'bigint', 'rules' => '']], 'relations' => ['customer' => 'belongsTo Customer']]);

        $this->assertSame([], $this->parser->getWarnings());
    }

    #[Test]
    public function a_foreign_key_cannot_also_be_the_primary_key(): void
    {
        try {
            $this->invoice(['fields' => ['number' => 'string', 'customer_id' => 'bigint primary'], 'relations' => ['customer' => 'belongsTo Customer']]);
            $this->fail('The schema was accepted');
        } catch (CodeGeneratorException $e) {
            $this->assertSame('invalid_schema', $e->errorCode);
            $this->assertSame("Invalid schema in api-schema.yaml: relation 'Invoice.customer': its foreign key 'customer_id' cannot also be the primary key", $e->getMessage());
        }
    }

    #[Test]
    public function a_column_of_a_morph_to_cannot_also_be_the_primary_key(): void
    {
        $this->expectExceptionMessage("Invalid schema in api-schema.yaml: relation 'Remark.remarkable': its foreign key 'remarkable_id' cannot also be the primary key");

        $this->remark(['remarkable_id' => 'bigint primary']);
    }

    #[Test]
    public function a_class_diagram_may_show_the_foreign_key(): void
    {
        $invoice = (new MermaidParser)->parse(<<<'MERMAID'
        classDiagram
            class Customer {
                +String name
            }
            class Invoice {
                +String number
                +int customer_id
            }
            Customer "1" --> "*" Invoice
        MERMAID)->firstOrFail(fn (EntityDefinition $entity) => $entity->name === 'Invoice');

        $this->assertForeignKey($invoice, 'customer_id', false, ['number']);
    }

    /**
     * @param  array<string, mixed>  $property
     * @param  array<int, string>  $required
     */
    #[Test]
    #[DataProvider('openApiProperties')]
    public function an_openapi_property_decides_whether_the_relation_is_optional(string $name, array $property, array $required, bool $nullable): void
    {
        $schemas = [
            'Customer' => ['type' => 'object', 'properties' => ['name' => ['type' => 'string']]],
            'Invoice' => ['type' => 'object', 'required' => ['number', ...$required], 'properties' => ['number' => ['type' => 'string'], $name => $property]],
        ];
        $invoice = $this->parser
            ->parseArray((new OpenApiConverter)->convert(['openapi' => '3.1.0', 'components' => ['schemas' => $schemas]]))
            ->firstOrFail(fn (EntityDefinition $entity) => $entity->name === 'Invoice');

        $this->assertForeignKey($invoice, 'customer_id', $nullable, ['number']);
    }

    /**
     * @return array<string, array{string, array<string, mixed>, array<int, string>, bool}>
     */
    public static function openApiProperties(): array
    {
        return [
            'required' => ['customer_id', ['type' => 'integer'], ['customer_id'], false],
            'required, in camel case' => ['customerId', ['type' => 'integer'], ['customerId'], false],
            'nullable' => ['customer_id', ['type' => ['integer', 'null']], ['customer_id'], true],
            'nullable, in camel case' => ['customerId', ['type' => 'integer', 'nullable' => true], ['customerId'], true],
            'left out of required' => ['customerId', ['type' => 'integer'], [], true],
        ];
    }

    #[Test]
    public function the_manifest_stores_an_optional_relation_and_reads_it_back(): void
    {
        $optional = new RelationshipDefinition('manyToOne', 'Customer', 'customer', nullable: true);
        $required = new RelationshipDefinition('manyToOne', 'Customer', 'customer');

        $this->assertSame(['type' => 'manyToOne', 'relatedModel' => 'Customer', 'role' => 'customer', 'nullable' => true], $optional->toArray());
        $this->assertSame(['type' => 'manyToOne', 'relatedModel' => 'Customer', 'role' => 'customer'], $required->toArray());
        $this->assertEquals($optional, RelationshipDefinition::fromArray($optional->toArray()));
        $this->assertEquals($required, RelationshipDefinition::fromArray($required->toArray()));
    }
}
