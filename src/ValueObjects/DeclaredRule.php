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
     */
    private function __construct(public string $name) {}

    public static function parse(string $rule): self
    {
        return new self(Str::snake(ValidationRuleParser::parse($rule)[0]));
    }
}
