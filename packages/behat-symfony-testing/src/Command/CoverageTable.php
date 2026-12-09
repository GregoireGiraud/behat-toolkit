<?php

declare(strict_types=1);

namespace Ggiraud\BehatSymfony\Command;

use Ggiraud\BehatSymfony\Coverage\Report\CoverageDocument;
use Symfony\Component\Console\Style\SymfonyStyle;

/** The protocol-specific part of the console report. */
interface CoverageTable
{
    /** Plural noun for the inventory items, used in the summary line. */
    public function noun(): string;

    public function render(SymfonyStyle $io, CoverageDocument $document): void;
}
