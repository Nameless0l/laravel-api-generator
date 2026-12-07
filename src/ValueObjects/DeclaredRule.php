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
     * The rules of one item of a schema. A pattern may hold a pipe, so it runs to the end of the item.
     *
     * @return array<int, string>
     */
    public static function split(string $item): array
    {
        $rules = explode('|', $item);
        foreach ($rules as $position => $rule) {
            if (in_array(self::parse($rule)->name, ['regex', 'not_regex'], true)) {
                return explode('|', $item, $position + 1);
            }
        }

        return $rules;
    }

    public static function parse(string $rule): self
    {
        [$name, $parameters] = ValidationRuleParser::parse($rule);

        return new self(Str::snake($name), array_map(fn (mixed $parameter) => trim((string) $parameter), array_values($parameters)));
    }
}
