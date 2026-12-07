<?php

declare(strict_types=1);

namespace nameless\CodeGenerator\Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use nameless\CodeGenerator\EntitiesGenerator\RequestGenerator;
use nameless\CodeGenerator\Tests\AssertsRules;
use nameless\CodeGenerator\Tests\TestCase;
use nameless\CodeGenerator\ValueObjects\DeclaredRule;
use nameless\CodeGenerator\ValueObjects\FieldDefinition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class DeclaredRulesTest extends TestCase
{
    use AssertsRules;

    private const TIME = 'regex:/^(?!2[4-9])[0-2]\d:[0-5]\d(:[0-5]\d)?$/';

    /**
     * @param  array<int, array<string, mixed>>  $accepted
     * @param  array<int, array<string, mixed>>  $refused
     */
    #[Test]
    #[DataProvider('fieldsWithRules')]
    #[DataProvider('replacements')]
    public function declared_rules_complete_or_replace_the_rules_of_the_type(string $field, string $expected, array $accepted, array $refused): void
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
            'no declared rule' => [
                'title: string',
                'required|string|max:255',
                [['title' => str_repeat('a', 255)]],
                [[], ['title' => null], ['title' => 12], ['title' => str_repeat('a', 256)]],
            ],
            'no declared rule on a nullable field' => [
                'title: string nullable',
                'nullable|string|max:255',
                [[], ['title' => null], ['title' => 'a']],
                [['title' => 12], ['title' => str_repeat('a', 256)]],
            ],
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
            'a field left out in one case' => [
                "vat_number: { type: string, nullable: true, rules: 'max:20|exclude_unless:kind,company|required' }",
                'exclude_unless:kind,company|required|string|max:20',
                [['kind' => 'person'], ['kind' => 'person', 'vat_number' => null], ['kind' => 'company', 'vat_number' => 'FR123']],
                [['kind' => 'company'], ['kind' => 'company', 'vat_number' => null], ['kind' => 'company', 'vat_number' => str_repeat('1', 21)]],
            ],
            'a time between two others' => [
                "opens_at: { type: time, rules: 'required|after_or_equal:08:00|before:18:00' }",
                'required|'.self::TIME.'|after_or_equal:08:00|before:18:00',
                [['opens_at' => '08:00'], ['opens_at' => '17:00'], ['opens_at' => '17:00:00']],
                [[], ['opens_at' => '07:59:59'], ['opens_at' => '18:00'], ['opens_at' => '19:00:00']],
            ],
            'a time after the one of another field' => [
                "closes_at: { type: time, rules: 'after:opens_at' }",
                'required|'.self::TIME.'|after:opens_at',
                [['opens_at' => '09:00', 'closes_at' => '18:00:00'], ['opens_at' => '09:00:00', 'closes_at' => '18:00']],
                [['opens_at' => '09:00', 'closes_at' => '08:00:00'], ['opens_at' => '09:00:00', 'closes_at' => '09:00']],
            ],
        ];
    }

    /**
     * @return iterable<string, array{string, string, array<int, array<string, mixed>>, array<int, array<string, mixed>>}>
     */
    public static function replacements(): iterable
    {
        $field = fn (string $type, string $rules, string $options = '') => "value: { type: {$type}, rules: '{$rules}'{$options} }";
        $values = fn (mixed ...$values) => array_map(fn (mixed $value) => ['value' => $value], array_values($values));

        $text = ['value' => 'a'];
        $empty = ['value' => ''];
        $null = ['value' => null];
        $number = ['value' => 123];
        $vip = ['kind' => 'vip'];
        $presence = [
            'required' => ['required|string', [$text], [[], $null, $empty, $number]],
            'nullable' => ['string|nullable', [[], $null, $text], [$number]],
            'sometimes' => ['string|sometimes', [[], $empty], [$null, $number]],
            'filled' => ['string|filled', [[], $text], [$empty, $number]],
            'present' => ['string|present', [$empty], [[], $number]],
            'present_if:kind,vip' => ['string|present_if:kind,vip', [[], $vip + $empty], [$vip, $number]],
            'required_if:kind,vip' => ['string|required_if:kind,vip', [[], $vip + $text], [$vip, $number]],
            'required_if_accepted:kind' => ['string|required_if_accepted:kind', [[], $vip], [['kind' => 'yes'], $number]],
            'required_unless:kind,vip' => ['string|required_unless:kind,vip', [$vip, $text], [[], $number]],
            'required_with:kind' => ['string|required_with:kind', [[], $vip + $text], [$vip, $number]],
            'required_without_all:kind' => ['string|required_without_all:kind', [$vip, $text], [[], $number]],
            'missing' => ['string|missing', [[]], [$text]],
            'missing_with:kind' => ['string|missing_with:kind', [[], $text], [$vip + $text, $number]],
            'prohibited' => ['string|prohibited', [[], $empty], [$text, $null]],
            'prohibited_unless:kind,vip' => ['string|prohibited_unless:kind,vip', [[], $vip + $text], [$text, $vip + $number]],
            'exclude' => ['exclude|string', [[], $number], []],
            'exclude_if:kind,vip' => ['exclude_if:kind,vip|string', [[], $vip + $number], [$number]],
            'prohibits:kind' => ['required|string|prohibits:kind', [$text], [[], $vip + $text, $number]],
        ];
        foreach ($presence as $rule => [$expected, $accepted, $refused]) {
            yield "required, {$rule}" => [$field('text', $rule), $expected, $accepted, $refused];
        }

        yield 'nullable, nullable' => [$field('text', 'nullable', ', nullable: true'), 'string|nullable', [[], $null, $text], [$number]];
        yield 'nullable, required' => [$field('text', 'required', ', nullable: true'), 'required|string', [$text], [[], $null, $number]];
        yield 'nullable, sometimes' => [$field('text', 'sometimes', ', nullable: true'), 'nullable|string|sometimes', [[], $null], [$number]];

        $pdf = UploadedFile::fake()->create('cv.pdf', 300, 'application/pdf');
        $gif = UploadedFile::fake()->createWithContent('dot.gif', (string) base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'));
        $otherTypes = [
            'integer' => [300, 'a'],
            'numeric' => [300.5, 'a'],
            'decimal:0,2' => [300.25, 300.255],
            'boolean' => [true, 'a'],
            'array' => [['a'], 'a'],
            'list' => [['a'], ['key' => 'a']],
            'contains:a' => [['a', 'b'], ['b']],
            'doesnt_contain:a' => [['b'], ['a', 'b']],
            'in_array_keys:city,zip' => [['zip' => '237'], ['name' => 'Jo']],
            'required_array_keys:city' => [['city' => 'Douala'], ['zip' => '237']],
            'file' => [$pdf, 'a'],
            'image' => [$gif, $pdf],
            'mimes:pdf' => [$pdf, $gif],
            'mimetypes:application/pdf' => [$pdf, $gif],
            'extensions:pdf' => [$pdf, $gif],
            'dimensions:max_width=1' => [$gif, $pdf],
        ];
        foreach ($otherTypes as $rule => [$accepted, $refused]) {
            yield "string, {$rule}" => [$field('string', $rule), "required|{$rule}", $values($accepted), [[], ...$values($refused)]];
            yield "text, {$rule}" => [$field('text', $rule), "required|{$rule}", $values($accepted), [[], ...$values($refused)]];
        }
        yield 'string, string' => [$field('string', 'string'), 'required|max:255|string', [$text], [[], $number, ...$values(str_repeat('a', 256))]];

        $letters = fn (int ...$counts) => $values(...array_map(fn (int $count) => str_repeat('a', $count), $counts));
        yield 'length, max' => [$field('string', 'max:60'), 'required|string|max:60', $letters(1, 60), [$number, ...$letters(61)]];
        yield 'length, between' => [$field('string', 'between:2,300'), 'required|string|between:2,300', $letters(2, 300), [$number, ...$letters(1, 301)]];
        yield 'length, size' => [$field('string', 'size:300'), 'required|string|size:300', $letters(300), $letters(299, 301)];
        yield 'length, min' => [$field('string', 'min:3'), 'required|string|max:255|min:3', $letters(3, 255), [$number, ...$letters(2, 256)]];

        yield 'integer' => [$field('integer', 'integer|min:1'), 'required|integer|min:1', $values(1, '2'), $values(0, 1.5, 'a')];
        yield 'integer, its short name' => [$field('bigint', 'int'), 'required|int', $values(1), $values(1.5, 'a')];
        yield 'integer, numeric' => [$field('integer', 'numeric'), 'required|integer|numeric', $values(1), $values(1.5, 'a')];
        yield 'boolean' => [$field('boolean', 'boolean|accepted'), 'required|boolean|accepted', $values(true), $values(false, 'yes')];
        yield 'uuid' => [$field('uuid', 'uuid:4'), 'required|uuid:4', $values('550e8400-e29b-41d4-a716-446655440000'), $values('6ba7b810-9dad-11d1-80b4-00c04fd430c8', 'a')];
        yield 'numeric' => [$field('float', 'numeric|min:0'), 'required|numeric|min:0', $values(0, 1.5), $values(-1, 'a')];

        yield 'json, array' => [$field('json', 'array'), 'required|array', $values(['a' => 1]), $values('{"a":1}')];
        yield 'json, json' => [$field('json', 'json'), 'required|json', $values('{"a":1}'), $values(['a' => 1], 'a')];
        yield 'json, string' => [$field('json', 'string'), 'required|string', $values('{"a":1}'), $values(['a' => 1])];
        yield 'json, list' => [$field('json', 'list'), 'required|array|list', $values(['a']), $values(['a' => 1], 'a')];

        foreach (['date', 'datetime', 'timestamp'] as $type) {
            yield "{$type}, date" => [$field($type, 'date|after:2026-01-01'), 'required|date|after:2026-01-01', $values('2026-12-31'), $values('2025-12-31', 'a')];
            yield "{$type}, date_format" => [$field($type, 'date_format:d/m/Y'), 'required|date_format:d/m/Y', $values('31/12/2026'), $values('2026-12-31')];
            yield "{$type}, after" => [$field($type, 'after:2026-01-01'), 'required|date|after:2026-01-01', $values('2026-12-31'), $values('2025-12-31', 'a')];
        }

        yield 'time' => [$field('time', ''), 'required|date_format:H:i,H:i:s', $values('00:00', '10:30', '23:59:59'), $values('9:30', '24:00', '10:60', 'noon')];
        yield 'time, date_format' => [$field('time', 'date_format:H:i'), 'required|date_format:H:i', $values('10:30'), $values('10:30:00', '24:00')];
        yield 'time, date_format and after' => [$field('time', 'date_format:H:i|after:08:00'), 'required|date_format:H:i|after:08:00', $values('10:30'), $values('08:00', '10:30:00')];
        yield 'time, after' => [$field('time', 'after:08:00'), 'required|'.self::TIME.'|after:08:00', $values('08:01', '23:59:59'), $values('08:00:00', '9:30', '24:00', '10:60', 'noon')];
        yield 'time, before_or_equal' => [$field('time', 'before_or_equal:18:00'), 'required|'.self::TIME.'|before_or_equal:18:00', $values('00:00', '18:00:00'), $values('18:00:01', '9:30')];
        yield 'time, date_equals' => [$field('time', 'date_equals:10:30'), 'required|'.self::TIME.'|date_equals:10:30', $values('10:30', '10:30:00'), $values('10:30:01', '10:30 am')];

        yield 'names as Laravel reads them' => [$field('string', ' Required | Max:20'), 'Required|string|Max:20', $letters(20), [[], $number, ...$letters(21)]];
    }

    #[Test]
    public function an_empty_value_is_only_told_that_it_is_required(): void
    {
        $rules = $this->rules($this->entity("email: { type: string, rules: 'email|required' }"), false);

        $this->assertSame(['The email field is required.'], Validator::make(['email' => null], $rules)->errors()->all());
    }

    #[Test]
    #[DataProvider('presences')]
    public function a_field_is_required_when_no_request_may_leave_it_out(string $options, bool $required): void
    {
        $entity = $this->entity("value: { type: string, {$options} }");
        $refuses = fn (array $data) => Validator::make($data, $this->rules($entity, false))->fails();

        $this->assertSame($required, $refuses([]) && $refuses(['kind' => 'vip']));
        $this->assertSame($required, $entity->fields->firstOrFail()->isRequired());
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function presences(): array
    {
        return [
            'no rule' => ["rules: ''", true],
            'nullable' => ['nullable: true', false],
            'a default' => ['default: none', true],
            'a nullable field with required' => ["nullable: true, rules: 'Required'", true],
            'a nullable field with present' => ["nullable: true, rules: 'present'", true],
            'sometimes' => ["rules: 'sometimes|min:3'", false],
            'sometimes and required' => ["rules: 'sometimes|required'", false],
            'an exclusion and required' => ["rules: 'exclude_if:kind,vip|required'", false],
            'required in one case' => ["rules: 'required_unless:kind,vip'", false],
        ];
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
        $rule = fn (array $rules) => RequestGenerator::fieldRule(FieldDefinition::fromArray(['name' => 'code', 'type' => 'string', 'validationRules' => $rules]), false, 'Voucher');

        $this->assertSame("'required|string|max:255'", $rule(['']));
        $this->assertSame("'required|string|min:3|max:10'", $rule(['min:3|max:10']));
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
            'nested brackets' => ['regex:{^(a{2}|b)$}|max:3', ['regex:{^(a{2}|b)$}', 'max:3']],
            'nested brackets and a modifier' => ['regex:(^(a)|(b)$)i|max:3', ['regex:(^(a)|(b)$)i', 'max:3']],
            'an escaped bracket' => ['regex:{^\{(a|b)$}|max:3', ['regex:{^\{(a|b)$}', 'max:3']],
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
            'nested brackets' => ['regex:{^(a{2}|b)$}|max:3', "['required', 'string', 'regex:{^(a{2}|b)$}', 'max:3']", ['aa', 'b'], ['a', 'aab']],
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
        $this->assertVerdicts("path: { type: string, rules: 'ends_with:\\' }", [['path' => 'C:\\data\\']], [['path' => 'C:\\data']]);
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
            "'channel' => ['required', Rule::enum(VoucherChannel::class)],",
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
