<?php

declare(strict_types=1);

namespace nameless\CodeGenerator\ValueObjects;

use DateTimeImmutable;
use Illuminate\Support\Str;
use InvalidArgumentException;

final readonly class FieldDefinition
{
    /**
     * Types offered to editors. The aliases below stay accepted.
     */
    public const CANONICAL_TYPES = [
        'string', 'text', 'integer', 'bigint', 'float', 'decimal', 'boolean',
        'json', 'date', 'datetime', 'timestamp', 'time', 'uuid',
    ];

    private const TYPE_ALIASES = ['int', 'bool', 'UUID'];

    private const OTHER_TYPES = [
        'integer', 'numeric', 'decimal', 'boolean',
        'array', 'list', 'contains', 'doesnt_contain', 'in_array_keys', 'required_array_keys',
        'file', 'image', 'mimes', 'mimetypes', 'extensions', 'dimensions',
    ];

    /**
     * Laravel compares two times with the first format of date_format only.
     */
    private const COMPARED_TIME = 'regex:/^(?!2[4-9])[0-2]\d:[0-5]\d(:[0-5]\d)?$/';

    /**
     * All the strings of a table share 65535 bytes on MySQL.
     */
    private const LONGEST_STRING = 1000;

    /**
     * The characters of four bytes that fit in a TEXT of MySQL.
     */
    private const LONGEST_TEXT = 16383;

    /**
     * The characters of four bytes that fit in an index of MySQL.
     */
    private const LONGEST_UNIQUE = 768;

    /**
     * The foreign keys toward a primary string are this long.
     */
    private const LONGEST_PRIMARY = 255;

    /**
     * The declared rules that take the place of each derived one.
     */
    private const REPLACED_BY = [
        'required' => ['required', 'nullable', 'sometimes', 'filled', 'present', 'required_if*', 'required_unless', 'required_with*', 'present_*', 'missing*', 'prohibited*', 'exclude*'],
        'nullable' => ['nullable', 'required'],
        'string' => ['string', ...self::OTHER_TYPES],
        'max:255' => ['max', 'between', 'size', ...self::OTHER_TYPES],
        'integer' => ['integer'],
        'boolean' => ['boolean'],
        'uuid' => ['uuid'],
        'numeric' => ['numeric'],
        'array' => ['array', 'json', 'string'],
        'date' => ['date', 'date_format'],
        'date_format:H:i,H:i:s' => ['date_format'],
        self::COMPARED_TIME => ['date_format'],
    ];

    /** @var array<int, string> */
    public array $validationRules;

    /**
     * @param  array<int, string>  $validationRules
     * @param  array<string, mixed>  $attributes
     */
    public function __construct(
        public string $name,
        public string $type,
        public bool $nullable = false,
        public bool $unique = false,
        public ?string $default = null,
        array $validationRules = [],
        public array $attributes = []
    ) {
        $this->validateName($name);
        $this->validateType($type);
        $this->validationRules = collect($validationRules)->flatMap(DeclaredRule::split(...))->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'name' => $this->name,
            'type' => $this->type,
            'nullable' => $this->nullable ?: null,
            'unique' => $this->unique ?: null,
            'default' => $this->default,
            'validationRules' => $this->validationRules ?: null,
            'attributes' => $this->attributes ?: null,
        ], fn (mixed $value) => $value !== null);
    }

    /**
     * @param  array<mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $name = $data['name'] ?? null;
        $type = $data['type'] ?? null;
        if (! is_string($name) || ! is_string($type)) {
            throw new InvalidArgumentException('A field needs a name and a type');
        }

        $default = $data['default'] ?? null;
        $rules = $data['validationRules'] ?? [];
        /** @var array<string, mixed> $attributes */
        $attributes = is_array($data['attributes'] ?? null) ? $data['attributes'] : [];

        return new self(
            name: $name,
            type: $type,
            nullable: ($data['nullable'] ?? false) === true,
            unique: ($data['unique'] ?? false) === true,
            default: is_scalar($default) ? (string) $default : null,
            validationRules: is_array($rules) ? array_values(array_filter($rules, 'is_string')) : [],
            attributes: $attributes,
        );
    }

    private function validateName(string $name): void
    {
        if (empty(trim($name))) {
            throw new InvalidArgumentException('Field name cannot be empty');
        }

        if (! preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $name)) {
            throw new InvalidArgumentException("Invalid field name: {$name}");
        }
    }

    private function validateType(string $type): void
    {
        if (! in_array($type, [...self::CANONICAL_TYPES, ...self::TYPE_ALIASES], true)) {
            throw new InvalidArgumentException("Unsupported field type: {$type}");
        }
    }

    public function getDatabaseType(): string
    {
        return match ($this->type) {
            'string', 'text' => match (true) {
                $this->getLength() > self::LONGEST_TEXT => 'longText',
                $this->getLength() > self::LONGEST_STRING, $this->type === 'text' => 'text',
                default => 'string',
            },
            'integer', 'int' => $this->getSize()->fitsInteger() ? 'integer' : 'bigInteger',
            'boolean', 'bool' => 'boolean',
            'float' => 'double',
            'decimal' => 'decimal',
            'json' => 'json',
            'date' => 'date',
            'time' => 'time',
            'datetime' => 'dateTime',
            'timestamp' => 'timestamp',
            'uuid', 'UUID' => 'uuid',
            'bigint' => 'bigInteger',
            default => 'string'
        };
    }

    /**
     * The type a relation records for this key: that of its column, so an
     * integer too large for 32 bits is a bigint.
     */
    public function getKeyColumnType(): string
    {
        return $this->getDatabaseType() === 'bigInteger' ? 'bigint' : $this->type;
    }

    /**
     * What follows the name of the column in its migration, empty for the default size.
     *
     * @return array<int, int>
     */
    public function getColumnArguments(): array
    {
        $size = $this->getSize();
        $arguments = match ($this->getDatabaseType()) {
            'string' => [$this->getLength()],
            'decimal' => [$size->precision(), $size->digitsAfterPoint()],
            default => [],
        };

        return in_array($arguments, [[255], [8, 2]], true) ? [] : $arguments;
    }

    /**
     * The same field, bounded by what its column can hold where the declared rules allow more.
     */
    public function withColumnBounds(): self
    {
        $bounds = match ($this->type) {
            'string' => $this->getLength() < $this->getDeclaredLength() ? ["max:{$this->getLength()}"] : [],
            'decimal' => $this->getDecimalBounds(),
            default => [],
        };

        return new self($this->name, $this->type, $this->nullable, $this->unique, $this->default, [...$this->validationRules, ...$bounds], $this->attributes);
    }

    /**
     * @return array<int, string>
     */
    private function getDecimalBounds(): array
    {
        $size = $this->getSize();
        $limit = str_repeat('9', $size->digitsBeforePoint()).'.'.str_repeat('9', $size->digitsAfterPoint());

        return match (true) {
            $size->lowerBound() === null && $size->upperBound() === null => ["between:-{$limit},{$limit}"],
            $size->lowerBound() === null => ["min:-{$limit}"],
            $size->upperBound() === null => ["max:{$limit}"],
            default => [],
        };
    }

    public function getPhpType(): string
    {
        return match ($this->type) {
            'string', 'text', 'uuid', 'UUID' => 'string',
            'integer', 'int', 'bigint' => 'int',
            'boolean', 'bool' => 'bool',
            'float' => 'float',
            // A float reaches the database with 14 digits
            'decimal' => $this->getSize()->precision() > 14 ? 'string' : 'float',
            'json' => 'array',
            'date', 'datetime', 'timestamp', 'time' => 'string',
            default => 'string'
        };
    }

    /**
     * What Eloquent returns for the attribute once cast: `decimal:2` gives a
     * string. Enum classes come unqualified.
     */
    public function getAttributePhpType(string $entity): string
    {
        return match (true) {
            $this->isEnum() => $this->getEnumClass($entity),
            in_array($this->type, ['date', 'datetime', 'timestamp'], true) => 'Carbon',
            $this->type === 'decimal' => 'string',
            default => $this->getPhpType(),
        };
    }

    /**
     * What the type asks for, less what the declared rules already settle.
     * Rule::unique() and Rule::enum() need a table or a class, so
     * RequestGenerator writes them.
     *
     * @return array<int, string>
     */
    public function getDerivedRules(): array
    {
        $type = match ($this->type) {
            'string' => ['string', 'max:255'],
            'integer', 'int', 'bigint' => ['integer'],
            'boolean', 'bool' => ['boolean'],
            'uuid', 'UUID' => ['uuid'],
            'float', 'decimal' => ['numeric'],
            'json' => ['array'],
            'date', 'datetime', 'timestamp' => ['date'],
            'time' => [$this->declares(['after*', 'before*', 'date_equals']) ? self::COMPARED_TIME : 'date_format:H:i,H:i:s'],
            default => ['string'],
        };

        $derived = [$this->nullable ? 'nullable' : 'required', ...($this->isEnum() ? [] : $type)];

        return array_values(array_filter($derived, fn (string $rule) => ! $this->declares(self::REPLACED_BY[$rule])));
    }

    /**
     * Whether every request that leaves the field out is refused.
     */
    public function isRequired(): bool
    {
        return in_array('required', $this->getDerivedRules(), true)
            || ($this->declares(['required', 'present']) && ! $this->declares(['sometimes', 'exclude*']));
    }

    /**
     * Whether a request the rules accept can leave the column without a value,
     * although it is NOT NULL and has no default.
     */
    public function canMissItsValue(): bool
    {
        return ! $this->nullable && $this->default === null && ! $this->isRequired();
    }

    public function defaultsToNow(): bool
    {
        return $this->default !== null
            && in_array($this->type, ['datetime', 'timestamp'], true)
            && strtoupper($this->default) === 'CURRENT_TIMESTAMP';
    }

    /**
     * @param  array<int, string>  $names
     */
    private function declares(array $names): bool
    {
        return collect($this->validationRules)->contains(fn (string $rule) => Str::is($names, DeclaredRule::parse($rule)->name));
    }

    /**
     * The formats a declared date_format accepts for a date or a time.
     *
     * @return array<int, string>
     */
    public function getDateFormats(): array
    {
        if ($this->isEnum() || ! in_array($this->type, ['date', 'datetime', 'timestamp', 'time'], true)) {
            return [];
        }

        foreach ($this->validationRules as $rule) {
            $rule = DeclaredRule::parse($rule);
            if ($rule->name === 'date_format') {
                return $rule->parameters;
            }
        }

        return [];
    }

    /**
     * What the database reads, when one of the declared formats is not read
     * right as it is: PHP takes 05/04/2026 for the 4th of May.
     */
    public function getStorageFormat(): ?string
    {
        [$iso, $needed, $target] = match ($this->type) {
            'time' => ['H:i', '/[gGhH]/', 'H:i:s'],
            'date' => ['Y-m-d', '/[yY]/', 'Y-m-d'],
            default => ['Y-m-d', '/[yY]/', 'Y-m-d H:i:s'],
        };

        $formats = $this->getDateFormats();
        $complete = collect($formats)->every(fn (string $format) => preg_match($needed, (string) preg_replace('/\\\\./', '', $format)) === 1);
        $readable = collect($formats)->every(fn (string $format) => str_starts_with($format, $iso) && ! str_contains($format, 'A') && ! str_contains($format, 'a'));

        return $complete && ! $readable ? $target : null;
    }

    /**
     * A date a request can send, in the first declared format.
     */
    public function getSampleDate(): ?string
    {
        $format = $this->getDateFormats()[0] ?? null;

        return $format === null ? null : (new DateTimeImmutable($this->type === 'time' ? '2025-01-01 10:30:00' : '2025-01-01 00:00:00'))->format($format);
    }

    /**
     * The text, cut to the length the declared rules accept.
     */
    public function shorten(string $text): string
    {
        return rtrim(substr($text, 0, $this->getTextLimit()));
    }

    /**
     * A number a request can send, within the declared bounds.
     */
    public function getSampleNumber(): string
    {
        $whole = in_array($this->type, ['integer', 'int', 'bigint'], true);
        $usual = $whole ? 1 : 10.5;
        $lower = $this->getSize()->lowerBound();
        $upper = $this->getSize()->upperBound();

        $number = match (true) {
            ($lower === null || $usual >= (float) $lower) && ($upper === null || $usual <= (float) $upper) => $usual,
            $upper === null => (float) $lower + 1,
            $lower === null => (float) $upper - 1,
            default => ((float) $lower + (float) $upper) / 2,
        };

        return $whole ? (string) (int) $number : number_format($number, 2, '.', '');
    }

    private function getTextLimit(): ?int
    {
        return $this->declares(self::OTHER_TYPES) ? null : $this->getSize()->length();
    }

    private function getSize(): ColumnSize
    {
        return new ColumnSize($this->validationRules, $this->default);
    }

    private function getLength(): int
    {
        return min($this->getDeclaredLength(), match (true) {
            $this->type !== 'string' => PHP_INT_MAX,
            $this->isPrimary() => self::LONGEST_PRIMARY,
            $this->unique => self::LONGEST_UNIQUE,
            // MySQL refuses a literal default on a TEXT
            $this->default !== null => self::LONGEST_STRING,
            default => PHP_INT_MAX,
        });
    }

    private function getDeclaredLength(): int
    {
        return $this->declares(self::OTHER_TYPES) ? 255 : max(255, $this->getSize()->length() ?? 255);
    }

    public function isEnum(): bool
    {
        return isset($this->attributes['enum']) && is_array($this->attributes['enum']);
    }

    public function isPrimary(): bool
    {
        return ($this->attributes['primary'] ?? false) === true;
    }

    public function asAdded(): self
    {
        return new self($this->name, $this->type, $this->nullable, $this->unique, $this->default, $this->validationRules, [...$this->attributes, 'added' => true]);
    }

    /**
     * Added with --add-fields, so its column lives in its own migration.
     */
    public function wasAdded(): bool
    {
        return ($this->attributes['added'] ?? false) === true;
    }

    public function getKeyType(): string
    {
        return match ($this->type) {
            'integer', 'int', 'bigint' => 'int',
            default => 'string',
        };
    }

    public function getEnumClass(string $entity): string
    {
        return Str::studly($entity).Str::studly($this->name);
    }

    /**
     * @return array<int, string>
     */
    public function getEnumValues(): array
    {
        $values = $this->isEnum() ? $this->attributes['enum'] : [];

        return array_values(array_map('strval', is_array($values) ? $values : []));
    }

    /**
     * Enum classes come unqualified: the caller imports App\Enums\{class}.
     */
    public function getCastType(string $entity): ?string
    {
        if ($this->isEnum()) {
            return $this->getEnumClass($entity).'::class';
        }

        return match ($this->type) {
            'json' => "'array'",
            'date' => "'date'",
            'datetime', 'timestamp' => "'datetime'",
            'boolean', 'bool' => "'boolean'",
            'decimal' => "'decimal:{$this->getSize()->digitsAfterPoint()}'",
            'float' => "'float'",
            default => null,
        };
    }

    /**
     * Enum classes come unqualified: the caller imports App\Enums\{class}.
     */
    public function getFakeValue(string $entity): string
    {
        if ($this->isEnum()) {
            return 'fake()->randomElement('.$this->getEnumClass($entity).'::cases())';
        }

        $shortest = $this->type === 'text' || $this->name === 'slug' ? 100 : 20;
        $limit = in_array($this->type, ['string', 'text'], true) ? $this->getTextLimit() : null;
        $highest = (int) floor((float) min(1000, $this->getSize()->upperBound() ?? 1000));

        $fake = match (true) {
            $limit !== null && $limit < $shortest => "fake()->lexify('".str_repeat('?', min($limit, 20))."')",
            in_array($this->type, ['float', 'decimal'], true) && $highest < 1000 => 'fake()->randomFloat(2, '.min(0, $highest).", {$highest})",
            in_array($this->type, ['integer', 'int', 'bigint'], true) => $this->getFakeInteger(),
            default => $this->getUsualFake(),
        };

        // Unique columns (and custom primary keys) need unique fakes,
        // otherwise factories collide as soon as a test creates a few rows.
        if (($this->unique || $this->isPrimary()) && str_starts_with($fake, 'fake()->')) {
            return 'fake()->unique()->'.substr($fake, strlen('fake()->'));
        }

        return $fake;
    }

    /**
     * randomNumber() gives nine digits at most, and nothing below zero.
     */
    private function getFakeInteger(): string
    {
        $size = $this->getSize();
        $lower = $size->lowerBound();
        $upper = $size->upperBound();
        if ((int) $lower <= 0 && (int) ($upper ?? 999999999) >= 999999999) {
            return $this->getUsualFake();
        }

        $highest = (int) ($upper ?? (int) $lower + 1000);
        $lowest = max((int) ($lower ?? $highest - 1000), $highest < 0 ? $highest - 1000 : 0);

        return "fake()->numberBetween({$lowest}, {$highest})";
    }

    private function getUsualFake(): string
    {
        return match ($this->type) {
            'string' => $this->name === 'slug' ? 'fake()->slug()' : 'fake()->word()',
            'integer', 'int', 'bigint' => 'fake()->randomNumber()',
            'boolean', 'bool' => 'fake()->boolean()',
            'text' => 'fake()->sentence()',
            'uuid', 'UUID' => 'fake()->uuid()',
            'float', 'decimal' => 'fake()->randomFloat(2, 1, 1000)',
            'json' => "['key' => 'value']",
            'date' => 'fake()->date()',
            'time' => 'fake()->time()',
            'datetime', 'timestamp' => "fake()->dateTime()->format('Y-m-d H:i:s')",
            default => 'fake()->word()'
        };
    }
}
