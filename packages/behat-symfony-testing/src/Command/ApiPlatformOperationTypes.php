<?php

declare(strict_types=1);

namespace GGiraud\BehatSymfony\Command;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\Factory\ResourceNameCollectionFactoryInterface;
use GGiraud\BehatSymfony\Coverage\Rest\OpenApiInventory;
use GGiraud\BehatSymfony\Coverage\Rest\OperationType;
use Symfony\Component\Routing\RouterInterface;

/**
 * Records in an OpenAPI document which reads API Platform declares as collection operations, rather than guessing it from the document.
 *
 * @internal
 */
final readonly class ApiPlatformOperationTypes
{
    public function __construct(
        private ResourceNameCollectionFactoryInterface $resourceNames,
        private ResourceMetadataCollectionFactoryInterface $resourceMetadata,
        private RouterInterface $router,
    ) {
    }

    /**
     * @param array<string, mixed> $document
     *
     * @return array<string, mixed> The document, with {@see OpenApiInventory::TYPE_EXTENSION} on each GET operation API Platform knows
     */
    public function annotate(array $document): array
    {
        foreach ($this->types() as $path => $type) {
            if (\is_array($document['paths'][$path]['get'] ?? null)) {
                $document['paths'][$path]['get'][OpenApiInventory::TYPE_EXTENSION] = $type->value;
            }
        }

        return $document;
    }

    /** @return array<string, OperationType> By the path under which the OpenAPI document lists the operation */
    private function types(): array
    {
        $routes = $this->router->getRouteCollection();
        $types = [];
        foreach ($this->resourceNames->create() as $class) {
            foreach ($this->resourceMetadata->create($class) as $resource) {
                foreach ($resource->getOperations() ?? [] as $operation) {
                    if ('GET' !== $operation->getMethod()) {
                        continue;
                    }

                    $routeName = $operation->getRouteName() ?? $operation->getName();
                    $path = null !== $routeName ? $routes->get($routeName)?->getPath() : null;
                    $path ??= rtrim($operation->getRoutePrefix() ?? '', '/').'/'.ltrim($operation->getUriTemplate() ?? '', '/');
                    $types[$this->documented($path)] = $operation instanceof CollectionOperationInterface ? OperationType::Collection : OperationType::Item;
                }
            }
        }

        return $types;
    }

    /** The path as the OpenAPI factory writes it: no format suffix and a leading slash. */
    private function documented(string $path): string
    {
        $path = (string) preg_replace('/(?:\{\.|\.\{)_format\}$/D', '', $path);

        return str_starts_with($path, '/') ? $path : '/'.$path;
    }
}
