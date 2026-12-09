<?php

declare(strict_types=1);

namespace GGiraud\BehatSymfony\Command;

use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\Factory\ResourceNameCollectionFactoryInterface;
use ApiPlatform\OpenApi\Factory\OpenApiFactoryInterface;
use GGiraud\BehatSymfony\Coverage\FeatureScenarios;
use GGiraud\BehatSymfony\Coverage\Rest\OpenApiInventory;
use GGiraud\BehatSymfony\Coverage\Rest\RestCalls;
use GGiraud\BehatSymfony\Coverage\Rest\RestCoverageReport;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\MapInput;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

#[AsCommand(name: 'ops:api:coverage', description: 'Check HTTP API operation coverage in Behat features')]
final readonly class ApiPlatformRestCoverageCommand
{
    public function __construct(
        private OpenApiFactoryInterface $openApiFactory,
        private ResourceNameCollectionFactoryInterface $resourceNames,
        private ResourceMetadataCollectionFactoryInterface $resourceMetadata,
        private RouterInterface $router,
        private NormalizerInterface $normalizer,
        #[Autowire('%kernel.project_dir%')] private string $projectDir,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[MapInput] RestCoverageInput $input): int
    {
        try {
            $input->validate();

            $api = null === $input->inventory ? $this->documentation() : $this->readInventory($input->inventory);
            $operations = new OpenApiInventory()->operations($api);
            $scenarios = new FeatureScenarios($input->tag)->read(Path::makeAbsolute($input->features ?? 'tests/Behat/Http', $this->projectDir), $this->projectDir);
            $document = new RestCoverageReport()->build($operations, new RestCalls($input->infer)->extract($scenarios), $input->selection());
            if (null !== $input->exportInventory) {
                $this->writeJson($input->exportInventory, $api);
            }

            return new CoverageEmitter($this->clock)->emit($io, $input, $document, new RestCoverageTable());
        } catch (\RuntimeException|\JsonException|\InvalidArgumentException $exception) {
            $io->getErrorStyle()->error($exception->getMessage());

            return Command::INVALID;
        }
    }

    /** @return array<string, mixed> The same document as the OpenAPI export of the application */
    private function documentation(): array
    {
        $specVersion = '3';
        $data = $this->normalizer->normalize($this->openApiFactory->__invoke(['spec_version' => $specVersion]), 'json', ['spec_version' => $specVersion]);

        return new ApiPlatformOperationTypes($this->resourceNames, $this->resourceMetadata, $this->router)->annotate($this->decode(json_encode($data, \JSON_THROW_ON_ERROR)));
    }

    /** @return array<string, mixed> */
    private function readInventory(string $path): array
    {
        $contents = file_get_contents($path);
        if (false === $contents) {
            throw new \RuntimeException('Cannot read inventory '.$path.'.');
        }

        return $this->decode($contents);
    }

    /** @return array<string, mixed> */
    private function decode(string $contents): array
    {
        $document = json_decode($contents, true, flags: \JSON_THROW_ON_ERROR);
        if (!\is_array($document)) {
            throw new \RuntimeException('Expected an OpenAPI JSON document.');
        }

        return $document;
    }

    /** @param array<string, mixed> $value */
    private function writeJson(string $path, array $value): void
    {
        $json = json_encode($value, \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE).\PHP_EOL;
        if (false === file_put_contents($path, $json)) {
            throw new \RuntimeException('Cannot write '.$path.'.');
        }
    }
}
