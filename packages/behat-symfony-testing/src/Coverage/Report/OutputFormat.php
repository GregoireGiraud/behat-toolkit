<?php

declare(strict_types=1);

namespace GGiraud\BehatSymfony\Coverage\Report;

/** @internal */
enum OutputFormat: string
{
    case Table = 'table';
    case Json = 'json';
    case Junit = 'junit';
}
