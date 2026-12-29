<?php

declare(strict_types=1);

namespace nameless\CodeGenerator\Support;

/**
 * Central type normalization used by every input source (JSON diagrams,
 * YAML schema files, Mermaid diagrams, database introspection).
 */
class TypeNormalizer
{
    private const SCHEMA_TYPES = [
        'int' => ['integer', 'int', 'long', 'tinyint', 'smallint', 'mediumint', 'short', 'byte'],
        'bigint' => ['bigint', 'biginteger'],
        'string' => ['str', 'string', 'varchar', 'char', 'enum', 'set', 'java.time.offsetdatetime', 'java.time.localdate'],
        'text' => ['text', 'longtext', 'mediumtext', 'tinytext', 'clob'],
        'bool' => ['boolean', 'bool'],
        'float' => ['float', 'double', 'real', 'number'],
        'decimal' => ['decimal', 'java.math.bigdecimal', 'money'],
        'date' => ['date', 'localdate'],
        'datetime' => ['datetime', 'timestamp', 'localdatetime'],
        'time' => ['time', 'localtime'],
        'json' => ['json', 'jsonb', 'array', 'list', 'map', 'object', 'java.util.map', 'java.util.list'],
        'uuid' => ['uuid'],
    ];

    /**
     * Normalize type names from schema-like sources (UML, Java, YAML, Mermaid)
     * to the field type vocabulary accepted by FieldDefinition. Unknown types
     * become strings, and list_* types (list_uuid, list_string) become json.
     */
    public static function fromSchemaType(string $type): string
    {
        $lower = strtolower($type);

        foreach (self::SCHEMA_TYPES as $normalized => $names) {
            if (in_array($lower, $names, true)) {
                return $normalized;
            }
        }

        return str_starts_with($lower, 'list_') ? 'json' : 'string';
    }

    public static function isKnownSchemaType(string $type): bool
    {
        $lower = strtolower($type);

        return str_starts_with($lower, 'list_') || in_array($lower, array_merge(...array_values(self::SCHEMA_TYPES)), true);
    }

    /**
     * Map driver-specific database column types (varchar(255), tinyint(1), ...)
     * to the field type vocabulary used by make:fullapi.
     */
    public static function fromDatabaseType(string $rawType): string
    {
        $t = strtolower($rawType);

        return match (true) {
            str_starts_with($t, 'tinyint(1)') => 'boolean',
            str_contains($t, 'char'), str_contains($t, 'varchar'), $t === 'string' => 'string',
            str_contains($t, 'text') => 'text',
            str_contains($t, 'bigint'), $t === 'int8' => 'bigint',
            str_contains($t, 'int') => 'integer',
            str_contains($t, 'bool') => 'boolean',
            str_contains($t, 'decimal'), str_contains($t, 'numeric') => 'decimal',
            str_contains($t, 'float'), str_contains($t, 'double'), str_contains($t, 'real') => 'float',
            str_contains($t, 'json') => 'json',
            str_contains($t, 'datetime'), str_contains($t, 'timestamp') => 'datetime',
            str_contains($t, 'date') => 'date',
            str_contains($t, 'time') => 'time',
            str_contains($t, 'uuid') => 'uuid',
            default => 'string',
        };
    }

    /**
     * What the size of a database column asks of a value: varchar(60) gives max:60,
     * and smallint between:-32768,32767. The default sizes, varchar(255) and
     * decimal(8,2), give nothing.
     *
     * @return array<int, string>
     */
    public static function databaseSizeRules(string $rawType, string $driver = ''): array
    {
        $t = strtolower($rawType);

        if (preg_match('/^((?:tiny|small|medium|big)?int|integer)\b(.*)$/', $t, $m) === 1) {
            // SQLite stores 64 bits whatever the name, and tinyint(1) is a boolean
            return $driver === 'sqlite' || str_starts_with($t, 'tinyint(1)')
                ? []
                : self::integerRules($m[1], str_contains($m[2], 'unsigned') || ($driver === 'sqlsrv' && $m[1] === 'tinyint'));
        }

        if (preg_match('/^n?(?:var)?char(?:acter)?(?: varying)?\((\d+)\)$/', $t, $m) === 1) {
            return $m[1] === '255' ? [] : ["max:{$m[1]}"];
        }

        if (preg_match('/^(?:decimal|numeric)\((\d+)(?:,\s*(\d+))?\)/', $t, $m) !== 1) {
            return [];
        }

        $places = (int) ($m[2] ?? 0);
        if ([(int) $m[1], $places] === [8, 2]) {
            return [];
        }

        $limit = (str_repeat('9', max(0, (int) $m[1] - $places)) ?: '0').($places > 0 ? '.'.str_repeat('9', $places) : '');

        return ["between:-{$limit},{$limit}"];
    }

