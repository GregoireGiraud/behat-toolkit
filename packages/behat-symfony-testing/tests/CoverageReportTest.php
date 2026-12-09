<?php

declare(strict_types=1);

use Ggiraud\BehatSymfony\Coverage\Report\AccessKind;
use Ggiraud\BehatSymfony\Coverage\Report\CallSite;
use Ggiraud\BehatSymfony\Coverage\Report\CoverageDocument;
use Ggiraud\BehatSymfony\Coverage\Report\CoverageItem;
use Ggiraud\BehatSymfony\Coverage\Report\JsonReporter;
use Ggiraud\BehatSymfony\Coverage\Report\JunitReporter;
use Ggiraud\BehatSymfony\Coverage\Report\UnmatchedCall;
use PHPUnit\Framework\TestCase;

final class CoverageReportTest extends TestCase
{
    public function testDocumentSortsItemsAndCallsAndSummarisesCoverage(): void
    {
        $document = $this->document();

        $this->assertSame(['alpha', 'beta', 'gamma'], array_map(static fn (CoverageItem $item): string => $item->id, $document->items));
        $this->assertSame([3, 9], array_map(static fn (CallSite $call): int => $call->line, $document->items[0]->calls));
        $this->assertSame(['beta', 'gamma'], array_map(static fn (CoverageItem $item): string => $item->id, $document->uncovered()));
        $this->assertSame(['items' => 3, 'covered' => 1, 'uncovered' => 2, 'coveragePercent' => 33.33, 'calls' => 2, 'unmatched' => 1], $document->summary());
    }

    public function testFilteringNarrowsTheSummary(): void
    {
        $writes = $this->document()->filter(static fn (CoverageItem $item): bool => AccessKind::Write === $item->access);

        $this->assertSame(['beta'], array_map(static fn (CoverageItem $item): string => $item->id, $writes->items));
        $this->assertSame(0.0, $writes->summary()['coveragePercent']);
    }

    public function testAnEmptyDocumentIsFullyCovered(): void
    {
        $this->assertSame(100.0, new CoverageDocument('rest', 'hash', [], [], [])->summary()['coveragePercent']);
    }

    public function testJsonReportIsReproducibleWithoutTimestamp(): void
    {
        $first = new JsonReporter()->render($this->document());
        $second = new JsonReporter()->render($this->document());
        $data = json_decode($first, true, flags: \JSON_THROW_ON_ERROR);

        $this->assertSame($first, $second);
        $this->assertStringEndsWith("}\n", $first);
        $this->assertSame(['kind' => 'rest', 'inventoryHash' => 'abc'], $data['meta']);
        $this->assertSame(['meta', 'summary', 'items', 'unmatched', 'other'], array_keys($data));
        $this->assertSame(['id', 'access', 'covered', 'details', 'calls'], array_keys($data['items'][0]));
        $this->assertSame(['method' => 'GET'], $data['items'][0]['details']);
        $this->assertSame(['file', 'line', 'example', 'scenario', 'tags', 'details'], array_keys($data['items'][0]['calls'][0]));
        $this->assertSame('/api/é/{id}', $data['items'][0]['calls'][0]['file']);
        $this->assertSame('GET /missing', $data['unmatched'][0]['label']);
        $this->assertStringContainsString('"other": {', $first);
    }

    public function testItemWithoutDetailsStillSerialisesAnObject(): void
    {
        $json = new JsonReporter()->render(new CoverageDocument('rest', 'abc', [new CoverageItem('alpha', AccessKind::Read, [])], [], []));

        $this->assertStringContainsString('"details": {}', $json);
    }

    public function testJsonReportCarriesTheGenerationDateInUtc(): void
    {
        $json = new JsonReporter()->render($this->document(), new DateTimeImmutable('2026-03-04 05:06:07', new DateTimeZone('Europe/Paris')));

        $this->assertSame('2026-03-04T04:06:07Z', json_decode($json, true, flags: \JSON_THROW_ON_ERROR)['meta']['generatedAt']);
    }

    public function testJunitReportFailsUncoveredItemsAndSkipsUnmatchedCalls(): void
    {
        $xml = new JunitReporter()->render($this->document());
        $dom = new DOMDocument();
        $this->assertTrue($dom->loadXML($xml));
        $xpath = new DOMXPath($dom);

        $suite = $xpath->query('/testsuites/testsuite')->item(0);
        $this->assertSame('rest', $suite->getAttribute('name'));
        $this->assertSame('4', $suite->getAttribute('tests'));
        $this->assertSame('2', $suite->getAttribute('failures'));
        $this->assertSame('1', $suite->getAttribute('skipped'));
        $this->assertSame(2, $xpath->query('//testcase/failure[@type="coverage"]')->length);
        $this->assertSame(1, $xpath->query('//testcase/skipped')->length);
    }

    public function testJunitReportEscapesIdentifiers(): void
    {
        $document = new CoverageDocument('rest', 'abc', [new CoverageItem('GET /a&b?x=<c>', AccessKind::Read, [], [])], [], []);
        $dom = new DOMDocument();

        $this->assertTrue($dom->loadXML(new JunitReporter()->render($document)));
        $this->assertSame('GET /a&b?x=<c>', new DOMXPath($dom)->query('//testcase')->item(0)->getAttribute('name'));
    }

    private function document(): CoverageDocument
    {
        $call = static fn (int $line): CallSite => new CallSite('/api/é/{id}', $line, null, 'Scenario '.$line, ['@a']);

        return new CoverageDocument(
            'rest',
            'abc',
            [
                new CoverageItem('gamma', AccessKind::Destructive, [], ['method' => 'DELETE']),
                new CoverageItem('beta', AccessKind::Write, [], ['method' => 'POST']),
                new CoverageItem('alpha', AccessKind::Read, [$call(9), $call(3)], ['method' => 'GET']),
            ],
            [new UnmatchedCall('GET /missing', $call(5))],
            [],
        );
    }
}
