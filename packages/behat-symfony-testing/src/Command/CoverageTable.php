<?php

declare(strict_types=1);

namespace GGiraud\BehatSymfony\Command;

use GGiraud\BehatSymfony\Coverage\Report\CoverageDocument;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The protocol-specific part of the console report.
 *
 * @internal
 */
interface CoverageTable
{
    /** Plural noun for the inventory items, used in the summary line. */
    public function noun(): string;

    public function render(SymfonyStyle $io, CoverageDocument $document): void;
}
