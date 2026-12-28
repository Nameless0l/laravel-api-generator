<?php

declare(strict_types=1);

namespace nameless\CodeGenerator\ValueObjects;

/**
 * What a column must hold: the default of its field and every value the declared rules accept.
 */
final readonly class ColumnSize
{
    /**
     * Each rule that gives a bound, with the position of the bound among its arguments.
     */
    private const LENGTHS = ['max' => 0, 'between' => 1, 'size' => 0];

    private const UPPER_BOUNDS = [...self::LENGTHS, 'lt' => 0, 'lte' => 0];

    private const LOWER_BOUNDS = ['min' => 0, 'between' => 0, 'size' => 0, 'gt' => 0, 'gte' => 0];

    private const DIGITS = ['digits' => 0, 'digits_between' => 1, 'max_digits' => 0];

    /** @var array<int, DeclaredRule> */
    private array $rules;

    /**
     * @param  array<int, string>  $rules
     */
    public function __construct(array $rules, private ?string $default)
    {
        $this->rules = array_map(DeclaredRule::parse(...), $rules);
    }

    public function length(): ?int
    {
        $lengths = $this->arguments(self::LENGTHS);

        return $lengths === [] ? null : (int) min($lengths);
    }

    public function lowerBound(): ?string
    {
        $bounds = $this->arguments(self::LOWER_BOUNDS);

        return $bounds === [] ? null : max($bounds);
    }

    public function upperBound(): ?string
    {
        $bounds = $this->arguments(self::UPPER_BOUNDS);

        return $bounds === [] ? null : min($bounds);
    }

    public function fitsInteger(): bool
    {
        $digits = array_map(fn (string $count) => 10 ** (int) $count - 1, $this->arguments(self::DIGITS));
        $upperBounds = [...$this->arguments(self::UPPER_BOUNDS), ...$digits];

        foreach ([$this->lowerBound(), min($upperBounds ?: [null]), $this->default] as $number) {
            if (is_numeric($number) && ((float) $number < -2147483648 || (float) $number > 2147483647)) {
                return false;
            }
        }

        return true;
    }

    public function precision(): int
    {
        return $this->digitsBeforePoint() + $this->digitsAfterPoint();
    }

    public function digitsBeforePoint(): int
    {
        $numbers = array_filter([$this->lowerBound(), $this->upperBound(), $this->default], is_numeric(...));
        $needed = array_map(fn (string $number) => self::digits($number)[0], $numbers);
        $allowed = array_map('intval', $this->arguments(self::DIGITS));

        return min(35, max([6, ...$needed, ...$allowed]));
    }

    public function digitsAfterPoint(): int
    {
        $numbers = array_filter([$this->lowerBound(), $this->upperBound(), $this->default, ...$this->arguments(['multiple_of' => 0])], is_numeric(...));
        $needed = array_map(fn (string $number) => self::digits($number)[1], $numbers);
        $allowed = [...$this->arguments(['decimal' => 0]), ...$this->arguments(['decimal' => 1])];

        return min(30, max([2, ...$needed, ...array_map('intval', $allowed)]));
    }

    /**
     * @param  array<string, int>  $positions
     * @return array<int, string>
     */
    private function arguments(array $positions): array
    {
        $arguments = [];
        foreach ($this->rules as $rule) {
            $argument = $rule->parameters[$positions[$rule->name] ?? -1] ?? null;
            if (is_numeric($argument)) {
                $arguments[] = $argument;
            }
        }

        return $arguments;
    }

    /**
     * @return array{int, int} before the point, then after it
     */
    private static function digits(string $number): array
    {
        // PHP writes the default 0.00001 as 1.0E-5
        [$mantissa, $exponent] = [...explode('e', str_replace('.0e', 'e', strtolower($number))), '0'];
        [$whole, $places] = [...explode('.', ltrim($mantissa, '+-0')), ''];

        return [strlen($whole) + (int) $exponent, strlen($places) - (int) $exponent];
    }
}
