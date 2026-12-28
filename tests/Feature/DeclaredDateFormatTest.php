<?php

declare(strict_types=1);

namespace nameless\CodeGenerator\Tests\Feature;

use nameless\CodeGenerator\EntitiesGenerator\DTOGenerator;
use nameless\CodeGenerator\EntitiesGenerator\McpToolGenerator;
use nameless\CodeGenerator\Services\GenerationPlanner;
use nameless\CodeGenerator\Support\SchemaParser;
use nameless\CodeGenerator\Tests\TestCase;
use nameless\CodeGenerator\ValueObjects\FieldDefinition;
use nameless\CodeGenerator\ValueObjects\GenerationRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class DeclaredDateFormatTest extends TestCase
{
    private static int $dtos = 0;

    private function planned(string $type, string $rules, string $pathEnd, string $entity = 'Lease'): string
    {
        $plan = app(GenerationPlanner::class)->plan(new GenerationRequest(
            (new SchemaParser)->parseArray(['entities' => [$entity => ['fields' => ['moment' => ['type' => $type, 'rules' => $rules]]]]]),
        ));

        foreach ($plan->changes() as $change) {
            if (str_ends_with($change->path, $pathEnd)) {
                return $change->content;
            }
        }

        $this->fail("Nothing planned for {$pathEnd}");
    }

    private function read(string $type, string $rules, mixed $sent): mixed
    {
        $entity = 'Lease'.self::$dtos++;
        eval(substr($this->planned($type, $rules, "{$entity}DTO.php", $entity), strlen('<?php')));

        return ("App\\DTO\\{$entity}DTO")::fromArray(['moment' => $sent])->toArray()['moment'];
    }

    /**
     * @return array<string, array{string, string, mixed, mixed}>
     */
    public static function values(): array
    {
        return [
            'day first' => ['date', 'date_format:d/m/Y', '05/04/2026', '2026-04-05'],
            'a day no month has' => ['date', 'date_format:d/m/Y', '31/12/2026', '2026-12-31'],
            'month first' => ['date', 'date_format:m/d/Y', '05/04/2026', '2026-05-04'],
            'digits alone' => ['date', 'date_format:Ymd', '20261231', '2026-12-31'],
            'first format that matches' => ['date', 'date_format:d/m/Y,d/m/y', '31/12/26', '2026-12-31'],
            'one of them is ISO' => ['date', 'date_format:Y-m-d,d/m/Y', '2026-12-31', '2026-12-31'],
            'datetime' => ['datetime', 'date_format:d/m/Y H:i', '05/04/2026 10:30', '2026-04-05 10:30:00'],
            'timestamp' => ['timestamp', 'date_format:d/m/Y', '05/04/2026', '2026-04-05 00:00:00'],
            'letters in the format' => ['date', 'date_format:\l\e d/m/Y', 'le 05/04/2026', '2026-04-05'],
            'twelve hours' => ['time', 'date_format:h:i A', '10:30 PM', '22:30:00'],
            'null' => ['date', 'nullable|date_format:d/m/Y', null, null],
        ];
    }

    #[Test]
    #[DataProvider('values')]
    public function the_dto_reads_the_declared_format(string $type, string $rules, mixed $sent, mixed $stored): void
    {
        $this->assertSame($stored, $this->read($type, $rules, $sent));
    }

    #[Test]
    public function what_is_read_right_already_goes_through_as_it_is(): void
    {
        foreach ([['date', 'date_format:Y-m-d'], ['datetime', 'date_format:Y-m-d\TH:i:sP'], ['datetime', 'date_format:U'], ['time', 'date_format:H:i'], ['date', 'after:today'], ['string', 'date_format:d/m/Y']] as [$type, $rules]) {
            $this->assertStringNotContainsString('isoDate', $this->planned($type, $rules, 'LeaseDTO.php'), $rules);
        }
    }

    #[Test]
    public function the_generated_test_sends_the_format_and_looks_for_the_stored_date(): void
    {
        $test = $this->planned('date', 'date_format:d/m/Y', 'LeaseControllerTest.php');

        $this->assertStringContainsString("'moment' => '01/01/2025',", $test);
        $this->assertStringContainsString("'moment' => '2025-01-01 00:00:00',", $test);
    }

    #[Test]
    public function the_mcp_tools_announce_the_format(): void
    {
        $line = fn (string $rule) => McpToolGenerator::schemaLine(new FieldDefinition('moment', 'date', validationRules: [$rule]), 'Lease', false);

        $this->assertStringContainsString("string()->description('Format: d/m/Y')", $line('date_format:d/m/Y'));
        $this->assertStringContainsString("string()->format('date')", $line('date_format:Y-m-d'));
    }

    #[Test]
    public function the_reader_is_added_once(): void
    {
        $fields = collect([new FieldDefinition('moment', 'date', validationRules: ['date_format:d/m/Y'])]);
        $dto = $this->planned('date', 'date_format:d/m/Y', 'LeaseDTO.php');

        $this->assertSame(1, substr_count($dto, 'function isoDate('));
        $this->assertSame($dto, DTOGenerator::withDateReader($dto, $fields));
        $this->assertStringContainsString("use DateTimeImmutable;\n", str_replace("\r\n", "\n", $dto));
    }
}
