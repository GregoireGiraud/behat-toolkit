<?php

declare(strict_types=1);

namespace Ggiraud\BehatMcp;

use Behat\Gherkin\Node\PyStringNode;
use Behat\Hook\AfterScenario;
use Behat\Step\Then;
use Behat\Step\When;
use Ggiraud\BehatScenario\ScenarioValues;
use GuzzleHttp\Client;
use Imbo\BehatApiExtension\ArrayContainsComparator;
use Imbo\BehatApiExtension\Context\ArrayContainsComparatorAwareContext;
use Psr\Http\Client\ClientInterface;

final class McpContext implements ArrayContainsComparatorAwareContext
{
    private readonly McpClient $client;
    private ArrayContainsComparator $comparator;
    private ?McpResponse $response = null;

    /** @var array<string, \stdClass> */
    private array $tools = [];

    /** @param array<string, string> $headers */
    public function __construct(
        string $endpoint,
        ?ClientInterface $http = null,
        private readonly ScenarioValues $values = new ScenarioValues(),
        array $headers = [],
    ) {
        $this->client = new McpClient($http ?? new Client(['timeout' => 10, 'stream' => true]), $endpoint, $headers);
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
            $this->tools = [];
            $this->values->reset();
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
        $resolved = $this->values->expand($uri);
        if (!\is_string($resolved)) {
            throw new \InvalidArgumentException('An MCP resource URI must be a string.');
        }

        $this->request('resources/read', (object) ['uri' => $resolved]);
    }

    #[When('I list the MCP tools')]
    public function listTools(): void
    {
        $this->tools = [];
        $cursors = [];
        $params = new \stdClass();
        while (true) {
            $this->request('tools/list', $params);
            $result = $this->response()->result();
            foreach ($result->tools as $tool) {
                if (isset($this->tools[$tool->name])) {
                    throw new \RuntimeException('Duplicate MCP tool: '.$tool->name);
                }

                $this->tools[$tool->name] = $tool;
            }

            $cursor = $result->nextCursor ?? null;
            if (null === $cursor) {
                return;
            }

            if (!\is_string($cursor) || isset($cursors[$cursor])) {
                throw new \RuntimeException('Invalid or repeated MCP tools cursor.');
            }

            $cursors[$cursor] = true;
            $params->cursor = $cursor;
        }
    }

    #[Then('the MCP tools should be exactly:')]
    public function assertToolNames(PyStringNode $expected): void
    {
        $names = array_keys($this->tools);
        sort($names);
        $expectedNames = preg_split('/\s+/', trim((string) $expected), flags: \PREG_SPLIT_NO_EMPTY) ?: [];
        sort($expectedNames);
        $this->assertSame($expectedNames, $names);
    }

    #[Then('the MCP tool count should be :count')]
    public function assertToolCount(int $count): void
    {
        $this->assertSame($count, \count($this->tools));
    }

    #[Then('the MCP tool :name should exist')]
    public function assertToolExists(string $name): void
    {
        $this->tool($name);
    }

    #[Then('the MCP tool :name should not exist')]
    public function assertToolAbsent(string $name): void
    {
        $this->assertSame(false, isset($this->tools[$name]));
    }

    #[Then('the MCP tool :name should contain JSON:')]
    public function assertToolContains(string $name, PyStringNode $expected): void
    {
        $this->assertContains($this->tool($name), $expected);
    }

    #[Then('the MCP tool :name at :pointer should equal JSON:')]
    public function assertToolValue(string $name, string $pointer, PyStringNode $expected): void
    {
        $this->assertJson($this->at($this->tool($name), $pointer), $this->decode($expected));
    }

    #[Then('the MCP tool :name should not include :pointer')]
    public function assertToolValueAbsent(string $name, string $pointer): void
    {
        $this->assertAbsent($this->tool($name), $pointer);
    }

    #[Then('the MCP HTTP status should be :status')]
    public function assertStatus(int $status): void
    {
        $this->assertSame($status, $this->response()->http->getStatusCode());
    }

    #[Then('the MCP tool should succeed')]
    public function assertSuccess(): void
    {
        $this->assertStatus(200);
        $result = $this->response()->result();
        if (false !== ($result->isError ?? false)) {
            throw new \RuntimeException('MCP tool failed: '.json_encode($result, \JSON_THROW_ON_ERROR));
        }
    }

    #[Then('the MCP tool should fail')]
    public function assertToolError(): void
    {
        $this->assertStatus(200);
        $this->assertSame(true, $this->response()->result()->isError ?? null);
    }

    #[Then('the MCP :source error code should be :code')]
    public function assertToolErrorCode(string $source, string $code): void
    {
        $this->assertSame($code, $this->at($this->payload($source), '/code'));
    }

    #[Then('the MCP JSON-RPC error code should be :code')]
    public function assertRpcError(int $code): void
    {
        $this->assertSame($code, $this->response()->message->error->code ?? null);
    }

    #[Then('the MCP :source should contain JSON:')]
    public function assertPayloadContains(string $source, PyStringNode $expected): void
    {
        $this->assertContains($this->payload($source), $expected);
    }

    #[Then('the MCP :source should equal JSON:')]
    #[Then('the MCP :source at :pointer should equal JSON:')]
    public function assertPayloadEquals(string $source, PyStringNode $expected, string $pointer = ''): void
    {
        $this->assertJson($this->at($this->payload($source), $pointer), $this->decode($expected));
    }

    #[Then('the MCP :source should not include :pointer')]
    public function assertPayloadAbsent(string $source, string $pointer): void
    {
        $this->assertAbsent($this->payload($source), $pointer);
    }

