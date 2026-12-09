<?php

declare(strict_types=1);

namespace GGiraud\BehatSymfony\Coverage\Rest;

/**
 * Whether an operation targets a collection URI or a single resource.
 *
 * @internal
 */
enum OperationType: string
{
    case Collection = 'collection';
    case Item = 'item';
}
