<?php

declare(strict_types=1);

namespace GGiraud\BehatSymfony\Command;

use GGiraud\BehatSymfony\Coverage\FeatureScenarios;
use GGiraud\BehatSymfony\Coverage\Mcp\CoverageReport;
use GGiraud\BehatSymfony\Coverage\Mcp\FeatureCalls;
use Mcp\Capability\Registry;
use Mcp\Capability\Registry\Loader\LoaderInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\MapInput;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Path;

#[AsCommand(name: 'ops:mcp:coverage', description: 'Check MCP tool coverage in Behat features')]
final readonly class ApiPlatformMcpCoverageCommand
{
    public function __construct(
        #[Autowire(service: 'api_platform.mcp.loader')] private LoaderInterface $loader,
        #[Autowire('%kernel.project_dir%')] private string $projectDir,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[MapInput] CoverageInput $input,
        #[Option('Alias of --json')] ?string $jsonReport = null,
    ): int {
        try {
            if (null !== $jsonReport) {
                if (null !== $input->json && $input->json !== $jsonReport) {
                    throw new \InvalidArgumentException('--json-report is an alias of --json; give only one of them.');
                }
                $input->json = $jsonReport;
            }
            $input->validate();

            $tools = null === $input->inventory
                ? $this->decodeInventory(json_encode(array_values(new Registry(loader: $this->loader)->getTools()->references), \JSON_THROW_ON_ERROR))
                : $this->readInventory($input->inventory);
            $scenarios = new FeatureScenarios($input->tag)->read(Path::makeAbsolute($input->features ?? 'tests/Behat/Mcp', $this->projectDir), $this->projectDir);
            $document = new CoverageReport()->build($tools, new FeatureCalls()->extract($scenarios));
            if (null !== $input->exportInventory) {
                usort($tools, static fn (\stdClass $left, \stdClass $right): int => strcmp($left->name, $right->name));
                $this->writeJson($input->exportInventory, $tools);
            }

            return new CoverageEmitter($this->clock)->emit($io, $input, $document, new McpCoverageTable());
        } catch (\RuntimeException|\JsonException|\InvalidArgumentException $exception) {
            $io->getErrorStyle()->error($exception->getMessage());

            return Command::INVALID;
        }
    }

    /** @return list<\stdClass> */
    private function readInventory(string $path): array
    {
        $contents = file_get_contents($path);
        if (false === $contents) {
            throw new \RuntimeException('Cannot read inventory '.$path.'.');
        }

        return $this->decodeInventory($contents);
    }

    /** @return list<\stdClass> */
    private function decodeInventory(string $contents): array
    {
        $inventory = json_decode($contents, flags: JSON_THROW_ON_ERROR);
        if (!is_array($inventory) || !array_is_list($inventory) || array_filter($inventory, static fn (mixed $tool): bool => $tool instanceof \stdClass) !== $inventory) {
            throw new \RuntimeException('Expected an inventory JSON array of MCP tool definitions.');
        }

        return $inventory;
    }

    private function writeJson(string $path, mixed $value): void
    {
        $json = json_encode($value, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL;
        if (false === file_put_contents($path, $json)) {
            throw new \RuntimeException('Cannot write '.$path.'.');
        }
    }
}
