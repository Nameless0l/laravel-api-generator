<?php

declare(strict_types=1);

namespace nameless\CodeGenerator\Tests\Unit;

use nameless\CodeGenerator\EntitiesGenerator\EnumGenerator;
use nameless\CodeGenerator\EntitiesGenerator\MigrationGenerator;
use nameless\CodeGenerator\ValueObjects\FieldDefinition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class FittingSampleTest extends TestCase
{
    #[Test]
    public function a_text_sample_fits_the_declared_length(): void
    {
        $this->assertSame('te', (new FieldDefinition('code', 'string', validationRules: ['max:2']))->shorten('test_code'));
        $this->assertSame('Test', (new FieldDefinition('body', 'text', validationRules: ['max:5']))->shorten('Test text'));
        $this->assertSame('test_code', (new FieldDefinition('code', 'string'))->shorten('test_code'));
        $this->assertSame('test_code', (new FieldDefinition('code', 'string', validationRules: ['numeric', 'max:5']))->shorten('test_code'));
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function numbers(): array
    {
        return [
            'usual integer' => ['integer', 'min:0', '1'],
            'integer above its minimum' => ['integer', 'min:18', '19'],
            'integer in a range' => ['integer', 'between:10,20', '15'],
            'usual decimal' => ['decimal', 'between:-99.99,99.99', '10.50'],
            'decimal below its maximum' => ['decimal', 'max:5', '4.00'],
            'decimal in a range' => ['decimal', 'between:-9.99,9.99', '0.00'],
        ];
    }

    #[Test]
    #[DataProvider('numbers')]
    public function a_number_sample_respects_the_declared_bounds(string $type, string $rule, string $sample): void
    {
        $this->assertSame($sample, (new FieldDefinition('amount', $type, validationRules: [$rule]))->getSampleNumber());
    }

    /**
     * @return array<string, array{FieldDefinition, string}>
     */
    public static function fakes(): array
    {
        return [
            'short' => [new FieldDefinition('code', 'string', validationRules: ['max:2']), "fake()->lexify('??')"],
            'short and unique' => [new FieldDefinition('code', 'string', unique: true, validationRules: ['max:3']), "fake()->unique()->lexify('???')"],
            'short slug' => [new FieldDefinition('slug', 'string', validationRules: ['max:60']), "fake()->lexify('????????????????????')"],
            'long enough' => [new FieldDefinition('title', 'string', validationRules: ['max:60']), 'fake()->word()'],
            'small decimal' => [new FieldDefinition('rate', 'decimal', validationRules: ['between:-99.99,99.99']), 'fake()->randomFloat(2, 0, 99)'],
            'large decimal' => [new FieldDefinition('price', 'decimal', validationRules: ['max:5000']), 'fake()->randomFloat(2, 1, 1000)'],
        ];
    }

    #[Test]
    #[DataProvider('fakes')]
    public function a_factory_value_fits_its_column(FieldDefinition $field, string $fake): void
    {
        $this->assertSame($fake, $field->getFakeValue('Item'));
    }

    #[Test]
    public function enum_cases_have_valid_and_distinct_names(): void
    {
        $source = EnumGenerator::source('ItemKind', ['in-progress', '1', 'class', "it's", 'in progress']);

        foreach (["case InProgress = 'in-progress';", "case Value1 = '1';", "case ValueClass = 'class';", "case ItS = 'it\\'s';", "case InProgress5 = 'in progress';"] as $case) {
            $this->assertStringContainsString($case, $source);
        }
    }

    #[Test]
    public function a_quote_in_an_enum_value_is_escaped_in_the_migration(): void
    {
        $field = new FieldDefinition('kind', 'string', attributes: ['enum' => ['draft', "it's"]]);

        $this->assertSame("\$table->enum('kind', ['draft', 'it\\'\\'s']);", MigrationGenerator::columnDefinition($field));
    }
}
