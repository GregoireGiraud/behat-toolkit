<?php

declare(strict_types=1);

namespace Ggiraud\BehatSymfony;

use Behat\Behat\Context\Context;
use Behat\Behat\Context\Initializer\ContextInitializer;
use Symfony\Component\HttpKernel\KernelInterface;

final readonly class KernelContextInitializer implements ContextInitializer
{
    public function __construct(private KernelInterface $kernel)
    {
    }

    #[\Override]
    public function initializeContext(Context $context): void
    {
        if ($context instanceof KernelContext) {
            $context->setKernel($this->kernel);
        }
    }
}
