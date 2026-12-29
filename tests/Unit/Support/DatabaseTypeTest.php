<?php

declare(strict_types=1);

namespace nameless\CodeGenerator\Tests\Unit\Support;

use nameless\CodeGenerator\Support\TypeNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class DatabaseTypeTest extends TestCase
{
    /**
     * @return array<string, array{string, array<int, string>}>
     */
    public static function sizes(): array
    {
        return [
            'short varchar' => ['varchar(60)', ['max:60']],
            'long varchar' => ['varchar(500)', ['max:500']],
            'default varchar' => ['varchar(255)', []],
            'varchar of SQLite' => ['varchar', []],
            'char' => ['char(2)', ['max:2']],
            'varchar of PostgreSQL' => ['character varying(120)', ['max:120']],
            'nvarchar of SQL Server' => ['nvarchar(80)', ['max:80']],
            'decimal' => ['decimal(12,4)', ['between:-99999999.9999,99999999.9999']],
            'default decimal' => ['decimal(8,2)', []],
            'whole decimal' => ['decimal(5,0)', ['between:-99999,99999']],
            'fraction' => ['decimal(2,2)', ['between:-0.99,0.99']],
            'numeric of PostgreSQL' => ['numeric(10,3)', ['between:-9999999.999,9999999.999']],
            'unsigned decimal' => ['decimal(6,2) unsigned', ['between:-9999.99,9999.99']],
            'integer' => ['int(11)', []],
            'binary' => ['varbinary(16)', []],
        ];
    }

    /**
     * @param  array<int, string>  $rules
     */
    #[Test]
    #[DataProvider('sizes')]
    public function the_size_of_a_column_becomes_a_rule(string $type, array $rules): void
    {
        $this->assertSame($rules, TypeNormalizer::databaseSizeRules($type));
    }

    #[Test]
    public function the_values_of_an_enum_column_are_read(): void
    {
        $this->assertSame(['draft', "it's", 'a,b'], TypeNormalizer::databaseEnumValues("enum('draft','it''s','a,b')"));
        $this->assertSame([], TypeNormalizer::databaseEnumValues('varchar(20)'));
    }

    #[Test]
    public function a_tinyint_of_one_digit_is_a_boolean(): void
    {
        $this->assertSame('boolean', TypeNormalizer::fromDatabaseType('tinyint(1)'));
        $this->assertSame('integer', TypeNormalizer::fromDatabaseType('tinyint'));
    }
}
