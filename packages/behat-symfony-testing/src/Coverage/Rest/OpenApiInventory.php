<?php

declare(strict_types=1);

namespace Ggiraud\BehatSymfony\Coverage\Rest;

/**
 * Reads the HTTP operations out of a decoded OpenAPI document.
 *
 * Whether a GET reads a collection or a single resource is taken, in this order, from the
 * {@see self::TYPE_EXTENSION} extension of the operation, from the schema of its success response
 * (an array or a "hydra:member"/"member" property is a collection) and, failing both, from the path
 * (one ending with a variable targets an item). Other methods only follow the shape of the path.
 */
final readonly class OpenApiInventory
{
    /** Operation extension stating "collection" or "item", for documents that know it better than their schemas do. */
    public const string TYPE_EXTENSION = 'x-operation-type';

    private const int SCHEMA_DEPTH = 6;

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
            foreach (RestOperation::METHODS as $method) {
                $operation = $item[strtolower($method)] ?? null;
                if (!\is_array($operation)) {
                    continue;
                }

                $type = $this->type((string) $path, $method, $operation, $document);
                $operations[] = new RestOperation(
                    $method,
                    (string) $path,
                    \is_string($operation['operationId'] ?? null) ? $operation['operationId'] : '',
                    $type,
                    $this->statuses($operation),
                    'GET' === $method && OperationType::Collection === $type ? $this->filters([...$this->list($item['parameters'] ?? []), ...$this->list($operation['parameters'] ?? [])], $document) : [],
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
     * @param array<string, mixed>    $document
     */
    private function type(string $path, string $method, array $operation, array $document): OperationType
    {
        $byPath = str_ends_with($path, '}') ? OperationType::Item : OperationType::Collection;
        if ('GET' !== $method) {
            return $byPath;
        }

        $declared = \is_string($operation[self::TYPE_EXTENSION] ?? null) ? OperationType::tryFrom($operation[self::TYPE_EXTENSION]) : null;
        if (null !== $declared) {
            return $declared;
        }

        $schemas = $this->successSchemas($operation, $document);
        if ([] === $schemas) {
            return $byPath;
        }

        return array_any($schemas, fn (mixed $schema): bool => $this->describesCollection($schema, $document, self::SCHEMA_DEPTH)) ? OperationType::Collection : OperationType::Item;
    }

    /**
     * @param array<array-key, mixed> $operation
     * @param array<string, mixed>    $document
     *
     * @return list<mixed> The schemas of the first documented 2xx response
     */
    private function successSchemas(array $operation, array $document): array
    {
        $responses = $this->responses($operation['responses'] ?? [], $document);
        ksort($responses);
        foreach ($responses as $status => $response) {
            if (1 !== preg_match('/^2\d\d$/D', (string) $status) || !\is_array($response)) {
                continue;
            }

            $schemas = [];
            foreach (\is_array($response['content'] ?? null) ? $response['content'] : [] as $media) {
                if (\is_array($media) && isset($media['schema'])) {
                    $schemas[] = $media['schema'];
                }
            }
            if ([] !== $schemas) {
                return $schemas;
            }
        }

        return [];
    }

    /**
     * @param array<string, mixed> $document
     *
     * @return array<array-key, mixed>
     */
    private function responses(mixed $responses, array $document): array
    {
        $resolved = [];
        foreach (\is_array($responses) ? $responses : [] as $status => $response) {
            $resolved[$status] = \is_array($response) && \is_string($response['$ref'] ?? null) ? $this->reference($response['$ref'], 'responses', $document) : $response;
        }

        return $resolved;
    }

    /** @param array<string, mixed> $document */
    private function describesCollection(mixed $schema, array $document, int $depth): bool
    {
        if (!\is_array($schema) || $depth < 1) {
            return false;
        }
        if (\is_string($schema['$ref'] ?? null)) {
            return $this->describesCollection($this->reference($schema['$ref'], 'schemas', $document), $document, $depth - 1);
        }
        if ('array' === ($schema['type'] ?? null) || (\is_array($schema['properties'] ?? null) && ([] !== array_intersect(['hydra:member', 'member'], array_keys($schema['properties']))))) {
            return true;
        }

        return array_any(['allOf', 'oneOf', 'anyOf'], fn ($keyword) => \is_array($schema[$keyword] ?? null) && array_any($schema[$keyword], fn (mixed $part): bool => $this->describesCollection($part, $document, $depth - 1)));
    }

    /**
     * @param array<string, mixed> $document
     *
     * @return array<array-key, mixed>|null
     */
    private function reference(string $reference, string $section, array $document): ?array
    {
        $prefix = '#/components/'.$section.'/';
        $target = str_starts_with($reference, $prefix) ? ($document['components'][$section][substr($reference, \strlen($prefix))] ?? null) : null;

        return \is_array($target) ? $target : null;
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

        return \is_string($reference) ? $this->reference($reference, 'parameters', $document) : $parameter;
    }

    /** @return list<mixed> */
    private function list(mixed $value): array
    {
        return \is_array($value) ? array_values($value) : [];
    }
}
