<?php

declare(strict_types=1);

namespace Ggiraud\BehatSymfony;

use Behat\Behat\Tester\Exception\PendingException;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpKernel\KernelInterface;

final class KernelHttpClient implements ClientInterface
{
    private ?KernelBrowser $browser = null;
    private ?string $email = null;
    private bool $authenticationSelected = false;

    public function __construct(
        private KernelInterface $kernel,
        private readonly bool $requireAuthenticationSelection = false,
        private readonly string $authenticationHeader = 'X-Email',
    ) {
    }

    public function setKernel(KernelInterface $kernel): void
    {
        $this->kernel = $kernel;
        $this->browser = null;
        $this->authenticationSelected = false;
        $this->email = null;
    }

    public function authenticateAs(?string $email): void
    {
        $this->authenticationSelected = true;
        $this->email = $email;
    }

    #[\Override]
    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        return $this->send($request);
    }

    /**
     * @param array<string, mixed> $parameters
     * @param array<string, mixed> $files
     */
    public function send(RequestInterface $request, array $parameters = [], array $files = [], ?string $content = null): ResponseInterface
    {
        $hasAuthorization = $request->hasHeader('Authorization');
        $hasAuthenticationHeader = $request->hasHeader($this->authenticationHeader);
        if ($this->requireAuthenticationSelection && !$this->authenticationSelected && !$hasAuthorization && !$hasAuthenticationHeader) {
            throw new PendingException('You forgot to log in.');
        }

        if ($hasAuthorization) {
            $request = $request->withoutHeader($this->authenticationHeader);
        } elseif (null !== $this->email && !$hasAuthenticationHeader) {
            $request = $request->withHeader($this->authenticationHeader, $this->email);
        }

        $server = [];
        foreach ($request->getHeaders() as $header => $values) {
            $name = str_replace('-', '_', strtoupper($header));
            if (!\in_array($name, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true)) {
                $name = 'HTTP_'.$name;
            }

            $server[$name] = implode(', ', $values);
        }

        $browser = $this->browser ??= $this->createBrowser();
        $browser->request($request->getMethod(), (string) $request->getUri(), $parameters, $files, $server, $content ?? (string) $request->getBody());
        $response = $browser->getInternalResponse();

        return new Response($response->getStatusCode(), $response->getHeaders(), $response->getContent());
    }

    private function createBrowser(): KernelBrowser
    {
        $this->kernel->boot();
        $browser = $this->kernel->getContainer()->get('test.client');
        if (!$browser instanceof KernelBrowser) {
            throw new \LogicException('The test kernel must expose the BrowserKit test.client service.');
        }

        $browser->disableReboot();
        $browser->followRedirects(false);

        return $browser;
    }
}
