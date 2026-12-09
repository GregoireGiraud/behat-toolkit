<?php

declare(strict_types=1);

namespace GGiraud\BehatSymfony\Coverage\Report;

/** @internal */
enum AccessKind: string
{
    case Read = 'read';
    case Write = 'write';
    case Destructive = 'destructive';
}
