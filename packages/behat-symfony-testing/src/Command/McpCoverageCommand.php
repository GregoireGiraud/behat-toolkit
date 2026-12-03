<?php

declare(strict_types=1);

namespace Ggiraud\BehatSymfony\Command;

use Behat\Gherkin\GherkinCompatibilityMode;
use Behat\Gherkin\Keywords\CachedArrayKeywords;
use Behat\Gherkin\Lexer;
use Behat\Gherkin\Parser;
use Ggiraud\BehatMcp\Coverage\CoverageCall;
use Ggiraud\BehatMcp\Coverage\CoverageReport;
use Ggiraud\BehatMcp\Coverage\FeatureCalls;
use Ggiraud\BehatMcp\McpClient;
use Ggiraud\BehatSymfony\KernelHttpClient;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Finder\Finder;

/** @phpstan-import-type Report from CoverageReport */
#[AsCommand(name: 'ops:mcp:coverage', description: 'Check MCP tool coverage in Behat features')]
final readonly class McpCoverageCommand
{
    public function __construct(
        private McpClient $client,
        private KernelHttpClient $http,
        private string $projectDir,
        private string $featuresDirectory,
        private ?string $email,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option('Read the tool inventory from a JSON file')] ?string $inventory = null,
        #[Option('Export the live tool inventory to a JSON file')] ?string $exportInventory = null,
        #[Option('Write the coverage report to a JSON file')] ?string $jsonReport = null,
        #[Option('Report missing coverage without failing')] bool $noFail = false,
    ): int {
        try {
            if (null !== $inventory && null !== $exportInventory) {
                throw new \RuntimeException('--export-inventory requires live discovery.');
            }

            $tools = null === $inventory ? $this->discoverTools() : $this->readInventory($inventory);
            $report = new CoverageReport()->build($tools, $this->featureCalls());
            if (null !== $exportInventory) {
                usort($tools, static fn (\stdClass $left, \stdClass $right): int => strcmp($left->name, $right->name));
                $this->writeJson($exportInventory, $tools);
            }
            if (null !== $jsonReport) {
                $json = $report;
                $json['otherOperations'] = (object) $json['otherOperations'];
                foreach ($json['tools'] as &$tool) {
                    foreach (['required', 'optional', 'undeclared'] as $key) {
                        $tool[$key] = (object) $tool[$key];
                    }
                }
                unset($tool);
                $json['tools'] = (object) $json['tools'];
                $this->writeJson($jsonReport, $json);
            }
            $this->showReport($io, $report);

            return !$noFail && $report['missing'] ? Command::FAILURE : Command::SUCCESS;
        } catch (\RuntimeException|\JsonException|\InvalidArgumentException $exception) {
            $io->getErrorStyle()->error($exception->getMessage());

            return Command::INVALID;
        }
    }

    /** @return list<\stdClass> */
    private function discoverTools(): array
    {
        $this->http->authenticateAs($this->email);

        try {
            return $this->client->listTools();
        } finally {
            try {
                $this->client->close();
            } finally {
                $this->http->authenticateAs(null);
            }
        }
    }

    /** @return list<\stdClass> */
    private function readInventory(string $path): array
    {
        $contents = file_get_contents($path);
        if (false === $contents) {
            throw new \RuntimeException('Cannot read inventory '.$path.'.');
        }
        $inventory = json_decode($contents, flags: JSON_THROW_ON_ERROR);
        if (!is_array($inventory) || !array_is_list($inventory) || array_filter($inventory, static fn (mixed $tool): bool => $tool instanceof \stdClass) !== $inventory) {
            throw new \RuntimeException('Expected an inventory JSON array of MCP tool definitions.');
        }

        return $inventory;
    }

    /** @return \Generator<int, CoverageCall> */
    private function featureCalls(): \Generator
    {
        $root = $this->projectDir;
        $parser = new Parser(new Lexer(CachedArrayKeywords::withDefaultKeywords()), GherkinCompatibilityMode::GHERKIN_42);
        $extractor = new FeatureCalls();
        $files = Finder::create()->files()->name('*.feature')->in($this->featuresDirectory)->sortByName();
        foreach ($files as $file) {
            $path = Path::makeRelative($file->getPathname(), $root);
            $feature = $parser->parseFile($file->getPathname());
            if (null === $feature) {
                throw new \RuntimeException('Expected a feature in '.$path.'.');
            }

            yield from $extractor->extract($feature, $path);
        }
    }

    private function writeJson(string $path, mixed $value): void
    {
        $json = json_encode($value, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL;
        if (false === file_put_contents($path, $json)) {
            throw new \RuntimeException('Cannot write '.$path.'.');
        }
    }

    /** @param Report $report */
    private function showReport(SymfonyStyle $output, array $report): void
    {
        $table = new Table($output);
        $table->setHeaders(['Outil', 'Appels', 'Avec assertion', 'Assertions', 'Succès', 'isError', 'JSON-RPC']);
        foreach ($report['tools'] as $name => $tool) {
            $table->addRow([(string) $name, count($tool['calls']), $tool['assertedCalls'], $tool['assertions'], ...array_values($tool['outcomes'])]);
        }
        $table->render();
        foreach ($report['tools'] as $name => $tool) {
            $output->writeln((string) $name);
            foreach (['codes' => 'Codes métier', 'rpcCodes' => 'Codes JSON-RPC', 'fields' => 'Champs d’erreur'] as $key => $label) {
                if ($tool[$key]) {
                    $output->writeln(sprintf('  %s  %s', $label, implode(', ', $tool[$key])));
                }
            }
            foreach (['required' => 'Requis', 'optional' => 'Facultatifs', 'undeclared' => 'Hors schéma'] as $key => $label) {
                if ($tool[$key]) {
                    $properties = [];
                    foreach ($tool[$key] as $property => $count) {
                        $properties[] = sprintf('%s (%d)', $property, $count);
                    }
                    $output->writeln(sprintf('  %s  %s', $label, implode(', ', $properties)));
                }
            }
        }
        foreach ($report['otherOperations'] as $method => $calls) {
            $output->writeln(sprintf('%s  %d appel(s)', $method, count($calls)));
        }
        foreach ($report['unmatched'] as $call) {
            $output->writeln(sprintf('Appel non apparié %s:%d%s  %s', $call->file, $call->line, null === $call->example ? '' : ' (exemple '.$call->example.')', $call->tool ?? '(nom absent ou dynamique)'));
        }

        $output->writeln(sprintf('%d/%d outils appelés.', count($report['tools']) - count($report['missing']), count($report['tools'])));
        if ($report['missing']) {
            $output->writeln('Outils sans scénario  '.implode(', ', $report['missing']));
        }
    }
}
