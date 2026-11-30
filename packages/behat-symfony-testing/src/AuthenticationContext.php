<?php

declare(strict_types=1);

namespace Ggiraud\BehatSymfony;

use Behat\Behat\Context\Context;
use Behat\Step\Given;

final readonly class AuthenticationContext implements Context
{
    public function __construct(private KernelHttpClient $http)
    {
    }

    #[Given('I log in as :email')]
    public function authenticate(string $email): void
    {
        $this->http->authenticateAs($email);
    }

    #[Given('I am unauthenticated')]
    public function unauthenticate(): void
    {
        $this->http->authenticateAs(null);
    }
}
