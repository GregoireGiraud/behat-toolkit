<?php

declare(strict_types=1);

namespace Ggiraud\BehatSymfony\Coverage\Report;

enum OutputFormat: string
{
    case Table = 'table';
    case Json = 'json';
    case Junit = 'junit';
}
