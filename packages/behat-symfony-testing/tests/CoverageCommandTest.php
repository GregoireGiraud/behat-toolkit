<?php

declare(strict_types=1);

use GGiraud\BehatSymfony\Command\CoverageEmitter;
use GGiraud\BehatSymfony\Command\CoverageInput;
use GGiraud\BehatSymfony\Command\CoverageTable;
use GGiraud\BehatSymfony\Coverage\Report\AccessKind;
use GGiraud\BehatSymfony\Coverage\Report\CallSite;
use GGiraud\BehatSymfony\Coverage\Report\CoverageDocument;
use GGiraud\BehatSymfony\Coverage\Report\CoverageItem;
use GGiraud\BehatSymfony\Coverage\Report\OutputFormat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;

final class CoverageCommandTest extends TestCase
{
    /**
     * @param array<string, mixed>  $options
     * @param list<string>          $formats
     * @param array<string, string> $paths
     */
    #[DataProvider('plans')]
    public function testPlanResolvesFormatsAndTargets(array $options, array $formats, array $paths): void
    {
        $plan = $this->input($options)->plan();

        $this->assertSame($formats, array_map(static fn (OutputFormat $format): string => $format->value, $plan->formats));
        $this->assertSame($paths, $plan->paths);
    }

    /** @return iterable<string, array{array<string, mixed>, list<string>, array<string, string>}> */
    public static function plans(): iterable
    {
        yield 'table by default' => [[], ['table'], []];
        yield 'json file keeps the table' => [['json' => 'out.json'], ['table', 'json'], ['json' => 'out.json']];
        yield 'both files keep the table' => [['json' => 'a.json', 'junit' => 'b.xml'], ['table', 'json', 'junit'], ['json' => 'a.json', 'junit' => 'b.xml']];
        yield 'json alone on the standard output' => [['format' => ['json']], ['json'], []];
        yield 'json to a file and junit on the standard output' => [['format' => ['json', 'junit'], 'json' => 'a.json'], ['json', 'junit'], ['json' => 'a.json']];
    }

    /** @param array<string, mixed> $options */
    #[DataProvider('invalidInputs')]
    public function testInvalidInputIsRejected(array $options, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        $this->input($options)->validate();
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function invalidInputs(): iterable
    {
        yield 'unknown format' => [['format' => ['xml']], 'Unknown format "xml"'];
        yield 'unknown access' => [['access' => 'admin'], 'Unknown access "admin"'];
        yield 'two reports on the standard output' => [['format' => ['table', 'json']], 'share the standard output'];
        yield 'inventory in and out' => [['inventory' => 'in.json', 'exportInventory' => 'out.json'], '--export-inventory'];
    }

    public function testExitCodeReflectsUncoveredItems(): void
    {
        $this->assertSame(1, $this->emit([], $this->document())[0]);
        $this->assertSame(0, $this->emit(['noFail' => true], $this->document())[0]);
        $this->assertSame(0, $this->emit(['access' => 'read'], $this->document())[0]);
        $this->assertSame(1, $this->emit(['access' => 'write'], $this->document())[0]);
    }

    public function testTableOutputListsUncoveredItems(): void
    {
        [, $output] = $this->emit([], $this->document());

        $this->assertStringContainsString('Coverage: 1/2 things', $output);
        $this->assertStringContainsString('Things without scenarios  beta', $output);
    }

    public function testStandardOutputReceivesAReproducibleRawJsonReport(): void
    {
        [, $first] = $this->emit(['format' => ['json'], 'noTimestamp' => true], $this->document());
        [, $second] = $this->emit(['format' => ['json'], 'noTimestamp' => true], $this->document());

        $this->assertSame($first, $second);
        $this->assertArrayNotHasKey('generatedAt', json_decode($first, true, flags: \JSON_THROW_ON_ERROR)['meta']);
    }

    public function testReportsAreWrittenToTheRequestedFiles(): void
    {
        $directory = sys_get_temp_dir().'/coverage-'.bin2hex(random_bytes(4));
        mkdir($directory);
        try {
            $this->emit(['json' => $directory.'/r.json', 'junit' => $directory.'/r.xml'], $this->document());

            $json = json_decode((string) file_get_contents($directory.'/r.json'), true, flags: \JSON_THROW_ON_ERROR);
            $this->assertSame('2026-03-04T05:06:07Z', $json['meta']['generatedAt']);
            $this->assertStringStartsWith('<?xml', (string) file_get_contents($directory.'/r.xml'));
        } finally {
            array_map(unlink(...), glob($directory.'/*') ?: []);
            rmdir($directory);
        }
    }

    public function testUnwritableTargetIsReported(): void
    {
        $this->expectException(RuntimeException::class);

        set_error_handler(static fn (): bool => true);
        try {
            $this->emit(['json' => '/nonexistent-directory/r.json'], $this->document());
        } finally {
            restore_error_handler();
        }
    }

    /** @param array<string, mixed> $options */
    private function input(array $options): CoverageInput
    {
        $input = new CoverageInput();
        foreach ($options as $name => $value) {
            $input->{$name} = $value;
        }

        return $input;
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array{int, string}
     */
    private function emit(array $options, CoverageDocument $document): array
    {
        $buffer = new BufferedOutput();
        $emitter = new CoverageEmitter(new MockClock('2026-03-04 05:06:07 UTC'));
        $table = new class implements CoverageTable {
            #[Override]
            public function noun(): string
            {
                return 'things';
            }

            #[Override]
            public function render(SymfonyStyle $io, CoverageDocument $document): void
            {
            }
        };

        $code = $emitter->emit(new SymfonyStyle(new ArrayInput([]), $buffer), $this->input($options), $document, $table);

        return [$code, $buffer->fetch()];
    }

    private function document(): CoverageDocument
    {
        return new CoverageDocument('rest', 'abc', [
            new CoverageItem('alpha', AccessKind::Read, [new CallSite('a.feature', 3, null, 'Read alpha', [])], []),
            new CoverageItem('beta', AccessKind::Write, [], []),
        ], [], []);
    }
}
