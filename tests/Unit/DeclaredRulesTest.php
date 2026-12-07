<?php

declare(strict_types=1);

namespace nameless\CodeGenerator\Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use nameless\CodeGenerator\EntitiesGenerator\EnumGenerator;
use nameless\CodeGenerator\EntitiesGenerator\RequestGenerator;
use nameless\CodeGenerator\Support\SchemaParser;
use nameless\CodeGenerator\Tests\TestCase;
use nameless\CodeGenerator\ValueObjects\EntityDefinition;
use nameless\CodeGenerator\ValueObjects\FieldDefinition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class DeclaredRulesTest extends TestCase
{
    /**
     * @param  array<int, array<string, mixed>>  $accepted
     * @param  array<int, array<string, mixed>>  $refused
     */
    #[Test]
    #[DataProvider('fieldsWithRules')]
    public function declared_rules_follow_the_rules_of_the_type(string $field, string $expected, array $accepted, array $refused): void
    {
        $this->assertSame("'".strtok($field, ':')."' => '{$expected}',", $this->line($field));
        $this->assertVerdicts($field, $accepted, $refused);
    }

    /**
     * @return array<string, array{string, string, array<int, array<string, mixed>>, array<int, array<string, mixed>>}>
     */
    public static function fieldsWithRules(): array
    {
        return [
            'a bound on an integer' => [
                "views: { type: integer, default: 0, rules: 'min:0' }",
                'required|integer|min:0',
                [['views' => 0], ['views' => '12']],
                [[], ['views' => -1], ['views' => 'many']],
            ],
            'a format on a string' => [
                'email: { type: string, rules: email }',
                'required|string|max:255|email',
                [['email' => 'jane@example.com']],
                [[], ['email' => 'jane'], ['email' => str_repeat('a', 60).'@'.str_repeat('b.', 100).'com']],
            ],
            'the rules of the type written again' => [
                "title: { type: string, rules: 'required|string|max:120' }",
                'required|string|max:120',
                [['title' => str_repeat('a', 120)]],
                [[], ['title' => str_repeat('a', 121)], ['title' => 12]],
            ],
            'a string that holds a number' => [
                "phone: { type: string, rules: 'numeric|digits:9' }",
                'required|numeric|digits:9',
                [['phone' => '691234567'], ['phone' => 691234567]],
                [[], ['phone' => '12'], ['phone' => 'abcdefghi']],
            ],
            'a bound on a text' => [
                "note: { type: text, nullable: true, rules: 'max:2000' }",
                'nullable|string|max:2000',
                [[], ['note' => null], ['note' => str_repeat('a', 2000)]],
                [['note' => str_repeat('a', 2001)], ['note' => 12]],
            ],
            'a date in another format' => [
                "starts_on: { type: date, rules: 'date_format:d/m/Y' }",
                'required|date_format:d/m/Y',
                [['starts_on' => '31/12/2026']],
                [[], ['starts_on' => '2026-12-31']],
            ],
            'a nullable field required in one case' => [
                "nickname: { type: string, nullable: true, rules: 'required_if:kind,vip' }",
                'nullable|string|max:255|required_if:kind,vip',
                [['kind' => 'guest'], ['kind' => 'guest', 'nickname' => null], ['kind' => 'vip', 'nickname' => 'Jo']],
                [['kind' => 'vip'], ['kind' => 'guest', 'nickname' => 12]],
            ],
        ];
    }

    #[Test]
    #[DataProvider('replacements')]
    public function a_derived_rule_leaves_when_a_declared_one_takes_its_place(FieldDefinition $field, string $expected): void
    {
        $this->assertSame($expected, $field->getValidationRule());
    }

    /**
     * @return iterable<string, array{FieldDefinition, string}>
     */
    public static function replacements(): iterable
    {
        $field = fn (string $type, string $rules, bool $nullable = false) => new FieldDefinition('value', $type, $nullable, validationRules: explode('|', $rules));

        $presence = [
            'required', 'nullable', 'sometimes', 'filled', 'present', 'required_if:kind,vip', 'required_with:kind', 'present_if:kind,vip',
            'missing', 'missing_with:kind', 'prohibited', 'prohibited_unless:kind,vip', 'exclude', 'exclude_if:kind,vip',
        ];
        foreach ($presence as $rule) {
            yield "required, {$rule}" => [$field('boolean', $rule), "boolean|{$rule}"];
        }
        yield 'required, prohibits' => [$field('boolean', 'prohibits:kind'), 'required|boolean|prohibits:kind'];

        yield 'nullable, nullable' => [$field('boolean', 'nullable', nullable: true), 'boolean|nullable'];
        yield 'nullable, required' => [$field('boolean', 'required', nullable: true), 'boolean|required'];
        yield 'nullable, sometimes' => [$field('boolean', 'sometimes', nullable: true), 'nullable|boolean|sometimes'];

        foreach (['integer', 'numeric', 'decimal:0,2', 'boolean', 'array', 'list', 'file', 'image'] as $rule) {
            yield "string, {$rule}" => [$field('string', $rule), "required|{$rule}"];
            yield "text, {$rule}" => [$field('text', $rule), "required|{$rule}"];
        }
        yield 'string, string' => [$field('string', 'string'), 'required|max:255|string'];

        foreach (['max:60', 'between:2,60', 'size:5'] as $rule) {
            yield "length, {$rule}" => [$field('string', $rule), "required|string|{$rule}"];
        }
        yield 'length, min' => [$field('string', 'min:3'), 'required|string|max:255|min:3'];

        yield 'integer' => [$field('integer', 'integer|min:1'), 'required|integer|min:1'];
        yield 'integer, its short name' => [$field('bigint', 'int'), 'required|int'];
        yield 'integer, numeric' => [$field('integer', 'numeric'), 'required|integer|numeric'];
        yield 'boolean' => [$field('boolean', 'boolean|accepted'), 'required|boolean|accepted'];
        yield 'uuid' => [$field('uuid', 'uuid:4'), 'required|uuid:4'];
        yield 'numeric' => [$field('float', 'numeric|min:0'), 'required|numeric|min:0'];

        foreach (['array', 'json', 'string'] as $rule) {
            yield "json, {$rule}" => [$field('json', $rule), "required|{$rule}"];
        }
        yield 'json, list' => [$field('json', 'list'), 'required|array|list'];

        foreach (['date', 'datetime', 'timestamp'] as $type) {
            yield "{$type}, date" => [$field($type, 'date|after:today'), 'required|date|after:today'];
            yield "{$type}, date_format" => [$field($type, 'date_format:Y-m-d'), 'required|date_format:Y-m-d'];
            yield "{$type}, after" => [$field($type, 'after:today'), 'required|date|after:today'];
        }
        yield 'time, date_format' => [$field('time', 'date_format:H:i'), 'required|date_format:H:i'];
        yield 'time, after' => [$field('time', 'after:08:00'), 'required|date_format:H:i,H:i:s|after:08:00'];

        yield 'names as Laravel reads them' => [$field('string', ' Required | Max:20'), 'string| Required | Max:20'];
    }

    #[Test]
    #[DataProvider('emptyRules')]
    public function empty_rules_count_as_no_rule(string $rules, string $expected): void
    {
        $this->assertSame("'views' => '{$expected}',", $this->line("views: { type: integer, rules: {$rules} }"));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function emptyRules(): array
    {
        return [
            'an empty string' => ["''", 'required|integer'],
            'an empty list' => ['[]', 'required|integer'],
            'null' => ['~', 'required|integer'],
            'an empty part' => ["'min:0|'", 'required|integer|min:0'],
            'an empty item' => ["['', 'min:0']", 'required|integer|min:0'],
        ];
    }

    #[Test]
    public function a_manifest_written_with_an_empty_rule_is_still_read(): void
    {
        $field = FieldDefinition::fromArray(['name' => 'views', 'type' => 'integer', 'validationRules' => ['']]);

        $this->assertSame('required|integer', $field->getValidationRule());
    }

    /**
     * @param  array<int, array<string, mixed>>  $accepted
     * @param  array<int, array<string, mixed>>  $refused
     */
    #[Test]
    #[DataProvider('rulesStringsCannotHold')]
    public function rules_with_a_pipe_or_a_quote_are_written_as_an_array(string $field, string $expected, array $accepted, array $refused): void
    {
        $this->assertSame("'".strtok($field, ':')."' => {$expected},", $this->line($field));
        $this->assertVerdicts($field, $accepted, $refused);
    }

    /**
     * @return array<string, array{string, string, array<int, array<string, mixed>>, array<int, array<string, mixed>>}>
     */
    public static function rulesStringsCannotHold(): array
    {
        return [
            'a pipe' => [
                "country: { type: string, rules: ['regex:/^(FR|CM)$/'] }",
                "['required', 'string', 'max:255', 'regex:/^(FR|CM)$/']",
                [['country' => 'FR'], ['country' => 'CM']],
                [[], ['country' => 'DE']],
            ],
            'a quote' => [
                "place: { type: string, rules: ['regex:/^[a-z'']+$/', 'min:3'] }",
                "['required', 'string', 'max:255', 'regex:/^[a-z\\']+$/', 'min:3']",
                [['place' => "l'eau"]],
                [['place' => 'EAU'], ['place' => "l'"]],
            ],
            'a pipe and backslashes' => [
                "path: { type: string, rules: ['regex:/^(\\\\[a-z]+|\\d+)$/'] }",
                "['required', 'string', 'max:255', 'regex:/^(\\\\\\[a-z]+|\\d+)$/']",
                [['path' => '\\share'], ['path' => '42']],
                [['path' => 'share'], ['path' => '[a-z]']],
            ],
        ];
    }

    #[Test]
    public function backslashes_survive_in_a_rule_written_as_a_string(): void
    {
        $this->assertVerdicts(
            "path: { type: string, rules: 'regex:/^\\\\[a-z]+\\d$/' }",
            [['path' => '\\share1']],
            [['path' => 'share1'], ['path' => '\\share']]
        );
    }

    #[Test]
    public function a_unique_field_keeps_each_declared_rule_whole(): void
    {
        Schema::create('vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
        });
        DB::table('vouchers')->insert(['code' => 'FR-1']);
        $field = "code: { type: string, unique: true, rules: ['regex:/^(FR|CM)-\\d+$/'] }";

        $this->assertSame("'code' => ['required', 'string', 'max:255', 'regex:/^(FR|CM)-\\d+$/', Rule::unique('vouchers')],", $this->line($field));
        $this->assertVerdicts($field, [['code' => 'CM-2']], [['code' => 'FR-1'], ['code' => 'DE-2']]);
        $this->assertVerdicts($field, [[], ['code' => 'FR-1']], [['code' => 'DE-2']], update: true);
    }

    #[Test]
    public function an_enum_keeps_its_declared_rules(): void
    {
        $state = "state: { enum: [draft, paid, void], rules: 'not_in:void' }";
        $this->assertSame("'state' => ['required', Rule::enum(VoucherState::class), 'not_in:void'],", $this->line($state));
        $this->assertSame("'state' => ['sometimes', 'required', Rule::enum(VoucherState::class), 'not_in:void'],", $this->line($state, update: true));
        $this->assertVerdicts($state, [['state' => 'paid']], [[], ['state' => 'void'], ['state' => 'lost']]);
        $this->assertVerdicts($state, [[], ['state' => 'paid']], [['state' => 'void'], ['state' => null]], update: true);

        $channel = "channel: { enum: [web, shop], nullable: true, rules: 'required_if:kind,vip' }";
        $this->assertSame("'channel' => ['nullable', Rule::enum(VoucherChannel::class), 'required_if:kind,vip'],", $this->line($channel));
        $this->assertVerdicts($channel, [[], ['channel' => null], ['kind' => 'vip', 'channel' => 'web']], [['kind' => 'vip'], ['channel' => 'radio']]);

        $this->assertSame(
            "'channel' => [Rule::enum(VoucherChannel::class), 'required'],",
            $this->line('channel: { enum: [web, shop], nullable: true, rules: required }')
        );
    }

    #[Test]
    public function an_update_writes_sometimes_once(): void
    {
        $views = "views: { type: integer, rules: 'sometimes|min:0' }";

        $this->assertSame("'views' => 'integer|sometimes|min:0',", $this->line($views));
        $this->assertSame("'views' => 'sometimes|integer|min:0',", $this->line($views, update: true));
        $this->assertVerdicts($views, [[], ['views' => 0]], [['views' => -1]], update: true);

        $this->assertSame(
            "'code' => ['sometimes', 'string', 'max:255', Rule::unique('vouchers')->ignore(1)],",
            $this->line('code: { type: string, unique: true, rules: sometimes }', update: true)
        );
        $this->assertSame(
            "'state' => ['sometimes', Rule::enum(VoucherState::class)],",
            $this->line('state: { enum: [draft, paid, void], rules: [Sometimes] }', update: true)
        );
    }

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
