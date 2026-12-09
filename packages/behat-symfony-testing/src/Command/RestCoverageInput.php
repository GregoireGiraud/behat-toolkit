<?php

declare(strict_types=1);

namespace GGiraud\BehatSymfony\Command;

use GGiraud\BehatSymfony\Coverage\Rest\OperationType;
use GGiraud\BehatSymfony\Coverage\Rest\RestFocus;
use GGiraud\BehatSymfony\Coverage\Rest\RestOperation;
use GGiraud\BehatSymfony\Coverage\Rest\RestSelection;
use Symfony\Component\Console\Attribute\Option;

/** @internal */
final class RestCoverageInput extends CoverageInput
{
    #[Option('Only report operations with this HTTP method')]
    public ?string $method = null;

    #[Option('Only report operations of this kind: GetCollection, Get, Post, Put, Patch or Delete')]
    public ?string $operation = null;

    #[Option('Only report operations on a collection or on an item')]
    public ?string $operationType = null;

    #[Option('Aspect to verify: all, 2xx, 4xx, 422, violations, errors or filters')]
    public string $focus = 'all';

    /** @var list<string> */
    #[Option('Leave out operations whose path or "METHOD path" matches this pattern, "*" being a wildcard (repeatable)')]
    public array $exclude = [];

    #[Option('When a call asserts no status, deduce it from the response body it asserts')]
    public bool $infer = false;

    #[\Override]
    public function validate(): void
    {
        parent::validate();
        $this->selection();
    }

    /** @throws \InvalidArgumentException */
    public function selection(): RestSelection
    {
        $method = null === $this->method ? null : strtoupper($this->method);
        if (null !== $method && !\in_array($method, RestOperation::METHODS, true)) {
            throw new \InvalidArgumentException(\sprintf('Unknown method "%s"; expected %s.', $this->method, implode(', ', RestOperation::METHODS)));
        }
        if (null !== $this->operation && !\in_array(strtolower($this->operation), array_map(strtolower(...), RestOperation::NAMES), true)) {
            throw new \InvalidArgumentException(\sprintf('Unknown operation "%s"; expected %s.', $this->operation, implode(', ', RestOperation::NAMES)));
        }

        return new RestSelection(
            $method,
            $this->operation,
            null === $this->operationType ? null : (OperationType::tryFrom($this->operationType) ?? throw new \InvalidArgumentException(\sprintf('Unknown operation type "%s"; expected %s.', $this->operationType, implode(', ', array_column(OperationType::cases(), 'value'))))),
            RestFocus::tryFrom($this->focus) ?? throw new \InvalidArgumentException(\sprintf('Unknown focus "%s"; expected %s.', $this->focus, implode(', ', array_column(RestFocus::cases(), 'value')))),
            $this->exclude,
        );
    }
}
