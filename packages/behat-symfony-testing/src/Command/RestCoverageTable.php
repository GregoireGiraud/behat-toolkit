<?php

declare(strict_types=1);

namespace Ggiraud\BehatSymfony\Command;

use Ggiraud\BehatSymfony\Coverage\Report\CoverageDocument;
use Ggiraud\BehatSymfony\Coverage\Report\CoverageItem;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Style\SymfonyStyle;

final readonly class RestCoverageTable implements CoverageTable
{
    #[\Override]
    public function noun(): string
    {
        return 'opérations';
    }

    #[\Override]
    public function render(SymfonyStyle $io, CoverageDocument $document): void
    {
        $table = new Table($io);
        $table->setHeaders(['Opération', 'Appels', 'Avec assertion', 'Assertions', 'Statuts testés', 'Statuts non testés', 'Filtres non utilisés']);
        foreach ($document->items as $item) {
            $filters = $item->details['filters'];
            $table->addRow([
                $item->id,
                \count($item->calls),
                $item->details['assertedCalls'],
                $item->details['assertions'],
                $this->tested($item),
                implode(', ', $item->details['untestedStatuses']),
                [] === $filters['documented'] ? '' : sprintf('%d/%d', \count($filters['unused']), \count($filters['documented'])),
            ]);
        }
        $table->render();

        if ($io->isVerbose()) {
            foreach ($document->items as $item) {
                $this->renderDetails($io, $item);
            }
        }
    }

    /** Statuses seen with their call count; a trailing "*" marks a status deduced from the asserted body. */
    private function tested(CoverageItem $item): string
    {
        return implode(', ', array_map(
            static fn (array $status): string => sprintf('%d×%d%s', $status['status'], $status['count'], \in_array($status['status'], $item->details['inferredStatuses'], true) ? '*' : ''),
            $item->details['statuses'],
        ));
    }

    private function renderDetails(SymfonyStyle $io, CoverageItem $item): void
    {
        $lines = [
            'Filtres non utilisés' => $item->details['filters']['unused'],
            'Statuts hors documentation' => $item->details['undocumentedStatuses'],
            'Codes de violation' => $item->details['codes'],
            'Champs en violation' => $item->details['violationPaths'],
            'Types de problème' => $item->details['problemTypes'],
        ];
        $lines = array_filter($lines);
        if ([] === $lines) {
            return;
        }

        $io->writeln($item->id);
        foreach ($lines as $label => $values) {
            $io->writeln(sprintf('  %s  %s', $label, implode(', ', $values)));
        }
    }
}
