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
     * @return array<string, array{0: string, 1: array<int, string>, 2?: string}>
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
            'integer' => ['int(11)', ['between:-2147483648,2147483647']],
            'unsigned integer' => ['int unsigned', ['between:0,4294967295']],
            'integer of PostgreSQL' => ['integer', ['between:-2147483648,2147483647'], 'pgsql'],
            'integer of SQLite' => ['integer', [], 'sqlite'],
            'small integer' => ['smallint', ['between:-32768,32767']],
            'medium integer' => ['mediumint(8) unsigned', ['between:0,16777215']],
            'tiny integer' => ['tinyint', ['between:-128,127']],
            'tiny integer of SQL Server' => ['tinyint', ['between:0,255'], 'sqlsrv'],
            'boolean' => ['tinyint(1)', []],
            'large integer' => ['bigint', []],
            'unsigned large integer' => ['bigint(20) unsigned', ['min:0']],
            'binary' => ['varbinary(16)', []],
        ];
    }

    /**
     * @param  array<int, string>  $rules
     */
    #[Test]
    #[DataProvider('sizes')]
    public function the_size_of_a_column_becomes_a_rule(string $type, array $rules, string $driver = 'mysql'): void
    {
        $this->assertSame($rules, TypeNormalizer::databaseSizeRules($type, $driver));
    }

    /**
     * @return array<string, array{string, ?string, string, ?string}>
     */
    public static function defaults(): array
    {
        return [
            'none' => ['mysql', null, 'string', null],
            'text of MySQL' => ['mysql', "it's new", 'string', "it's new"],
            'empty text of MySQL' => ['mysql', '', 'string', ''],
            'function of MySQL' => ['mysql', 'uuid()', 'string', null],
            'text column of MySQL' => ['mysql', "_utf8mb4\\'x\\'", 'text', null],
            'text of MariaDB' => ['mariadb', "'it''s new'", 'string', "it's new"],
            'null of MariaDB' => ['mariadb', 'NULL', 'string', null],
            'now of MariaDB' => ['mariadb', 'current_timestamp()', 'datetime', 'CURRENT_TIMESTAMP'],
            'text of SQLite' => ['sqlite', "'draft'", 'string', 'draft'],
            'number of SQLite' => ['sqlite', "'0'", 'integer', '0'],
            'text of PostgreSQL' => ['pgsql', "'a::b'::character varying", 'string', 'a::b'],
            'enum of PostgreSQL' => ['pgsql', "'draft'::\"OrderStatus\"", 'string', 'draft'],
            'negative number of PostgreSQL' => ['pgsql', "'-1'::integer", 'integer', '-1'],
            'decimal of PostgreSQL' => ['pgsql', '(0)::numeric', 'decimal', '0'],
            'boolean of PostgreSQL' => ['pgsql', 'true', 'boolean', '1'],
            'now of PostgreSQL' => ['pgsql', 'now()', 'datetime', 'CURRENT_TIMESTAMP'],
            'date of PostgreSQL' => ['pgsql', "'2020-01-31'::date", 'date', '2020-01-31'],
            'sequence of PostgreSQL' => ['pgsql', "nextval('orders_id_seq'::regclass)", 'bigint', null],
            'function of PostgreSQL' => ['pgsql', 'gen_random_uuid()', 'uuid', null],
            'number of SQL Server' => ['sqlsrv', '((0))', 'integer', '0'],
            'text of SQL Server' => ['sqlsrv', "(N'draft')", 'string', 'draft'],
            'now of SQL Server' => ['sqlsrv', '(getdate())', 'datetime', 'CURRENT_TIMESTAMP'],
            'now for a date' => ['sqlite', 'CURRENT_TIMESTAMP', 'date', null],
            'zero date' => ['mysql', '0000-00-00 00:00:00', 'datetime', null],
            'time' => ['mysql', '08:30:00', 'time', '08:30:00'],
        ];
    }

    #[Test]
    #[DataProvider('defaults')]
    public function a_column_default_is_read_from_each_database(string $driver, ?string $raw, string $type, ?string $default): void
    {
        $this->assertSame($default, TypeNormalizer::databaseDefault($raw, $type, $driver));
    }

    #[Test]
    public function an_eight_byte_integer_of_postgresql_is_a_bigint(): void
    {
        $this->assertSame('bigint', TypeNormalizer::fromDatabaseType('int8'));
        $this->assertSame('integer', TypeNormalizer::fromDatabaseType('int4'));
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
