<?php

declare(strict_types=1);

namespace nameless\CodeGenerator\Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use nameless\CodeGenerator\Tests\AssertsRules;
use nameless\CodeGenerator\Tests\TestCase;
use nameless\CodeGenerator\ValueObjects\DeclaredRule;
use nameless\CodeGenerator\ValueObjects\FieldDefinition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class DeclaredRulesTest extends TestCase
{
    use AssertsRules;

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
            'a pattern followed by a bound' => [
                "code: { type: string, rules: 'regex:/^[A-Z]+$/|max:3' }",
                'required|string|regex:/^[A-Z]+$/|max:3',
                [['code' => 'ABC']],
                [[], ['code' => 'abc'], ['code' => 'ABCD']],
            ],
            'the keys of a json field' => [
                "address: { type: json, rules: 'required_array_keys:city' }",
                'required|array|required_array_keys:city',
                [['address' => ['city' => 'Douala']]],
                [[], ['address' => null], ['address' => ['zip' => '237']]],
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
            'required', 'nullable', 'sometimes', 'filled', 'present', 'present_if:kind,vip',
            'required_if:kind,vip', 'required_if_accepted:kind', 'required_unless:kind,vip', 'required_with:kind', 'required_without_all:kind',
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

        yield 'names as Laravel reads them' => [$field('string', ' Required | Max:20'), 'string|Required|Max:20'];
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
    public function the_rules_of_a_manifest_written_by_4_2_are_still_read(): void
    {
        $rules = fn (array $rules) => FieldDefinition::fromArray(['name' => 'code', 'type' => 'string', 'validationRules' => $rules])->getValidationRule();

        $this->assertSame('required|string|max:255', $rules(['']));
        $this->assertSame('required|string|min:3|max:10', $rules(['min:3|max:10']));
    }

    /**
     * @param  array<int, string>  $expected
     */
    #[Test]
    #[DataProvider('rulesInOnePiece')]
    public function a_pipe_cuts_the_rules_except_inside_a_pattern(string $rules, array $expected): void
    {
        $this->assertSame($expected, DeclaredRule::split($rules));
    }

    /**
     * @return array<string, array{string, array<int, string>}>
     */
    public static function rulesInOnePiece(): array
    {
        return [
            'spaces and an empty part' => ['min:3| max:10 |', ['min:3', 'max:10']],
            'a pattern between two rules' => ['min:1|regex:/^(a | b)$/i|max:3', ['min:1', 'regex:/^(a | b)$/i', 'max:3']],
            'an escaped delimiter' => ['not_regex:/^a\/|b$/ |max:3', ['not_regex:/^a\/|b$/', 'max:3']],
            'an escaped backslash' => ['regex:/^a\\\\/|max:3', ['regex:/^a\\\\/', 'max:3']],
            'brackets' => ['regex:{^(a|b)$}|max:3', ['regex:{^(a|b)$}', 'max:3']],
            'a space, then a pattern with a comma' => ['min:1| Regex:/^a{1,3}$/|max:3', ['min:1', 'Regex:/^a{1,3}$/', 'max:3']],
            'two patterns' => ['regex:/a|b/|not_regex:/c|d/', ['regex:/a|b/', 'not_regex:/c|d/']],
            'a pattern that never closes' => ['regex:/^a|max:3', ['regex:/^a|max:3']],
        ];
    }

    /**
     * @param  array<int, string>  $accepted
     * @param  array<int, string>  $refused
     */
    #[Test]
    #[DataProvider('rulesOfBothForms')]
    public function a_string_and_an_item_of_a_list_are_cut_alike(string $rules, string $expected, array $accepted, array $refused): void
    {
        $codes = fn (array $codes) => array_map(fn (string $code) => ['code' => $code], $codes);

        foreach (["'{$rules}'", "['{$rules}']"] as $value) {
            $field = "code: { type: string, rules: {$value} }";

            $this->assertSame("'code' => {$expected},", $this->line($field));
            $this->assertVerdicts($field, $codes($accepted), [[], ...$codes($refused)]);
        }
    }

    /**
     * @return array<string, array{string, string, array<int, string>, array<int, string>}>
     */
    public static function rulesOfBothForms(): array
    {
        return [
            'two rules' => ['min:3|max:10', "'required|string|min:3|max:10'", ['abc', 'abcdefghij'], ['ab', 'abcdefghijk']],
            'spaces and an empty part' => ['min:3| max:10 |', "'required|string|min:3|max:10'", ['abc'], ['ab', 'abcdefghijk']],
            'a pattern alone' => ['regex:/^(FR|CM)$/', "['required', 'string', 'max:255', 'regex:/^(FR|CM)$/']", ['FR', 'CM'], ['DE']],
            'a pattern between two rules' => ['min:1|regex:/^(a | b)$/i|max:3', "['required', 'string', 'min:1', 'regex:/^(a | b)$/i', 'max:3']", ['a ', ' B'], ['a', 'b']],
            'a pattern to avoid' => ['not_regex:/^a\/|b$/ |max:3', "['required', 'string', 'not_regex:/^a\/|b$/', 'max:3']", ['abc'], ['a/c', 'ab', 'abcd']],
            'brackets' => ['regex:{^(a|b)$}|max:3', "['required', 'string', 'regex:{^(a|b)$}', 'max:3']", ['a', 'b'], ['c', 'ab']],
        ];
    }

    #[Test]
    public function each_item_of_a_list_is_cut(): void
    {
        $this->assertSame(
            "'code' => ['required', 'string', 'Regex:/^(a|b)+$/', 'min:3', 'max:10', 'alpha'],",
            $this->line("code: { type: string, rules: ['Regex:/^(a|b)+$/', 'min:3|max:10', alpha] }")
        );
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
}