    /**
     * @return array<int, string>
     */
    private static function integerRules(string $type, bool $unsigned): array
    {
        $bits = ['tinyint' => 8, 'smallint' => 16, 'mediumint' => 24, 'bigint' => 64][$type] ?? 32;

        return match (true) {
            $bits === 64 => $unsigned ? ['min:0'] : [],
            $unsigned => ['between:0,'.(2 ** $bits - 1)],
            default => ['between:-'.(2 ** ($bits - 1)).','.(2 ** ($bits - 1) - 1)],
        };
    }

    /**
     * The default of a database column, written as a field declares it. Null when
     * there is none, or when only the database can compute it.
     */
    public static function databaseDefault(?string $raw, string $type, string $driver): ?string
    {
        if ($raw === null) {
            return null;
        }

        $value = self::withoutWrapping($raw, $driver);
        $quoted = preg_match("/^N?'(.*)'$/is", $value, $m) === 1;
        $literal = $quoted ? str_replace(["''", "\\'"], "'", $m[1]) : $value;

        if (! $quoted && strtoupper($literal) === 'NULL') {
            return null;
        }

        return match ($type) {
            'integer', 'bigint', 'float', 'decimal' => is_numeric($literal) ? $literal : null,
            'boolean' => ['1' => '1', 'true' => '1', 't' => '1', '0' => '0', 'false' => '0', 'f' => '0'][strtolower($literal)] ?? null,
            'datetime' => self::isNow($literal) ? 'CURRENT_TIMESTAMP' : self::realDate($literal),
            'date' => self::realDate($literal),
            'time' => preg_match('/^\d\d:\d\d/', $literal) === 1 ? $literal : null,
            // MySQL gives text without its quotes, and no literal to a TEXT or a JSON
            default => $quoted || is_numeric($literal) || ($driver === 'mysql' && $type === 'string' && preg_match('/\w\(.*\)$/s', $literal) === 0)
                ? $literal
                : null,
        };
    }

    /**
     * PostgreSQL casts its defaults ('draft'::text), and SQL Server puts them in parentheses.
     */
    private static function withoutWrapping(string $default, string $driver): string
    {
        if (! in_array($driver, ['pgsql', 'sqlsrv'], true)) {
            return $default;
        }

        if ($driver === 'pgsql') {
            $default = (string) preg_replace('/::[\w ."(),\[\]]+$/', '', $default);
        }

        while (preg_match('/^\((.*)\)$/s', $default, $m) === 1) {
            $default = $m[1];
        }

        return $default;
    }

    private static function isNow(string $default): bool
    {
        return preg_match('/^(?:current_timestamp|localtimestamp|now|getdate|sysdatetime)(?:\(\d*\))?$/i', $default) === 1;
    }

    /**
     * Old MySQL tables hold 0000-00-00, which a strict server refuses.
     */
    private static function realDate(string $default): ?string
    {
        return preg_match('/^(\d{4})-(\d\d)-(\d\d)/', $default, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1])
            ? $default
            : null;
    }

    /**
     * The values of an enum column of MySQL or MariaDB, whose type lists them.
     *
     * @return array<int, string>
     */
    public static function databaseEnumValues(string $rawType): array
    {
        if (preg_match('/^enum\((.*)\)$/is', $rawType, $m) !== 1) {
            return [];
        }

        preg_match_all("/'((?:[^']|'')*)'/", $m[1], $values);

        return str_replace("''", "'", $values[1]);
    }
}
