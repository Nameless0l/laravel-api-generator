<?php

declare(strict_types=1);

namespace nameless\CodeGenerator\ValueObjects;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationRuleParser;

/**
 * A validation rule written in a schema, read the way Laravel reads it.
 */
final readonly class DeclaredRule
{
    /**
     * @param  string  $name  in snake case
     * @param  array<int, string>  $parameters
     */
    private function __construct(public string $name, public array $parameters) {}

    /**
     * Cut at every pipe, except inside the pattern of a regex.
     *
     * @return array<int, string>
     */
    public static function split(string $rules): array
    {
        $split = [];
        foreach (explode('|', $rules) as $piece) {
            $last = array_key_last($split);
            if ($last !== null && self::isOpenPattern($split[$last])) {
                $split[$last] .= "|{$piece}";
            } else {
                $split[] = $piece;
            }
        }

        return array_values(array_filter(array_map(trim(...), $split), fn (string $rule) => $rule !== ''));
    }

    private static function isOpenPattern(string $rule): bool
    {
        $rule = self::parse(trim($rule));
        if (! in_array($rule->name, ['regex', 'not_regex'], true)) {
            return false;
        }

        $pattern = (string) preg_replace('/\\\\./s', '', $rule->parameters[0] ?? '');
        $opening = substr($pattern, 0, 1);
        $closing = strtr($opening, '([{<', ')]}>');

        // It ends with its closing delimiter and its modifiers. Brackets may nest: {^a{2}$}
        return preg_match('/^.+'.preg_quote($closing, '/').'[a-z]*$/is', $pattern) !== 1
            || substr_count($pattern, $opening) > substr_count($pattern, $closing);
    }

    public static function parse(string $rule): self
    {
        [$name, $parameters] = ValidationRuleParser::parse($rule);

        return new self(Str::snake($name), array_map(fn (mixed $parameter) => trim((string) $parameter), array_values($parameters)));
    }
}
