# Behat MCP extension

**Black-box functional testing for MCP servers using Behat and Gherkin, regardless of the server's implementation language or framework.**

Test a running MCP server over Streamable HTTP from an independent PHP test project. The server may be written in Python, TypeScript, Go, PHP or any other language. No Symfony application, PHP server SDK or server-side test integration is required.

```gherkin
Feature: Calculator MCP server

  Scenario: Add two numbers
    When I list the MCP tools
    Then the MCP tool "add" should exist
    When I call the MCP tool "add" with:
      """json
      {"a": 2, "b": 3}
      """
    Then the MCP tool should succeed
    And the MCP "structured content" should equal JSON:
      """json
      {"result": 5}
      """
```

Use the same vocabulary to test tool discovery and schemas, successful calls, error responses, resource reads and multi-step workflows.

## Quickstart

You need PHP 8.5 or later in the PHP 8 series, Composer and a running MCP server reachable over HTTP(S). The package installs Behat 4.1 and Imbo's Behat API extension 7 (or compatible versions). All PHP dependencies live on the test runner side.

### 1. Create a test project

```sh
mkdir mcp-tests
cd mcp-tests
composer require --dev ggiraud/behat-mcp-extension guzzlehttp/guzzle:^8.0
mkdir features
```

Guzzle is the PSR-18 HTTP client used in this example. You can supply another PSR-18 implementation to `McpClient`.

### 2. Configure Behat

Create `behat.php` in the project root:

```php
<?php

declare(strict_types=1);

use Behat\Config\Config;
use Behat\Config\Extension;
use Behat\Config\Profile;
use Behat\Config\Suite;
use GGiraud\BehatMcp\McpClient;
use GGiraud\BehatMcp\McpContext;
use GGiraud\BehatMcp\McpDiscoveryContext;
use GuzzleHttp\Client;
use Imbo\BehatApiExtension\ServiceContainer\BehatApiExtension;

$endpoint = getenv('MCP_ENDPOINT') ?: throw new RuntimeException('Set MCP_ENDPOINT.');
$token = getenv('MCP_TOKEN');
$headers = false !== $token && '' !== $token
    ? ['Authorization' => 'Bearer '.$token]
    : [];

$client = new McpClient(
    new Client(['timeout' => 10, 'stream' => true]),
    $endpoint,
    headers: $headers,
    protocolVersion: getenv('MCP_PROTOCOL_VERSION') ?: '2026-07-28',
);

return new Config()->withProfile(
    new Profile('default')
        ->withExtension(new Extension(BehatApiExtension::class, [
            'apiClient' => ['base_uri' => $endpoint],
        ]))
        ->withSuite(new Suite('mcp')
            ->withPaths(__DIR__.'/features')
            ->addContext(McpContext::class, ['client' => $client])
            ->addContext(McpDiscoveryContext::class, ['client' => $client])),
);
```

Register Imbo's extension for its JSON matchers. Share one `McpClient` between both contexts so that discovery and calls use the same tool catalog and session.

### 3. Add a feature and run it

Save the calculator feature above as `features/calculator.feature`. It assumes the server exposes an `add` tool with numeric arguments `a` and `b` and returns structured content containing `result`. Adapt the feature to your server's actual contract.

```sh
MCP_ENDPOINT=https://mcp.example.test/mcp vendor/bin/behat
```

The URL is illustrative: replace it with your server's endpoint. Set `MCP_TOKEN` in the environment (for example through your CI secret store) if the server requires a bearer token. Set `MCP_PROTOCOL_VERSION=2025-11-25` for a server using that protocol version instead of the default.

The runner sends real MCP requests to the configured endpoint. It does not start the server, provision its database or roll back remote writes. Use a dedicated test environment and manage test data and cleanup as required by your server.

## Transport, protocol and authentication

- **Transport:** MCP Streamable HTTP over HTTP(S), including JSON responses and SSE responses to POST requests. SSE response support does not imply support for the legacy HTTP+SSE transport, a separate GET event stream or native stdio.
- **Protocol:** the default is MCP `2026-07-28`, using stateless requests. For session-based servers, select `2025-11-25` using the `protocolVersion` constructor argument (or the environment variable in the quickstart). Initialization is automatic before the first request with the session-based protocol. The client expects the selected protocol version and does not fall back automatically.
- **Sessions:** the client sends the session ID returned by the server, if any, on subsequent requests and attempts to terminate the session at the end of the scenario. The explicit `I initialize the MCP session` step is available for session-based protocol tests; use `server/discover` with the modern protocol.
- **Authentication:** pass common request headers through the `headers` constructor argument, including an existing bearer token or API key. Interactive OAuth authorization and token acquisition or refresh are not provided; obtain tokens separately.
- **Tool headers:** run `I list the MCP tools` before using a tool that declares `x-mcp-header` arguments.

## Multi-step workflows

Store values from a tool result and reuse them in later calls without writing custom PHP steps:

```gherkin
When I call the MCP tool "create" with:
  """json
  {"title": "Fixture"}
  """
Then the MCP tool should succeed
And I store the MCP "structured content" at "/id" as "created-id"
When I call the MCP tool "read" with:
  """json
  {"id": "%created-id%"}
  """
Then the MCP "structured content" should contain JSON:
  """json
  {"id": "%created-id%", "title": "Fixture"}
  """
```

Assertions support structured content, JSON in text content, and the raw response. Use JSON Pointer to extract values. `contains JSON` uses Imbo's partial comparison. `equal JSON` distinguishes objects and arrays and checks array order. Scenario variables preserve JSON types when a placeholder represents an entire value.

## Symfony integration

If the application under test uses Symfony, [behat-symfony-testing](https://github.com/GregoireGiraud/behat-toolkit/tree/main/packages/behat-symfony-testing) supplies an in-process transport and shared REST/MCP contexts, so you can also test through the Symfony kernel without a running HTTP server. This integration is optional and is not required for black-box MCP testing.

Contribute at [Behat Toolkit](https://github.com/GregoireGiraud/behat-toolkit).
