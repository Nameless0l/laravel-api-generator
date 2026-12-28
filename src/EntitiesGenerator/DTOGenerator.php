<?php

declare(strict_types=1);

namespace nameless\CodeGenerator\EntitiesGenerator;

use Illuminate\Support\Collection;
use nameless\CodeGenerator\Exceptions\CodeGeneratorException;
use nameless\CodeGenerator\Support\PhpImports;
use nameless\CodeGenerator\ValueObjects\EntityDefinition;
use nameless\CodeGenerator\ValueObjects\FieldDefinition;
use nameless\CodeGenerator\ValueObjects\RelationshipDefinition;

class DTOGenerator extends AbstractGenerator
{
    public function getType(): string
    {
        return 'DTO';
    }

    public function getOutputPath(EntityDefinition $definition): string
    {
        return app_path("DTO/{$definition->name}DTO.php");
    }

    protected function generateContent(EntityDefinition $definition): string
    {
        if (in_array('provided', $definition->getFillableFields(), true)) {
            throw new CodeGeneratorException(
                "{$definition->name}.provided: the generated DTO keeps the list of sent fields in \$provided, rename the field.",
                'reserved_field_name'
            );
        }

        return self::withDateReader($this->processStub($definition), $definition->fields);
    }

    protected function getStubName(): string
    {
        return 'dto';
    }

    /**
     * @return array<string, string>
     */
    protected function getReplacements(EntityDefinition $definition): array
    {
        return [
            'modelName' => $definition->name,
            'attributes' => $this->generateAttributes($definition),
            'attributesFromValidated' => $this->generateFromValidated($definition),
        ];
    }

    public static function propertyLine(string $name, string $phpType): string
    {
        return "public ?{$phpType} \${$name} = null,";
    }

    public static function argumentLine(string $name, string $phpType, ?FieldDefinition $field): string
    {
        return "{$name}: ".self::validatedValue($name, $phpType, $field).',';
    }

    /**
     * Adds the method that reads the declared date formats, once, to a DTO that calls it.
     *
     * @param  Collection<int, FieldDefinition>  $fields
     */
    public static function withDateReader(string $content, Collection $fields): string
    {
        if (str_contains($content, 'function isoDate(') || $fields->every(fn (FieldDefinition $field) => $field->getStorageFormat() === null)) {
            return $content;
        }

        $method = <<<'PHP'
    /**
     * Rewrites a value sent in one of the validated formats the way the database reads it.
     *
     * @param  array<int, string>  $formats
     */
    private static function isoDate(string $value, array $formats, string $iso): string
    {
        foreach ($formats as $format) {
            $date = DateTimeImmutable::createFromFormat("!{$format}", $value);

            if ($date !== false && $date->format($format) === $value) {
                return $date->format($iso);
            }
        }

        return $value;
    }
PHP;
        $eol = str_contains($content, "\r\n") ? "\r\n" : "\n";
        $body = rtrim(substr($content, 0, (int) strrpos($content, '}')));
        $method = str_replace(["\r\n", "\n"], ["\n", $eol], $method);

        return PhpImports::add($body.$eol.$eol.$method.$eol.'}'.$eol, ['DateTimeImmutable']);
    }

    private function generateAttributes(EntityDefinition $definition): string
    {
        $lines = [];
        foreach ($this->properties($definition) as $name => $phpType) {
            $lines[] = self::propertyLine($name, $phpType);
        }

        return implode("\n        ", $lines);
    }

    private function generateFromValidated(EntityDefinition $definition): string
    {
        $fields = $definition->fields->keyBy('name');
        $lines = [];
        foreach ($this->properties($definition) as $name => $phpType) {
            $lines[] = self::argumentLine($name, $phpType, $fields->get($name));
        }

        return implode("\n            ", $lines);
    }

    /**
     * @return array<string, string> property name => PHP type
     */
    private function properties(EntityDefinition $definition): array
    {
        $fields = $definition->fields->mapWithKeys(fn (FieldDefinition $field) => [$field->name => $field->getPhpType()]);
        $foreignKeys = $definition->relationships
            ->filter(fn (RelationshipDefinition $rel) => $rel->requiresForeignKey())
            ->mapWithKeys(fn (RelationshipDefinition $rel) => [$rel->getForeignKeyName() => $rel->getForeignKeyPhpType()]);

        return $fields->merge($foreignKeys)->all();
    }

    private static function validatedValue(string $key, string $phpType, ?FieldDefinition $field): string
    {
        $value = "\$data['{$key}']";
        $storage = $field?->getStorageFormat();
        if ($field !== null && $storage !== null) {
            $formats = implode(', ', array_map(fn (string $format) => var_export($format, true), $field->getDateFormats()));

            return "isset({$value}) ? self::isoDate((string) {$value}, [{$formats}], '{$storage}') : null";
        }

        // A cast keeps 14 digits of a float
        $text = $field?->type === 'decimal' ? "(is_float({$value}) ? json_encode({$value}) : {$value})" : $value;

        return match ($phpType) {
            'string' => "isset({$value}) ? (string) {$text} : null",
            'int', 'float', 'bool' => "isset({$value}) ? ({$phpType}) {$value} : null",
            'array' => "isset({$value}) ? (is_array({$value}) ? {$value} : (array) json_decode({$value}, true)) : null",
            default => "{$value} ?? null",
        };
    }
}
