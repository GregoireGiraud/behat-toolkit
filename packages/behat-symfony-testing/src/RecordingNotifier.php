<?php

declare(strict_types=1);

namespace Ggiraud\BehatSymfony;

use Symfony\Component\Notifier\Notification\Notification;
use Symfony\Component\Notifier\NotifierInterface;
use Symfony\Component\Notifier\Recipient\RecipientInterface;

final class RecordingNotifier implements NotifierInterface
{
    /** @var list<Notification> */
    private array $notifications = [];

    #[\Override]
    public function send(Notification $notification, RecipientInterface ...$recipients): void
    {
        $this->notifications[] = clone $notification;
    }

    /** @return list<Notification> */
    public function notifications(): array
    {
        return $this->notifications;
    }

    public function reset(): void
    {
        $this->notifications = [];
    }
}
