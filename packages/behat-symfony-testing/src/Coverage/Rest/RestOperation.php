<?php

declare(strict_types=1);

namespace GGiraud\BehatSymfony\Coverage\Rest;

use GGiraud\BehatSymfony\Coverage\Report\AccessKind;

/**
 * An HTTP operation documented by the API, identified by its method and path template.
 *
 * @internal
 */
final readonly class RestOperation
{
    /** The methods an OpenAPI path item can document. */
    public const array METHODS = ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS', 'TRACE'];

    public const array NAMES = ['GetCollection', 'Get', 'Head', 'Post', 'Put', 'Patch', 'Delete', 'Options', 'Trace'];

    /**
     * @param list<int>    $statuses Documented response status codes
     * @param list<string> $filters  Documented query filters of a collection read, normalised by {@see OpenApiInventory::filterName()}
     */
    public function __construct(
        public string $method,
        public string $path,
        public string $operationId,
        public OperationType $type,
        public array $statuses,
        public array $filters,
    ) {
    }

    public function id(): string
    {
        return $this->method.' '.$this->path;
    }

    /** The API Platform operation name, e.g. GetCollection for a GET on a collection URI. */
    public function name(): string
    {
        return match ($this->method) {
            'GET' => OperationType::Collection === $this->type ? 'GetCollection' : 'Get',
            default => ucfirst(strtolower($this->method)),
        };
    }

    public function access(): AccessKind
    {
        return match ($this->method) {
            'GET', 'HEAD', 'OPTIONS', 'TRACE' => AccessKind::Read,
            'DELETE' => AccessKind::Destructive,
            default => AccessKind::Write,
        };
    }

    /** @return array{id: string, operationId: string, type: string, statuses: list<int>, filters: list<string>} */
    public function toArray(): array
    {
        return ['id' => $this->id(), 'operationId' => $this->operationId, 'type' => $this->type->value, 'statuses' => $this->statuses, 'filters' => $this->filters];
    }
}
