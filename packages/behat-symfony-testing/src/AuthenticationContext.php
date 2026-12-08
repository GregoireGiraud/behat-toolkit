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
        $this->http->authenticateAs($email, ['*']);
    }

    #[Given('I log in as :email with all scopes')]
    public function authenticateWithAllScopes(string $email): void
    {
        $this->http->authenticateAs($email, ['*']);
    }

    #[Given('I log in as :email with scopes :scopes')]
    public function authenticateWithScopes(string $email, string $scopes): void
    {
        $requestedScopes = preg_split('/\\s+/', trim($scopes), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $this->http->authenticateAs($email, $requestedScopes);
    }

    #[Given('I log in as :email without scopes')]
    public function authenticateWithoutScopes(string $email): void
    {
        $this->http->authenticateAs($email, []);
    }

    #[Given('I am unauthenticated')]
    public function unauthenticate(): void
    {
        $this->http->authenticateAs(null);
    }
}
