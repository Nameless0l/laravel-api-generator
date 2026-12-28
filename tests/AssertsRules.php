<?php

declare(strict_types=1);

namespace nameless\CodeGenerator\Tests;

use Illuminate\Support\Facades\Validator;
use nameless\CodeGenerator\EntitiesGenerator\EnumGenerator;
use nameless\CodeGenerator\EntitiesGenerator\RequestGenerator;
use nameless\CodeGenerator\Support\SchemaParser;
use nameless\CodeGenerator\ValueObjects\EntityDefinition;

trait AssertsRules
{
    /**
     * @param  array<int, array<string, mixed>>  $accepted
     * @param  array<int, array<string, mixed>>  $refused
     */
    private function assertVerdicts(string $field, array $accepted, array $refused, bool $update = false): void
    {
        $rules = $this->rules($this->entity($field), $update);

        foreach ($accepted as $data) {
            $this->assertSame([], Validator::make($data, $rules)->errors()->all(), "{$field} refused ".json_encode($data));
        }
        foreach ($refused as $data) {
            $this->assertTrue(Validator::make($data, $rules)->fails(), "{$field} accepted ".json_encode($data));
        }
    }

    private function line(string $field, bool $update = false): string
    {
        return RequestGenerator::ruleLines($this->entity($field), $update, '1')[0];
    }

    /**
     * What rules() returns in the generated request.
     *
     * @return array<string, mixed>
     */
    private function rules(EntityDefinition $entity, bool $update): array
    {
        foreach ($entity->fields as $field) {
            $class = $field->getEnumClass($entity->name);
            if ($field->isEnum() && ! enum_exists("App\\Enums\\{$class}", false)) {
                eval(substr(EnumGenerator::source($class, $field->getEnumValues()), strlen('<?php')));
            }
        }

        $imports = array_map(fn (string $class) => "use {$class};", RequestGenerator::imports($entity->fields, $entity->name, true));

        /** @var array<string, mixed> $rules */
        $rules = eval(implode("\n", [...$imports, 'return [', ...RequestGenerator::ruleLines($entity, $update, '1'), '];']));

        return $rules;
    }

    private function entity(string $field): EntityDefinition
    {
        return (new SchemaParser)->parseString("entities:\n  Voucher:\n    fields:\n      {$field}")->firstOrFail();
    }
}
