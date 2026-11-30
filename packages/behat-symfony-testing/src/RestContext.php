<?php

declare(strict_types=1);

namespace Ggiraud\BehatSymfony;

use Behat\Behat\Tester\Exception\PendingException;
use Behat\Step\Then;
use Ggiraud\BehatScenario\ScenarioValues;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\FulfilledPromise;
use GuzzleHttp\Promise\PromiseInterface;
use Imbo\BehatApiExtension\Context\ApiContext;
use Psr\Http\Message\RequestInterface;
use Symfony\Component\HttpKernel\KernelInterface;

final class RestContext extends ApiContext implements KernelContext
{
    /** @var (\Closure(array<string, mixed>): array<string, mixed>)|null */
    private ?\Closure $configureRequestOptions = null;

    public function __construct(
        private readonly KernelHttpClient $http,
        private readonly ScenarioValues $values = new ScenarioValues(),
    ) {
    }

    #[\Override]
    public function setKernel(KernelInterface $kernel): void
    {
        $this->http->setKernel($kernel);
    }

    /** @param \Closure(array<string, mixed>): array<string, mixed> $configure */
    public function configureRequestOptions(\Closure $configure): void
    {
        $this->configureRequestOptions = $configure;
    }

    /** @param array<string, mixed> $config */
    #[\Override]
    public function initializeClient(array $config): static
    {
        $config['handler'] ??= HandlerStack::create(
            fn (RequestInterface $request, array $options): PromiseInterface => new FulfilledPromise(
                new FormRequest($this->http)->send($request, $options),
            ),
        );

        return parent::initializeClient($config);
    }

    #[Then('I save the response property :property as :name')]
    public function saveResponseProperty(string $property, string $name): void
    {
        $body = $this->getResponseBody();
        if (!$body instanceof \stdClass || !property_exists($body, $property)) {
            throw new \RuntimeException('Missing response property: '.$property);
        }

        $this->values->set($name, $body->{$property});
    }

    #[Then('show current response')]
    public function showResponse(): void
    {
        $this->requireResponse();
        fwrite(\STDOUT, (string) $this->response?->getBody().\PHP_EOL);
    }

    #[\Override]
    protected function setRequestPath(string $path): static
    {
        return parent::setRequestPath($this->values->expandPath($path));
    }

    #[\Override]
    protected function sendRequest(): static
    {
        if (!$this->http->hasAuthenticationSelection() && !$this->request->hasHeader('Authorization')
            && !$this->request->hasHeader('X-Email') && !($this->requestOptions['auth'] ?? null)) {
            throw new PendingException('You forgot to log in.');
        }

        $request = $this->request;
        $options = $this->requestOptions;
        try {
            if (null !== $this->configureRequestOptions) {
                $this->requestOptions = array_replace($options, ($this->configureRequestOptions)($options));
            }

            return $this->sendWithDefaults();
        } finally {
            $this->requestOptions = $options;
            $this->request = $request;
        }
    }

    private function sendWithDefaults(): static
    {
        $request = $this->request;
        $form = $this->requestOptions['form_params'] || $this->requestOptions['multipart'];
        if (!$form) {
            $body = (string) $request->getBody();
            if ('' !== $body && str_contains($body, '%')) {
                $json = json_decode($body, false);
                if (\JSON_ERROR_NONE === json_last_error()) {
                    $this->setRequestBody(json_encode($this->values->expand($json), \JSON_THROW_ON_ERROR));
                }
            }

            if (!$request->hasHeader('Content-Type')) {
                $this->setRequestHeader('Content-Type', 'PATCH' === $request->getMethod() ? 'application/merge-patch+json' : 'application/ld+json');
            }
        }

        if ($this->requestOptions['multipart']) {
            $this->requestOptions['behat_multipart'] = [
                ...$this->requestOptions['multipart'],
                ...array_map(
                    static fn (string $name, mixed $value): array => ['name' => $name, 'contents' => $value],
                    array_keys($this->requestOptions['form_params']),
                    array_values($this->requestOptions['form_params']),
                ),
            ];
        }

        return parent::sendRequest();
    }
}
