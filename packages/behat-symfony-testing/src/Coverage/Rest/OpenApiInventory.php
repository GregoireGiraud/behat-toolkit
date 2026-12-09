<?php

declare(strict_types=1);

namespace Ggiraud\BehatSymfony\Coverage\Rest;

/** Reads the HTTP operations out of a decoded OpenAPI document. */
final readonly class OpenApiInventory
{
    private const array METHODS = ['get', 'head', 'post', 'put', 'patch', 'delete'];

    /** Query parameters that paginate rather than filter. */
    private const array PAGINATION = ['page', 'itemsPerPage', 'pagination', 'partial'];

    /**
     * @param array<string, mixed> $document
     *
     * @return list<RestOperation>
     *
     * @throws \RuntimeException when the document has no usable "paths" object
     */
    public function operations(array $document): array
    {
        $paths = $document['paths'] ?? null;
        if (!\is_array($paths)) {
            throw new \RuntimeException('Expected an OpenAPI document with a "paths" object.');
        }

        $operations = [];
        foreach ($paths as $path => $item) {
            if (!\is_array($item)) {
                continue;
            }
            foreach (self::METHODS as $method) {
                $operation = $item[$method] ?? null;
                if (!\is_array($operation)) {
                    continue;
                }

                $type = str_ends_with((string) $path, '}') ? OperationType::Item : OperationType::Collection;
                $operations[] = new RestOperation(
                    strtoupper($method),
                    (string) $path,
                    \is_string($operation['operationId'] ?? null) ? $operation['operationId'] : '',
                    $type,
                    $this->statuses($operation),
                    'get' === $method && OperationType::Collection === $type ? $this->filters([...$this->list($item['parameters'] ?? []), ...$this->list($operation['parameters'] ?? [])], $document) : [],
                );
            }
        }
        usort($operations, static fn (RestOperation $left, RestOperation $right): int => strcmp($left->id(), $right->id()));

        return $operations;
    }

    /** "title[]", "title[0]" and "title" are the same filter; "order[title]" keeps its key. */
    public static function filterName(string $name): string
    {
        return (string) preg_replace('/\[\d*\]$/D', '', $name);
    }

    /**
     * @param array<array-key, mixed> $operation
     *
     * @return list<int>
     */
    private function statuses(array $operation): array
    {
        $responses = $operation['responses'] ?? [];
        $statuses = [];
        foreach (\is_array($responses) ? array_keys($responses) : [] as $status) {
            if (1 === preg_match('/^[1-5]\d\d$/D', (string) $status)) {
                $statuses[] = (int) $status;
            }
        }
        sort($statuses);

        return $statuses;
    }

    /**
     * @param list<mixed>          $parameters
     * @param array<string, mixed> $document
     *
     * @return list<string>
     */
    private function filters(array $parameters, array $document): array
    {
        $filters = [];
        foreach ($parameters as $parameter) {
            $parameter = $this->resolve($parameter, $document);
            if (null === $parameter || 'query' !== ($parameter['in'] ?? null) || !\is_string($parameter['name'] ?? null)) {
                continue;
            }

            $name = self::filterName($parameter['name']);
            if (!\in_array($name, self::PAGINATION, true)) {
                $filters[$name] = $name;
            }
        }
        sort($filters, \SORT_STRING);

        return array_values($filters);
    }

    /**
     * @param array<string, mixed> $document
     *
     * @return array<array-key, mixed>|null
     */
    private function resolve(mixed $parameter, array $document): ?array
    {
        if (!\is_array($parameter)) {
            return null;
        }
        $reference = $parameter['$ref'] ?? null;
        if (!\is_string($reference)) {
            return $parameter;
        }

        $target = $document['components']['parameters'][basename($reference)] ?? null;

        return \is_array($target) && str_starts_with($reference, '#/components/parameters/') ? $target : null;
    }

    /** @return list<mixed> */
    private function list(mixed $value): array
    {
        return \is_array($value) ? array_values($value) : [];
    }
}
