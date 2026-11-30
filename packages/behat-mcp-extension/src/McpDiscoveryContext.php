<?php

declare(strict_types=1);

namespace Ggiraud\BehatMcp;

use Behat\Gherkin\Node\PyStringNode;
use Behat\Gherkin\Node\TableNode;
use Behat\Hook\AfterScenario;
use Behat\Step\Then;
use Behat\Step\When;
use Imbo\BehatApiExtension\ArrayContainsComparator;
use Imbo\BehatApiExtension\Context\ArrayContainsComparatorAwareContext;

final class McpDiscoveryContext implements ArrayContainsComparatorAwareContext
{
    /** @var array<string, \stdClass> */
    private array $tools = [];
    private ArrayContainsComparator $comparator;

    public function __construct(private readonly McpClient $client)
    {
        $this->comparator = new ArrayContainsComparator();
    }

    #[\Override]
    public function setArrayContainsComparator(ArrayContainsComparator $comparator): static
    {
        $this->comparator = $comparator;

        return $this;
    }

    #[AfterScenario]
    public function resetDiscovery(): void
    {
        $this->tools = [];
        $this->client->close();
    }

    #[When('I list the MCP tools')]
    public function listTools(): void
    {
        $this->tools = [];
        $cursors = [];
        $params = new \stdClass();
        while (true) {
            $result = $this->client->request('tools/list', $params)->result();
            if (!\is_array($result->tools ?? null)) {
                throw new \RuntimeException('Expected a list of MCP tools.');
            }

            foreach ($result->tools as $tool) {
                if (!$tool instanceof \stdClass || !\is_string($tool->name ?? null) || !preg_match('/^[A-Za-z0-9_.-]{1,128}$/D', $tool->name)) {
                    throw new \RuntimeException('Invalid MCP tool name: '.json_encode($tool));
                }
                if (isset($this->tools[':'.$tool->name])) {
                    throw new \RuntimeException('Duplicate MCP tool: '.$tool->name);
                }

                $this->client->assertUsableTool($tool->name);
                $this->tools[':'.$tool->name] = $tool;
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
    public function assertToolNames(TableNode $expected): void
    {
        $names = array_map(static fn (\stdClass $tool): string => $tool->name, array_values($this->tools));
        sort($names);
        $expectedNames = array_column($expected->getRows(), 0);
        sort($expectedNames);
        JsonAssertions::same($expectedNames, $names);
    }

    #[Then('the MCP tool count should be :count')]
    public function assertToolCount(int $count): void
    {
        JsonAssertions::same($count, \count($this->tools));
    }

    #[Then('the MCP tool :name should exist')]
    public function assertToolExists(string $name): void
    {
        $this->tool($name);
    }

    #[Then('the MCP tool :name should not exist')]
    public function assertToolAbsent(string $name): void
    {
        JsonAssertions::same(false, isset($this->tools[':'.$name]));
    }

    #[Then('the MCP tool :name should contain JSON:')]
    public function assertToolContains(string $name, PyStringNode $expected): void
    {
        JsonAssertions::contains($this->tool($name), $this->decode($expected), $this->comparator);
    }

    #[Then('the MCP tool :name at :pointer should equal JSON:')]
    public function assertToolValue(string $name, string $pointer, PyStringNode $expected): void
    {
        JsonAssertions::equal(JsonAssertions::at($this->tool($name), $pointer), $this->decode($expected));
    }

    #[Then('the MCP tool :name should not include :pointer')]
    public function assertToolValueAbsent(string $name, string $pointer): void
    {
        JsonAssertions::absent($this->tool($name), $pointer);
    }

    #[Then('the MCP tool :name object at :pointer should have exactly these keys:')]
    public function assertToolKeys(string $name, string $pointer, PyStringNode $expected): void
    {
        JsonAssertions::objectKeys(JsonAssertions::at($this->tool($name), $pointer), $this->decode($expected));
    }

    #[Then('all MCP tools should have a title and a description')]
    public function assertToolDocumentation(): void
    {
        foreach ($this->tools as $tool) {
            foreach (['title', 'description'] as $field) {
                if (!\is_string($tool->{$field} ?? null) || '' === trim($tool->{$field})) {
                    throw new \RuntimeException('Missing '.$field.' for MCP tool '.$tool->name);
                }
            }
        }
    }

    #[Then('the MCP tool :name at :pointer should contain exactly these values:')]
    public function assertToolSet(string $name, string $pointer, PyStringNode $expected): void
    {
        $actual = JsonAssertions::at($this->tool($name), $pointer);
        $values = $this->decode($expected);
        if (!\is_array($actual) || !\is_array($values)) {
            throw new \RuntimeException('Expected two JSON lists at '.$pointer);
        }

        sort($actual);
        sort($values);
        JsonAssertions::equal($actual, $values);
    }

    private function decode(PyStringNode $json): mixed
    {
        return json_decode((string) $json, false, flags: \JSON_THROW_ON_ERROR);
    }

    private function tool(string $name): \stdClass
    {
        return $this->tools[':'.$name] ?? throw new \RuntimeException('Missing MCP tool: '.$name);
    }
}
