<?php

declare(strict_types=1);

namespace GGiraud\BehatSymfony\Command;

use GGiraud\BehatSymfony\Coverage\Report\AccessKind;
use GGiraud\BehatSymfony\Coverage\Report\OutputFormat;
use Symfony\Component\Console\Attribute\Option;

/**
 * Options shared by every coverage command, whatever the protocol.
 *
 * @internal
 */
class CoverageInput
{
    #[Option('Directory of the Behat features to analyse, relative to the project')]
    public ?string $features = null;

    /** @var list<string> */
    #[Option('Report format: table, json or junit (repeatable); json and junit go to the standard output unless a file is given')]
    public array $format = [];

    #[Option('Write the JSON report to this file')]
    public ?string $json = null;

    #[Option('Write the JUnit report to this file')]
    public ?string $junit = null;

    /** @var list<string> */
    #[Option('Only analyse scenarios carrying this tag (repeatable)')]
    public array $tag = [];

    #[Option('Only report items with this access: read, write or destructive')]
    public ?string $access = null;

    #[Option('Read the inventory from a JSON file instead of the application')]
    public ?string $inventory = null;

    #[Option('Export the application inventory to a JSON file')]
    public ?string $exportInventory = null;

    #[Option('Report uncovered items without failing')]
    public bool $noFail = false;

    #[Option('Leave the generation date out of the reports so that they are reproducible')]
    public bool $noTimestamp = false;

    /** @throws \InvalidArgumentException */
    public function validate(): void
    {
        if (null !== $this->inventory && null !== $this->exportInventory) {
            throw new \InvalidArgumentException('--export-inventory requires the application inventory; do not combine it with --inventory.');
        }
        $this->accessKind();
        $this->plan();
    }

    /** @throws \InvalidArgumentException */
    public function accessKind(): ?AccessKind
    {
        return null === $this->access ? null : (AccessKind::tryFrom($this->access) ?? throw new \InvalidArgumentException(sprintf('Unknown access "%s"; expected %s.', $this->access, implode(', ', array_column(AccessKind::cases(), 'value')))));
    }

    /** @throws \InvalidArgumentException */
    public function plan(): OutputPlan
    {
        $formats = [];
        foreach ($this->format as $name) {
            $format = OutputFormat::tryFrom($name) ?? throw new \InvalidArgumentException(sprintf('Unknown format "%s"; expected %s.', $name, implode(', ', array_column(OutputFormat::cases(), 'value'))));
            $formats[$format->value] = $format;
        }
        $formats = [] === $formats ? [OutputFormat::Table->value => OutputFormat::Table] : $formats;
        $paths = array_filter([OutputFormat::Json->value => $this->json, OutputFormat::Junit->value => $this->junit], static fn (?string $path): bool => null !== $path);
        foreach (array_keys($paths) as $name) {
            $formats[$name] = OutputFormat::from($name);
        }

        $plan = new OutputPlan(array_values($formats), $paths);
        $onStandardOutput = array_filter($plan->formats, $plan->writesToStandardOutput(...));
        if (count($onStandardOutput) > 1) {
            throw new \InvalidArgumentException(sprintf('Formats %s would share the standard output; give a file to all but one.', implode(' and ', array_map(static fn (OutputFormat $format): string => $format->value, $onStandardOutput))));
        }

        return $plan;
    }
}
