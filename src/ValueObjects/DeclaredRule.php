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

    public static function parse(string $rule): self
    {
        [$name, $parameters] = ValidationRuleParser::parse($rule);

        return new self(Str::snake($name), array_map(fn (mixed $parameter) => trim((string) $parameter), array_values($parameters)));
    }
}
