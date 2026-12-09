<?php

declare(strict_types=1);

namespace GGiraud\BehatSymfony\Coverage\Rest;

/**
 * One aspect of the API to verify: which operations are concerned and which calls count towards them.
 *
 * @internal
 */
enum RestFocus: string
{
    case All = 'all';
    case Success = '2xx';
    case ClientError = '4xx';
    case Unprocessable = '422';
    case Violations = 'violations';
    case Errors = 'errors';
    case Filters = 'filters';

    public function concerns(RestOperation $operation): bool
    {
        return match ($this) {
            self::All, self::Success => true,
            self::ClientError => [] !== array_filter($operation->statuses, static fn (int $status): bool => $status >= 400 && $status < 500),
            self::Unprocessable, self::Violations => \in_array(422, $operation->statuses, true),
            self::Errors => [] !== array_filter($operation->statuses, static fn (int $status): bool => $status >= 400),
            self::Filters => [] !== $operation->filters,
        };
    }

    /** Whether the call exercises what this focus is about on the operation it was matched to. */
    public function counts(RestCall $call, RestOperation $operation): bool
    {
        $statuses = $call->observedStatuses();

        return match ($this) {
            self::All => true,
            self::Success => [] !== array_filter($statuses, static fn (int $status): bool => $status >= 200 && $status < 300),
            self::ClientError => [] !== array_filter($statuses, static fn (int $status): bool => $status >= 400 && $status < 500),
            self::Unprocessable => \in_array(422, $statuses, true),
            self::Violations => [] !== $call->violationPaths || [] !== $call->codes,
            self::Errors => [] !== array_filter($statuses, static fn (int $status): bool => $status >= 400),
            self::Filters => [] !== array_intersect($operation->filters, $call->query),
        };
    }
}
