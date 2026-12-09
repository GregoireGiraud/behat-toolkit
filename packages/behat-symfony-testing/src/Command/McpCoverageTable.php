<?php

declare(strict_types=1);

namespace GGiraud\BehatSymfony\Command;

use GGiraud\BehatSymfony\Coverage\Report\CoverageDocument;
use GGiraud\BehatSymfony\Coverage\Report\CoverageItem;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Style\SymfonyStyle;

/** @internal */
final readonly class McpCoverageTable implements CoverageTable
{
    #[\Override]
    public function noun(): string
    {
        return 'tools';
    }

    #[\Override]
    public function render(SymfonyStyle $io, CoverageDocument $document): void
    {
        $table = new Table($io);
        $table->setHeaders(['Tool', 'Calls', 'Asserted calls', 'Assertions', 'Success', 'isError', 'JSON-RPC']);
        foreach ($document->items as $item) {
            $table->addRow([$item->id, count($item->calls), $item->details['assertedCalls'], $item->details['assertions'], ...array_values($item->details['outcomes'])]);
        }
        $table->render();

        foreach ($document->items as $item) {
            $this->renderDetails($io, $item);
        }
        foreach ($document->other as $method => $calls) {
            $io->writeln(sprintf('%s  %d call(s)', $method, count($calls)));
        }
    }

    private function renderDetails(SymfonyStyle $io, CoverageItem $item): void
    {
        $io->writeln($item->id);
        foreach (['codes' => 'Domain codes', 'rpcCodes' => 'JSON-RPC codes', 'fields' => 'Error fields'] as $key => $label) {
            if ($item->details[$key]) {
                $io->writeln(sprintf('  %s  %s', $label, implode(', ', $item->details[$key])));
            }
        }
        foreach (['required' => 'Required', 'optional' => 'Optional', 'undeclared' => 'Undeclared'] as $key => $label) {
            $properties = $this->counts($item, $key);
            if ($properties) {
                $io->writeln(sprintf('  %s  %s', $label, implode(', ', $properties)));
            }
        }
    }

    /** @return list<string> */
    private function counts(CoverageItem $item, string $key): array
    {
        $properties = [];
        foreach ((array) $item->details[$key] as $property => $count) {
            $properties[] = sprintf('%s (%d)', $property, $count);
        }

        return $properties;
    }
}
