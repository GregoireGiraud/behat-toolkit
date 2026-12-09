<?php

declare(strict_types=1);

namespace GGiraud\BehatSymfony;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

final class TestHeaderAuthenticator extends AbstractAuthenticator
{
    public function __construct(private readonly string $emailHeader = 'X-Email')
    {
    }

    public function supports(Request $request): bool
    {
        return $request->headers->has($this->emailHeader)
            && !$request->headers->has('Authorization');
    }

    public function authenticate(Request $request): Passport
    {
        $email = $request->headers->get($this->emailHeader);

        if (!$email) {
            throw new CustomUserMessageAuthenticationException($this->emailHeader.' header is missing or empty.');
        }

        return new SelfValidatingPassport(new UserBadge($email));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        return new JsonResponse(
            ['message' => $exception->getMessageKey()],
            Response::HTTP_UNAUTHORIZED
        );
    }
}
