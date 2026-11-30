<?php

declare(strict_types=1);

namespace Ggiraud\BehatSymfony;

use Behat\Behat\Context\Context;
use Behat\Hook\AfterScenario;
use Behat\Step\Given;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;

final class ClockContext implements Context
{
    private ?ClockInterface $previous = null;

    #[Given('the date is set to :date')]
    #[Given('the date is set to :date and timezone is :timezone')]
    public function freeze(string $date, ?string $timezone = null): void
    {
        $this->previous ??= Clock::get();
        Clock::set(new MockClock($date, $timezone));
    }

    #[AfterScenario]
    public function restore(): void
    {
        if (null !== $this->previous) {
            Clock::set($this->previous);
            $this->previous = null;
        }
    }
}
