<?php

declare(strict_types=1);

namespace GGiraud\BehatMcp;

use Behat\Gherkin\Node\PyStringNode;
use Behat\Hook\AfterScenario;
use Behat\Step\Then;
use Behat\Step\When;
use GGiraud\BehatScenario\ScenarioVariables;
use Imbo\BehatApiExtension\ArrayContainsComparator;
use Imbo\BehatApiExtension\Context\ArrayContainsComparatorAwareContext;
use Mcp\Schema\JsonRpc\Error;

final class McpContext implements ArrayContainsComparatorAwareContext
{
    private ArrayContainsComparator $comparator;
    private ?McpResponse $response = null;

    public function __construct(
        private readonly McpClient $client,
        private readonly ScenarioVariables $variables = new ScenarioVariables(),
    ) {
        $this->comparator = new ArrayContainsComparator();
    }

    #[\Override]
    public function setArrayContainsComparator(ArrayContainsComparator $comparator): static
    {
        $this->comparator = $comparator;

        return $this;
    }

    #[AfterScenario]
    public function resetMcpScenario(): void
    {
        try {
            $this->client->close();
        } finally {
            $this->response = null;
        }
    }

    #[When('I initialize the MCP session')]
    public function initialize(): void
    {
        $this->response = $this->client->initialize();
    }

    #[When('I call the MCP tool :name')]
    #[When('I call the MCP tool :name with:')]
    public function callTool(string $name, ?PyStringNode $arguments = null): void
    {
        $params = $this->decodeObject($arguments);
        $this->request('tools/call', (object) ['name' => $name, 'arguments' => $params]);
    }

    #[When('I send the MCP request :method')]
    #[When('I send the MCP request :method with:')]
    public function sendRequest(string $method, ?PyStringNode $params = null): void
    {
        $this->request($method, $this->decodeObject($params));
    }

    #[When('I read the MCP resource :uri')]
    public function readResource(string $uri): void
    {
        $resolved = $this->variables->expand($uri);
        if (!\is_string($resolved)) {
            throw new \InvalidArgumentException('An MCP resource URI must be a string.');
        }

        $this->request('resources/read', (object) ['uri' => $resolved]);
    }

    #[Then('the MCP HTTP status should be :status')]
    public function assertStatus(int $status): void
    {
        $response = $this->response();
        $actual = $response->http->getStatusCode();
        if ($actual !== $status) {
            throw new \RuntimeException(sprintf('Expected MCP HTTP status %d, got %d. %s', $status, $actual, $response->diagnostic()));
        }
    }

    #[Then('the MCP tool should succeed')]
    public function assertSuccess(): void
    {
        $result = $this->toolResult();
        if (false !== ($result->isError ?? false)) {
            throw new \RuntimeException('MCP tool failed: '.json_encode($result, \JSON_THROW_ON_ERROR));
        }
    }

    #[Then('/^the MCP tool should succeed with (.+) at "([^"]*)" in "([^"]+)"$/')]
    public function assertSuccessWithValue(string $expected, string $pointer, string $source): void
    {
        $value = json_decode($expected, false, flags: \JSON_THROW_ON_ERROR);
        if (null !== $value && !\is_scalar($value)) {
            throw new \InvalidArgumentException('Expected a JSON scalar or null.');
        }

        $this->assertSuccess();
        JsonAssertions::same($value, JsonAssertions::at($this->payload($source), $pointer));
    }

    #[Then('the MCP tool should fail')]
    public function assertToolError(): void
    {
        JsonAssertions::same(true, $this->toolResult()->isError ?? null);
    }

    #[Then('the MCP tool should fail with error code :code')]
    #[Then('the MCP tool should fail with error code :code in :source')]
    public function assertToolFailureWithCode(string $code, string $source = 'structured content'): void
    {
        $this->assertToolError();
        $this->assertToolErrorCode($source, $code);
    }

    #[Then('the MCP :source error code should be :code')]
    public function assertToolErrorCode(string $source, string $code): void
    {
        JsonAssertions::same($code, JsonAssertions::at($this->payload($source), '/code'));
    }

    #[Then('the MCP JSON-RPC error code should be :code')]
    public function assertRpcError(int $code): void
    {
        JsonAssertions::same($code, $this->response()->message->error->code ?? null);
    }

    #[Then('the MCP request should be rejected as invalid parameters')]
    public function assertInvalidParameters(): void
    {
        $this->assertStatus($this->client->usesModernProtocol() ? 400 : 200);
        $response = $this->response();
        JsonAssertions::same('2.0', $response->message->jsonrpc ?? null);
        JsonAssertions::same($response->requestId, $response->message->id ?? null);
        $this->assertRpcError(Error::INVALID_PARAMS);
        JsonAssertions::absent($response->message, '/result');
    }

