<?php

declare(strict_types=1);

namespace Ggiraud\BehatSymfony;

use Behat\Gherkin\Node\PyStringNode;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Then;
use Ggiraud\BehatScenario\ScenarioVariables;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\FulfilledPromise;
use GuzzleHttp\Promise\PromiseInterface;
use Imbo\BehatApiExtension\Context\ApiContext;
use Imbo\BehatApiExtension\Exception\AssertionFailedException;
use Psr\Http\Message\RequestInterface;

final class RestContext extends ApiContext
{
    /** @var (\Closure(array<string, mixed>): array<string, mixed>)|null */
    private ?\Closure $configureRequestOptions = null;
    private string $lastRequest = '';

    public function __construct(
        private readonly KernelHttpClient $http,
        private readonly ScenarioVariables $variables = new ScenarioVariables(),
        private readonly string $jsonContentType = 'application/json',
        private readonly ?string $patchContentType = null,
    ) {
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

    #[\Override]
    public function assertResponseCodeIs(int|string $code): bool
    {
        try {
            return parent::assertResponseCodeIs($code);
        } catch (AssertionFailedException $exception) {
            $body = (string) $this->response?->getBody();
            $excerpt = \strlen($body) > 2048 ? substr($body, 0, 2048).'…' : $body;

            throw new AssertionFailedException(sprintf('%s Request: %s. Response: %s', $exception->getMessage(), $this->lastRequest, '' === $excerpt ? '(empty)' : $excerpt), previous: $exception);
        }
    }

    #[Then('the response code is :status and the property :property is equal to :count')]
    public function assertStatusWithCount(int $status, string $property, int $count): void
    {
        $this->assertResponseCodeIs($status);
        $this->assertJsonProperties([$property => $count]);
    }

    #[Then('the response code is 422 with the following violations:')]
    public function assertViolations(TableNode $table): void
    {
        $this->assertResponseCodeIs(422);
        $violations = $table->getHash();
        $expected = ['violations' => '@arrayLength('.\count($violations).')'];
        foreach ($violations as $index => $violation) {
            $expected[sprintf('violations[%d]', $index)] = [
                'propertyPath' => $violation['field'],
                'code' => '' === $violation['code'] ? null : $violation['code'],
                'message' => $violation['message'],
            ];
        }

        $this->assertJsonProperties($expected);
    }

    #[Then('the response code is :status with problem type :type')]
    #[Then('the response code is :status with problem type :type:')]
    public function assertProblem(int $status, string $type, ?PyStringNode $details = null): void
    {
        $this->assertResponseCodeIs($status);
        $this->assertResponseHeaderMatches('Content-Type', '~^application/problem\+json\s*(?:;|$)~i');

        $expected = ['type' => $type];
        if (\array_key_exists('status', (array) $this->getResponseBody())) {
            $expected['status'] = $status;
        }
        $this->assertJsonProperties($expected);

        if (null !== $details) {
            $this->assertResponseBodyContainsJson($details);
        }
    }

    #[Then('I save the response property :property as :name')]
    public function saveResponseProperty(string $property, string $name): void
    {
        $body = $this->getResponseBody();
        if (!$body instanceof \stdClass || !property_exists($body, $property)) {
            throw new \RuntimeException('Missing response property: '.$property);
        }

        $this->variables->set($name, $body->{$property});
    }

    #[Then('show current response')]
    public function showResponse(): void
    {
        $this->requireResponse();
        fwrite(\STDOUT, (string) $this->response?->getBody().\PHP_EOL);
    }

    /** @param array<string, mixed> $expected */
    private function assertJsonProperties(array $expected): void
    {
        $this->assertResponseBodyContainsJson(new PyStringNode([json_encode($expected, \JSON_THROW_ON_ERROR)], 0));
    }

    #[\Override]
    protected function setRequestPath(string $path): static
    {
        return parent::setRequestPath($this->variables->expandPath($path));
    }

    #[\Override]
    protected function sendRequest(): static
    {
        $request = $this->request;
        $options = $this->requestOptions;
        try {
            if (null !== $this->configureRequestOptions) {
                $this->requestOptions = array_replace($options, ($this->configureRequestOptions)($options));
            }

            $this->sendWithDefaults();
            $this->lastRequest = $this->request->getMethod().' '.$this->request->getUri()->getPath();

            return $this;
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
                    $this->setRequestBody(json_encode($this->variables->expand($json), \JSON_THROW_ON_ERROR));
                }
            }

            if (!$request->hasHeader('Content-Type')) {
                $this->setRequestHeader('Content-Type', 'PATCH' === $request->getMethod() ? ($this->patchContentType ?? $this->jsonContentType) : $this->jsonContentType);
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
