<?php

declare(strict_types=1);

namespace GGiraud\BehatSymfony\Command;

use GGiraud\BehatSymfony\Coverage\Report\CoverageDocument;
use GGiraud\BehatSymfony\Coverage\Report\CoverageItem;
use GGiraud\BehatSymfony\Coverage\Report\JsonReporter;
use GGiraud\BehatSymfony\Coverage\Report\JunitReporter;
use GGiraud\BehatSymfony\Coverage\Report\OutputFormat;
use GGiraud\BehatSymfony\Coverage\Report\UnmatchedCall;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Applies the shared options to a document, writes the requested reports and returns the exit code.
 *
 * @internal
 */
final readonly class CoverageEmitter
{
    public function __construct(private ClockInterface $clock)
    {
    }

    /** @throws \InvalidArgumentException|\RuntimeException */
    public function emit(SymfonyStyle $io, CoverageInput $input, CoverageDocument $document, CoverageTable $table): int
    {
        $plan = $input->plan();
        $access = $input->accessKind();
        if (null !== $access) {
            $document = $document->filter(static fn (CoverageItem $item): bool => $item->access === $access);
        }
        $generatedAt = $input->noTimestamp ? null : \DateTimeImmutable::createFromInterface($this->clock->now());

        foreach ($plan->formats as $format) {
            match ($format) {
                OutputFormat::Table => $this->renderTable($io, $document, $table),
                OutputFormat::Json => $this->write($io, $plan->pathOf($format), new JsonReporter()->render($document, $generatedAt)),
                OutputFormat::Junit => $this->write($io, $plan->pathOf($format), new JunitReporter()->render($document)),
            };
        }

        return $input->noFail || [] === $document->uncovered() ? Command::SUCCESS : Command::FAILURE;
    }

    private function renderTable(SymfonyStyle $io, CoverageDocument $document, CoverageTable $table): void
    {
        $table->render($io, $document);
        foreach ($document->unmatched as $call) {
            $io->writeln(sprintf('Unmatched call %s  %s', $call->site->location(), $this->unmatchedLabel($call)));
        }

        $summary = $document->summary();
        $io->writeln(sprintf('Coverage: %d/%d %s', $summary['covered'], $summary['items'], $table->noun()));
        if ($summary['uncovered']) {
            $io->writeln(sprintf('%s without scenarios  %s', mb_ucfirst($table->noun()), implode(', ', array_map(static fn (CoverageItem $item): string => $item->id, $document->uncovered()))));
        }
    }

    private function unmatchedLabel(UnmatchedCall $call): string
    {
        return $call->label ?? '(missing or dynamic name)';
    }

    private function write(SymfonyStyle $io, ?string $path, string $contents): void
    {
        if (null === $path) {
            $io->write($contents, false, OutputInterface::OUTPUT_RAW);

            return;
        }
        if (false === file_put_contents($path, $contents)) {
            throw new \RuntimeException('Cannot write '.$path.'.');
        }
    }
}
