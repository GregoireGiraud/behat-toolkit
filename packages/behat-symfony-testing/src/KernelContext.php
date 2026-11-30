<?php

declare(strict_types=1);

namespace Ggiraud\BehatSymfony;

use Symfony\Component\HttpKernel\KernelInterface;

interface KernelContext
{
    public function setKernel(KernelInterface $kernel): void;
}
