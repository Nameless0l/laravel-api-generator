<?php

declare(strict_types=1);

namespace nameless\CodeGenerator\Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use nameless\CodeGenerator\EntitiesGenerator\MigrationGenerator;
use nameless\CodeGenerator\Tests\AssertsRules;
use nameless\CodeGenerator\Tests\TestCase;
use nameless\CodeGenerator\ValueObjects\FieldDefinition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class ColumnSizeTest extends TestCase
{
    use AssertsRules;

    /**
     * @param  array<int, mixed>  $accepted
     * @param  array<int, mixed>  $refused
     */
    #[Test]
    #[DataProvider('fields')]
    public function a_column_holds_every_value_its_rules_accept(string $field, string $column, string $rules, array $accepted, array $refused): void
    {
        $name = (string) strtok($field, ':');
        $values = fn (array $values) => array_map(fn (mixed $value) => [$name => $value], $values);

        $this->assertSame("\$table->{$column};", $this->column($field));
        $this->assertSame("'{$name}' => '{$rules}',", $this->line($field));
        $this->assertVerdicts($field, $values($accepted), [[], ...$values($refused)]);

        $this->assertSame("'{$name}' => 'sometimes|{$rules}',", $this->line($field, update: true));
        $this->assertVerdicts($field, [[], ...$values($accepted)], $values($refused), update: true);
    }

    /**
     * @return array<string, array{string, string, string, array<int, mixed>, array<int, mixed>}>
     */
    public static function fields(): array
    {
        return [
            'a string longer than 255 characters' => [
                "address: { type: string, rules: 'max:500' }",
                "string('address', 500)",
                'required|string|max:500',
                [str_repeat('a', 500)],
                [str_repeat('a', 501)],
            ],
            'a string longer than 1000 characters' => [
                "story: { type: string, rules: 'max:1001' }",
                "text('story')",
                'required|string|max:1001',
                [str_repeat('a', 1001)],
                [str_repeat('a', 1002)],
            ],
            'a string with a default, which a text cannot have on MySQL' => [
                "motto: { type: string, default: none, rules: 'max:2000' }",
                "string('motto', 1000)->default('none')",
                'required|string|max:2000|max:1000',
                [str_repeat('a', 1000)],
                [str_repeat('a', 1001)],
            ],
            'a decimal' => [
                'price: decimal',
                "decimal('price')",
                'required|numeric|between:-999999.99,999999.99',
                [999999.99, '-999999.99', 0],
                [1000000, '1500000', -1000000, '999999.991', 'free'],
            ],
            'a decimal with both bounds' => [
                "budget: { type: decimal, rules: 'min:0|max:100000000' }",
                "decimal('budget', 11, 2)",
                'required|numeric|min:0|max:100000000',
                [0, 1500000, 100000000],
                [-1, 100000001],
            ],
            'a decimal with a lower bound' => [
                "fee: { type: decimal, rules: 'min:0' }",
                "decimal('fee')",
                'required|numeric|min:0|max:999999.99',
                [0, 999999.99],
                [-0.01, 1000000],
            ],
            'a decimal with an upper bound' => [
                "discount: { type: decimal, rules: 'lte:0' }",
                "decimal('discount')",
                'required|numeric|lte:0|min:-999999.99',
                [0, -999999.99],
                [0.01, -1000000],
            ],
            'a decimal with more places' => [
                "rate: { type: decimal, rules: 'decimal:0,4' }",
                "decimal('rate', 10, 4)",
                'required|numeric|decimal:0,4|between:-999999.9999,999999.9999',
                ['0.1234', '999999.9999'],
                ['0.12345', '1000000'],
            ],
            'a decimal whose bound has more places' => [
                "weight: { type: decimal, rules: 'min:0|max:999999.999' }",
                "decimal('weight', 9, 3)",
                'required|numeric|min:0|max:999999.999',
                ['999999.999', '999999.996', 0],
                ['999999.9991', 1000000],
            ],
            'a decimal of eight digits' => [
                "amount: { type: decimal, rules: 'digits:8' }",
                "decimal('amount', 10, 2)",
                'required|numeric|digits:8|between:-99999999.99,99999999.99',
                [12345678, '99999999'],
                [1234567, 123456789, '123456.78'],
            ],
            'a float' => [
                'latitude: float',
                "double('latitude')",
                'required|numeric',
                [48.85837009, '-179.123456789', 1.5e12],
                ['north'],
            ],
            'an integer larger than four bytes' => [
                "total: { type: integer, rules: 'max:5000000000' }",
                "bigInteger('total')",
                'required|integer|max:5000000000',
                [5000000000],
                [5000000001],
            ],
            'an integer of thirteen digits' => [
                "barcode: { type: integer, rules: 'digits:13' }",
                "bigInteger('barcode')",
                'required|integer|digits:13',
                [4006381333931],
                [400638133393, 40063813339310],
            ],
            'a plain integer' => [
                'views: integer',
                "integer('views')",
                'required|integer',
                [0, -12],
                [1.5],
            ],
        ];
    }

    #[Test]
    #[DataProvider('sizes')]
    public function the_size_comes_from_the_rules_and_the_default(string $type, string $rules, string $column, ?string $default = null): void
    {
        $field = new FieldDefinition('size', $type, default: $default, validationRules: explode('|', $rules));

        $this->assertSame("\$table->{$column};", MigrationGenerator::columnDefinition($field));
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: string, 3?: string}>
     */
    public static function sizes(): iterable
    {
        yield 'max, the default length' => ['string', 'max:255', "string('size')"];
        yield 'between' => ['string', 'between:1,500', "string('size', 500)"];
        yield 'size' => ['string', 'size:300', "string('size', 300)"];
        yield 'the shortest length' => ['string', 'max:500|between:1,300', "string('size', 300)"];
        yield 'min is not a length' => ['string', 'min:300', "string('size')"];
        yield 'the longest string' => ['string', 'max:1000', "string('size', 1000)"];
        yield 'longer than a string' => ['string', 'max:1001', "text('size')"];
        yield 'longer than a string, with a default' => ['string', 'max:1001', "string('size', 1000)->default('none')", 'none'];
        yield 'a string, the longest text' => ['string', 'max:16383', "text('size')"];
        yield 'a string longer than a text' => ['string', 'max:16384', "longText('size')"];
        yield 'a string that holds a number' => ['string', 'numeric|max:500', "string('size')"];
        yield 'a string that holds a file' => ['string', 'file|max:20480', "string('size')"];
        yield 'a string that holds a document' => ['string', 'mimes:pdf|max:2048', "string('size')"];
        yield 'a text' => ['text', 'max:500', "text('size')"];
        yield 'the longest text' => ['text', 'max:16383', "text('size')"];
        yield 'longer than a text' => ['text', 'max:16384', "longText('size')"];
        yield 'a text that holds a number' => ['text', 'numeric|max:20000', "text('size')"];

        yield 'bounds that fit' => ['decimal', 'between:0,100', "decimal('size')"];
        yield 'an upper bound' => ['decimal', 'between:0,1000000', "decimal('size', 9, 2)"];
        yield 'a lower bound' => ['decimal', 'min:-1000000', "decimal('size', 9, 2)"];
        yield 'a size' => ['decimal', 'size:1000000', "decimal('size', 9, 2)"];
        yield 'gt' => ['decimal', 'gt:1000000', "decimal('size', 9, 2)"];
        yield 'gte' => ['decimal', 'gte:1000000', "decimal('size', 9, 2)"];
        yield 'lt' => ['decimal', 'lt:1000000', "decimal('size', 9, 2)"];
        yield 'lte' => ['decimal', 'lte:1000000', "decimal('size', 9, 2)"];
        yield 'the name of another field' => ['decimal', 'lt:budget1000000', "decimal('size')"];
        yield 'the tightest bounds' => ['decimal', 'max:500|max:1000000|min:-1000000|gt:0', "decimal('size')"];
        yield 'a bound with an exponent' => ['decimal', 'max:1e6', "decimal('size', 9, 2)"];
        yield 'digits that fit a decimal' => ['decimal', 'digits:6', "decimal('size')"];
        yield 'the digits of a decimal' => ['decimal', 'digits:8', "decimal('size', 10, 2)"];
        yield 'a range of digits of a decimal' => ['decimal', 'digits_between:1,9', "decimal('size', 11, 2)"];
        yield 'the most digits of a decimal' => ['decimal', 'max_digits:7', "decimal('size', 9, 2)"];
        yield 'more digits than a decimal holds' => ['decimal', 'digits:40', "decimal('size', 37, 2)"];
        yield 'a large default' => ['decimal', 'min:0', "decimal('size', 9, 2)->default('2500000')", '2500000'];
        yield 'the largest decimal' => ['decimal', 'decimal:0,40|max:1'.str_repeat('0', 40), "decimal('size', 65, 30)"];

        yield 'the places of multiple_of' => ['decimal', 'multiple_of:0.125', "decimal('size', 9, 3)"];
        yield 'the places of decimal' => ['decimal', 'decimal:3', "decimal('size', 9, 3)"];
        yield 'the places of the default' => ['decimal', 'min:0', "decimal('size', 10, 4)->default('0.0825')", '0.0825'];
        yield 'places and bounds' => ['decimal', 'decimal:0,3|max:1000000', "decimal('size', 10, 3)"];
        yield 'the places of a lower bound' => ['decimal', 'min:0.001', "decimal('size', 9, 3)"];
        yield 'the places of an upper bound' => ['decimal', 'max:999999.999', "decimal('size', 9, 3)"];
        yield 'the places of the tightest bound' => ['decimal', 'max:99.999|max:50', "decimal('size')"];

        yield 'the largest integer' => ['integer', 'between:-2147483648,2147483647', "integer('size')"];
        yield 'above the largest integer' => ['integer', 'max:2147483648', "bigInteger('size')"];
        yield 'below the smallest integer' => ['int', 'min:-2147483649', "bigInteger('size')"];
        yield 'digits that fit' => ['integer', 'digits:9', "integer('size')"];
        yield 'digits' => ['integer', 'digits:10', "bigInteger('size')"];
        yield 'a range of digits that fits' => ['integer', 'digits_between:1,9', "integer('size')"];
        yield 'a range of digits' => ['integer', 'digits_between:1,10', "bigInteger('size')"];
        yield 'the most digits that fit' => ['integer', 'max_digits:9', "integer('size')"];
        yield 'the most digits' => ['integer', 'max_digits:10', "bigInteger('size')"];
        yield 'the tightest of the digits and the bound' => ['integer', 'digits_between:1,12|max:100', "integer('size')"];
        yield 'a default above the largest integer' => ['integer', 'min:0', "bigInteger('size')->default('3000000000')", '3000000000'];
        yield 'a bigint' => ['bigint', 'max:10', "bigInteger('size')"];
        yield 'a float takes any size' => ['float', 'max:100000000|decimal:0,6', "double('size')"];
    }

    #[Test]
    #[DataProvider('keys')]
    public function a_key_is_never_longer_than_its_index(string $options, string $column, string $rules, mixed $accepted, mixed $refused): void
    {
        Schema::create('vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('code');
        });
        $field = "code: { type: string, {$options} }";

        $this->assertSame("\$table->{$column};", $this->column($field));
        $this->assertSame("'code' => ['required', {$rules}, Rule::unique('vouchers')],", $this->line($field));
        $this->assertVerdicts($field, [['code' => $accepted]], [[], ['code' => $refused]]);
        $this->assertVerdicts($field, [[], ['code' => $accepted]], [['code' => $refused]], update: true);
    }

    /**
     * @return array<string, array{string, string, string, mixed, mixed}>
     */
    public static function keys(): array
    {
        $letters = fn (int $count) => str_repeat('a', $count);

        return [
            'unique' => ["unique: true, rules: 'max:2048'", "string('code', 768)->unique()", "'string', 'max:2048', 'max:768'", $letters(768), $letters(769)],
            'unique, the longest' => ["unique: true, rules: 'max:768'", "string('code', 768)->unique()", "'string', 'max:768'", $letters(768), $letters(769)],
            'unique, longer than a text' => ["unique: true, rules: 'max:20000'", "string('code', 768)->unique()", "'string', 'max:20000', 'max:768'", $letters(768), $letters(769)],
            'unique, with a default' => ["unique: true, default: none, rules: 'max:2048'", "string('code', 768)->unique()->default('none')", "'string', 'max:2048', 'max:768'", $letters(768), $letters(769)],
            'unique, a number' => ["unique: true, rules: 'numeric|max:5000'", "string('code')->unique()", "'numeric', 'max:5000'", 5000, 5001],
            'primary' => ["primary: true, rules: 'max:500'", "string('code')->primary()", "'string', 'max:500', 'max:255'", $letters(255), $letters(256)],
            'primary, shorter' => ["primary: true, rules: 'max:60'", "string('code')->primary()", "'string', 'max:60'", $letters(60), $letters(61)],
            'primary and unique' => ["primary: true, unique: true, rules: 'max:500'", "string('code')->primary()", "'string', 'max:500', 'max:255'", $letters(255), $letters(256)],
        ];
    }

    #[Test]
    public function the_default_of_a_yaml_file_gives_its_places(): void
    {
        $this->assertStringStartsWith("\$table->decimal('tax', 11, 5)->default(", $this->column('tax: { type: decimal, default: 0.00001 }'));
        $this->assertStringStartsWith("\$table->decimal('tax', 10, 4)->default(", $this->column('tax: decimal default=0.0825'));
    }

    #[Test]
    public function a_decimal_is_read_with_the_places_of_its_column(): void
    {
        $cast = fn (string $field) => $this->entity($field)->fields->firstOrFail()->getCastType('Voucher');

        $this->assertSame("'decimal:2'", $cast('price: decimal'));
        $this->assertSame("'decimal:4'", $cast("rate: { type: decimal, rules: 'decimal:0,4' }"));
        $this->assertSame("'float'", $cast('latitude: float'));
    }

    #[Test]
    public function a_decimal_of_more_than_14_digits_is_text_in_php(): void
    {
        $type = fn (string $field) => $this->entity($field)->fields->firstOrFail()->getPhpType();

        $this->assertSame('float', $type('price: decimal'));
        $this->assertSame('float', $type("budget: { type: decimal, rules: 'max:999999999999.99' }"));
        $this->assertSame('string', $type("budget: { type: decimal, rules: 'max:9999999999999.99' }"));
        $this->assertSame('string', $type("balance: { type: decimal, rules: 'decimal:0,8|max:21000000' }"));
    }

    #[Test]
    public function the_bounds_of_the_column_complete_those_of_the_schema(): void
    {
        $rules = [
            "size: { type: decimal, rules: 'min:-1000000' }" => 'required|numeric|min:-1000000|max:9999999.99',
            "size: { type: decimal, rules: 'max:1000000' }" => 'required|numeric|max:1000000|min:-9999999.99',
            "size: { type: decimal, default: 2500000, rules: 'gt:0' }" => 'required|numeric|gt:0|max:9999999.99',
            "size: { type: decimal, rules: 'size:5' }" => 'required|numeric|size:5',
            "size: { type: decimal, rules: 'gt:0|lt:budget' }" => 'required|numeric|gt:0|lt:budget|max:999999.99',
            'size: { type: decimal, nullable: true }' => 'nullable|numeric|between:-999999.99,999999.99',
        ];

        foreach ($rules as $field => $expected) {
            $this->assertSame("'size' => '{$expected}',", $this->line($field));
        }
        $this->assertVerdicts('size: decimal nullable', [[], ['size' => null]], [['size' => 1000000]]);
    }

    #[Test]
    public function a_unique_decimal_is_bounded_too(): void
    {
        $this->assertSame(
            "'price' => ['required', 'numeric', 'between:-999999.99,999999.99', Rule::unique('vouchers')],",
            $this->line('price: decimal unique')
        );
    }

    private function column(string $field): string
    {
        return MigrationGenerator::columnDefinition($this->entity($field)->fields->firstOrFail());
    }
}
