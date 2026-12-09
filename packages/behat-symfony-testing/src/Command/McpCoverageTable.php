<?php

declare(strict_types=1);

namespace Ggiraud\BehatSymfony\Command;

use Ggiraud\BehatSymfony\Coverage\Report\CoverageDocument;
use Ggiraud\BehatSymfony\Coverage\Report\CoverageItem;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Style\SymfonyStyle;

final readonly class McpCoverageTable implements CoverageTable
{
    #[\Override]
    public function noun(): string
    {
        return 'outils';
    }

    #[\Override]
    public function render(SymfonyStyle $io, CoverageDocument $document): void
    {
        $table = new Table($io);
        $table->setHeaders(['Outil', 'Appels', 'Avec assertion', 'Assertions', 'Succès', 'isError', 'JSON-RPC']);
        foreach ($document->items as $item) {
            $table->addRow([$item->id, count($item->calls), $item->details['assertedCalls'], $item->details['assertions'], ...array_values($item->details['outcomes'])]);
        }
        $table->render();

        foreach ($document->items as $item) {
            $this->renderDetails($io, $item);
        }
        foreach ($document->other as $method => $calls) {
            $io->writeln(sprintf('%s  %d appel(s)', $method, count($calls)));
        }
    }

    private function renderDetails(SymfonyStyle $io, CoverageItem $item): void
    {
        $io->writeln($item->id);
        foreach (['codes' => 'Codes métier', 'rpcCodes' => 'Codes JSON-RPC', 'fields' => 'Champs d’erreur'] as $key => $label) {
            if ($item->details[$key]) {
                $io->writeln(sprintf('  %s  %s', $label, implode(', ', $item->details[$key])));
            }
        }
        foreach (['required' => 'Requis', 'optional' => 'Facultatifs', 'undeclared' => 'Hors schéma'] as $key => $label) {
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