    #[Then('the MCP :source should contain JSON:')]
    public function assertPayloadContains(string $source, PyStringNode $expected): void
    {
        JsonAssertions::contains($this->payload($source), $this->decode($expected), $this->comparator);
    }

    #[Then('the MCP :source should equal JSON:')]
    #[Then('the MCP :source at :pointer should equal JSON:')]
    public function assertPayloadEquals(string $source, PyStringNode $expected, string $pointer = ''): void
    {
        JsonAssertions::equal(JsonAssertions::at($this->payload($source), $pointer), $this->decode($expected));
    }

    #[Then('the MCP :source should not include :pointer')]
    public function assertPayloadAbsent(string $source, string $pointer): void
    {
        JsonAssertions::absent($this->payload($source), $pointer);
    }

    #[Then('show current MCP response')]
    public function showResponse(): void
    {
        fwrite(\STDOUT, json_encode($this->response()->message, \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT).\PHP_EOL);
    }

    #[Then('the MCP :source list at :pointer should have :field in this order:')]
    public function assertListOrder(string $source, string $pointer, string $field, PyStringNode $expected): void
    {
        $list = JsonAssertions::at($this->payload($source), $pointer);
        if (!\is_array($list)) {
            throw new \RuntimeException('Expected a JSON list at '.$pointer);
        }

        $actual = array_map(fn (mixed $entry): mixed => JsonAssertions::at($entry, '/'.$field), $list);
        JsonAssertions::equal($actual, $this->decode($expected));
    }

    #[Then('the MCP :source object at :pointer should have exactly these keys:')]
    public function assertKeys(string $source, string $pointer, PyStringNode $expected): void
    {
        JsonAssertions::objectKeys(JsonAssertions::at($this->payload($source), $pointer), $this->decode($expected));
    }

    #[Then('I store the MCP :source at :pointer as :name')]
    public function storeValue(string $source, string $pointer, string $name): void
    {
        $this->variables->set($name, JsonAssertions::at($this->payload($source), $pointer));
    }

    #[Then('I store the entire MCP :source as :name')]
    public function storePayload(string $source, string $name): void
    {
        $this->variables->set($name, $this->payload($source));
    }

    #[Then('the MCP resource at index :index should have MIME type :type')]
    public function assertResourceMimeType(int $index, string $type): void
    {
        JsonAssertions::same($type, JsonAssertions::at($this->payload('raw response'), "/result/contents/$index/mimeType"));
    }

    #[Then('the MCP resource at index :index should decode to bytes starting with :prefix')]
    public function assertResourceBytes(int $index, string $prefix): void
    {
        $blob = JsonAssertions::at($this->payload('raw response'), "/result/contents/$index/blob");
        $decoded = \is_string($blob) ? base64_decode($blob, true) : false;
        if (false === $decoded || !str_starts_with($decoded, $prefix)) {
            throw new \RuntimeException('MCP resource does not contain the expected bytes.');
        }
    }

    private function request(string $method, \stdClass $params): void
    {
        $this->response = $this->client->request($method, $params);
    }

    private function response(): McpResponse
    {
        return $this->response ?? throw new \LogicException('No MCP response is available.');
    }

    private function toolResult(): \stdClass
    {
        $this->assertStatus(200);
        $result = $this->response()->result();
        if ($this->client->usesModernProtocol()) {
            JsonAssertions::same('complete', $result->resultType ?? null);
            if (!\is_array($result->content ?? null)) {
                throw new \RuntimeException('Expected a JSON array in the MCP tool result content.');
            }
        } else {
            JsonAssertions::same('complete', $result->resultType ?? 'complete');
        }

        return $result;
    }

    private function payload(string $source): mixed
    {
        return match ($source) {
            'text JSON' => $this->response()->textJson(),
            'structured content' => JsonAssertions::at($this->response()->result(), '/structuredContent'),
            'raw response' => $this->response()->message,
            default => throw new \InvalidArgumentException('Unknown MCP response source: '.$source),
        };
    }

    private function decode(PyStringNode $json): mixed
    {
        return $this->variables->expand(json_decode((string) $json, false, flags: \JSON_THROW_ON_ERROR));
    }

    private function decodeObject(?PyStringNode $json): \stdClass
    {
        $value = null === $json ? new \stdClass() : $this->decode($json);

        return $value instanceof \stdClass ? $value : throw new \InvalidArgumentException('MCP arguments must be a JSON object.');
    }
}
