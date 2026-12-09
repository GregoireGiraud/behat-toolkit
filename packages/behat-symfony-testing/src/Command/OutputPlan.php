<?php

declare(strict_types=1);

namespace GGiraud\BehatSymfony\Command;

use GGiraud\BehatSymfony\Coverage\Report\OutputFormat;

/**
 * Which reports to produce and where they go; a format without a path writes to the standard output.
 *
 * @internal
 */
final readonly class OutputPlan
{
    /**
     * @param list<OutputFormat>    $formats
     * @param array<string, string> $paths   Target file by OutputFormat value
     */
    public function __construct(
        public array $formats,
        public array $paths,
    ) {
    }

    public function pathOf(OutputFormat $format): ?string
    {
        return $this->paths[$format->value] ?? null;
    }

    public function writesToStandardOutput(OutputFormat $format): bool
    {
        return \in_array($format, $this->formats, true) && null === $this->pathOf($format);
    }
}
