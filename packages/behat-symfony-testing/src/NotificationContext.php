<?php

declare(strict_types=1);

namespace Ggiraud\BehatSymfony;

use Behat\Behat\Context\Context;
use Behat\Hook\BeforeScenario;
use Behat\Step\Then;

final readonly class NotificationContext implements Context
{
    public function __construct(private RecordingNotifier $notifier)
    {
    }

    #[BeforeScenario]
    public function resetNotifications(): void
    {
        $this->notifier->reset();
    }

    #[Then(':count notifications should have been sent')]
    public function assertCount(int $count): void
    {
        $actual = \count($this->notifier->notifications());
        if ($count !== $actual) {
            throw new \RuntimeException(\sprintf('Expected %d notifications, got %d.', $count, $actual));
        }
    }

    #[Then('a notification with subject :subject should have been sent')]
    public function assertSubject(string $subject): void
    {
        foreach ($this->notifier->notifications() as $notification) {
            if ($subject === $notification->getSubject()) {
                return;
            }
        }

        throw new \RuntimeException('Missing notification with subject: '.$subject);
    }
}
