<?php

declare(strict_types=1);

namespace Ggiraud\BehatSymfony\Coverage\Report;

enum AccessKind: string
{
    case Read = 'read';
    case Write = 'write';
    case Destructive = 'destructive';
}
