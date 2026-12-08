<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Switchyard\Kit\Mcp\AgentTool;
use Switchyard\Kit\Mcp\AgentToolArguments;
use Switchyard\Kit\Mcp\AgentToolFailure;
use Switchyard\Kit\Mcp\CallLimiter;
use Switchyard\Kit\Mcp\InputSchema;
use Switchyard\Kit\Mcp\Markdown;
use Switchyard\Kit\Mcp\Period;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class McpTest extends TestCase
{
    private const string NOW = '2026-12-06 12:00:00';

    public function testAPeriodIsADurationBackFromNow(): void
    {
        $period = Period::parse('24h', self::now());
        self::assertSame('2026-12-05 12:00', $period->from->format('Y-m-d H:i'));
        self::assertSame('2026-12-06 12:00', $period->to->format('Y-m-d H:i'));
        self::assertSame('the last 24h', $period->describe());

        self::assertSame('2026-12-06 11:45', Period::parse('15m', self::now())->from->format('Y-m-d H:i'));
        self::assertSame('2026-11-29 12:00', Period::parse('7d', self::now())->from->format('Y-m-d H:i'));
    }

    public function testAPeriodIsAnIntervalAndGoesNoFurtherBackThanNinetyDays(): void
    {
        $period = Period::parse('2026-12-01T00:00:00Z/2026-12-02T00:00:00Z', self::now());
        self::assertSame('2026-12-01 00:00 to 2026-12-02 00:00 UTC', $period->describe());

        self::assertSame('2026-09-07', Period::parse('400d', self::now())->from->format('Y-m-d'));
        self::assertSame(self::NOW, Period::parse('2026-12-01T00:00:00Z/2027-01-01T00:00:00Z', self::now())->to->format('Y-m-d H:i:s'), 'Not into the future.');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badPeriods(): iterable
    {
        yield 'words' => ['last week'];
        yield 'not a date' => ['yesterday/2026-12-02'];
        yield 'backwards' => ['2026-12-02T00:00:00Z/2026-12-01T00:00:00Z'];
    }

    #[DataProvider('badPeriods')]
    public function testABadPeriodSaysWhatToGive(string $period): void
    {
        $this->expectException(AgentToolFailure::class);
        Period::parse($period, self::now());
    }

    public function testArgumentsTakeTheSchemasDefaultsAndStayInTheirBounds(): void
    {
        $schema = (new InputSchema())->string('workflow', 'A workflow.')->period('7d')->limit(10)->cursor();
        $arguments = AgentToolArguments::of([], $schema, self::now());
        self::assertSame(10, $arguments->limit());
        self::assertSame('7d', $arguments->period()->label);
        self::assertNull($arguments->string('workflow'));
        self::assertNull($arguments->cursor());

        self::assertSame(InputSchema::MAX_LIMIT, AgentToolArguments::of(['limit' => 5000], $schema)->limit());
        self::assertSame('fluxx:run:01JD', (string) AgentToolArguments::of(['reference' => 'fluxx:run:01JD'])->reference());

        $this->expectException(AgentToolFailure::class);
        AgentToolArguments::of(['reference' => 'not-a-reference'])->reference();
    }

    public function testTheSchemaIsAClosedJsonSchemaObject(): void
    {
        $schema = (new InputSchema())->reference()->enum('status', ['failed', 'running'], 'A status.');
        $array = $schema->toArray();
        self::assertSame('object', $array['type']);
        self::assertSame(['reference'], $array['required'] ?? null);
        self::assertSame(['type' => 'string', 'enum' => ['failed', 'running'], 'description' => 'A status.'], $schema->property('status'));
        self::assertArrayHasKey('additionalProperties', $array);

        self::assertInstanceOf(\stdClass::class, (new InputSchema())->toArray()['properties'], 'An empty object, not a list.');

        $this->expectException(\InvalidArgumentException::class);
        (new InputSchema())->limit()->limit();
    }

    public function testAToolIsNamedAfterItsProduct(): void
    {
        self::assertSame('fluxx_list_runs', (new AgentTool('fluxx_list_runs', 'Runs', 'Lists runs.', product: 'fluxx'))->name);

        $this->expectException(\InvalidArgumentException::class);
        new AgentTool('list_runs', 'Runs', 'Lists runs.', product: 'fluxx');
    }

    public function testMarkdownKeepsAPartnersTextInsideItsCell(): void
    {
        self::assertSame('a \| b \[link\](x) &lt;script&gt;', Markdown::cell("a | b\n[link](x) <script>"));
        self::assertSame(10, mb_strlen(Markdown::cell(str_repeat('x', 50), 10)));
        self::assertSame('[Run 12](https://x.example/runs/12%20%28a%29)', Markdown::link('Run 12', 'https://x.example/runs/12 (a)'));
        self::assertSame("| A | B |\n| --- | --- |\n| 1 | 2 |", Markdown::table(['A', 'B'], [['1', '2']]));
        self::assertSame('', Markdown::table(['A'], []));
    }

    public function testTheLimiterCountsEachUsersCallsByMinute(): void
    {
        $limiter = new CallLimiter(new ArrayAdapter(), 2);
        $now = (int) (new \DateTimeImmutable(self::NOW))->format('U') + 10;
        self::assertNull($limiter->hit('a@example.com', $now));
        self::assertNull($limiter->hit('a@example.com', $now));
        self::assertSame(50, $limiter->hit('a@example.com', $now));
        self::assertNull($limiter->hit('b@example.com', $now), 'Each user has their own count.');
        self::assertNull($limiter->hit('a@example.com', $now + 60), 'A new minute, a new count.');
    }

    private static function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable(self::NOW, new \DateTimeZone('UTC'));
    }
}