    #[Then('show current MCP response')]
    public function showResponse(): void
    {
        fwrite(\STDOUT, json_encode($this->response()->message, \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT).\PHP_EOL);
    }

    #[Then('the MCP :source list at :pointer should have :field in this order:')]
    public function assertListOrder(string $source, string $pointer, string $field, PyStringNode $expected): void
    {
        $list = $this->at($this->payload($source), $pointer);
        if (!\is_array($list)) {
            throw new \RuntimeException('Expected a JSON list at '.$pointer);
        }

        $actual = array_map(fn (mixed $entry): mixed => $this->at($entry, '/'.$field), $list);
        $this->assertJson($actual, $this->decode($expected));
    }

    #[Then('the MCP :source object at :pointer should have exactly these keys:')]
    public function assertKeys(string $source, string $pointer, PyStringNode $expected): void
    {
        $this->assertObjectKeys($this->at($this->payload($source), $pointer), $expected);
    }

    #[Then('the MCP tool :name object at :pointer should have exactly these keys:')]
    public function assertToolKeys(string $name, string $pointer, PyStringNode $expected): void
    {
        $this->assertObjectKeys($this->at($this->tool($name), $pointer), $expected);
    }

    private function assertObjectKeys(mixed $object, PyStringNode $expected): void
    {
        $keys = $this->decode($expected);
        if (!$object instanceof \stdClass || !\is_array($keys)) {
            throw new \RuntimeException('Expected a JSON object and a list of its keys.');
        }

        $actual = array_keys(get_object_vars($object));
        sort($actual);
        sort($keys);
        $this->assertSame($keys, $actual);
    }

    #[Then('the MCP structured content should equal the text JSON')]
    public function assertStructuredContentMatchesText(): void
    {
        $this->assertJson($this->payload('structured content'), $this->payload('text JSON'));
    }

    #[Then('I store the MCP :source at :pointer as :name')]
    public function storeValue(string $source, string $pointer, string $name): void
    {
        $this->values->set($name, $this->at($this->payload($source), $pointer));
    }

    #[Then('I store the entire MCP :source as :name')]
    public function storePayload(string $source, string $name): void
    {
        $this->values->set($name, $this->payload($source));
    }

    #[Then('the MCP resource at index :index should have MIME type :type')]
    public function assertResourceMimeType(int $index, string $type): void
    {
        $this->assertSame($type, $this->at($this->payload('raw response'), "/result/contents/$index/mimeType"));
    }

    #[Then('the MCP resource at index :index should decode to bytes starting with :prefix')]
    public function assertResourceBytes(int $index, string $prefix): void
    {
        $blob = $this->at($this->payload('raw response'), "/result/contents/$index/blob");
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

    private function tool(string $name): \stdClass
    {
        return $this->tools[$name] ?? throw new \RuntimeException('Missing MCP tool: '.$name);
    }

    private function payload(string $source): mixed
    {
        return match ($source) {
            'text JSON' => $this->response()->textJson(),
            'structured content' => $this->at($this->response()->result(), '/structuredContent'),
            'raw response' => $this->response()->message,
            default => throw new \InvalidArgumentException('Unknown MCP response source: '.$source),
        };
    }

    private function decode(PyStringNode $json): mixed
    {
        return $this->values->expand(json_decode((string) $json, false, flags: \JSON_THROW_ON_ERROR));
    }

    private function decodeObject(?PyStringNode $json): \stdClass
    {
        $value = null === $json ? new \stdClass() : $this->decode($json);

        return $value instanceof \stdClass ? $value : throw new \InvalidArgumentException('MCP arguments must be a JSON object.');
    }

    private function at(mixed $value, string $pointer): mixed
    {
        if ('' === $pointer) {
            return $value;
        }

        if (!str_starts_with($pointer, '/')) {
            throw new \InvalidArgumentException('Expected a JSON Pointer starting with /.');
        }

        foreach (explode('/', substr($pointer, 1)) as $token) {
            $key = str_replace(['~1', '~0'], ['/', '~'], $token);
            $fields = $value instanceof \stdClass ? get_object_vars($value) : $value;
            if (!\is_array($fields) || !\array_key_exists($key, $fields)) {
                throw new \OutOfBoundsException('Missing JSON Pointer: '.$pointer);
            }

            $value = $fields[$key];
        }

        return $value;
    }

    private function assertAbsent(mixed $value, string $pointer): void
    {
        try {
            $this->at($value, $pointer);
        } catch (\OutOfBoundsException) {
            return;
        }

        throw new \RuntimeException('Unexpected JSON Pointer: '.$pointer);
    }

    private function assertContains(mixed $actual, PyStringNode $expected): void
    {
        $needle = json_decode(json_encode($this->decode($expected), \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR);
        $haystack = json_decode(json_encode($actual, \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR);
        if (!\is_array($needle) || !\is_array($haystack) || !$this->comparator->compare($needle, $haystack)) {
            throw new \RuntimeException('The MCP JSON does not contain the expected value.');
        }
    }

    private function assertJson(mixed $actual, mixed $expected): void
    {
        $this->assertSame($this->canonicalJson($expected), $this->canonicalJson($actual));
    }

    private function canonicalJson(mixed $value): mixed
    {
        if ($value instanceof \stdClass) {
            $fields = get_object_vars($value);
            ksort($fields);

            return ['object', array_map($this->canonicalJson(...), $fields)];
        }

        return \is_array($value) ? ['array', array_map($this->canonicalJson(...), $value)] : $value;
    }

    private function assertSame(mixed $expected, mixed $actual): void
    {
        if ($expected !== $actual) {
            throw new \RuntimeException(\sprintf('Expected %s, got %s.', json_encode($expected), json_encode($actual)));
        }
    }
}
