# Behat MCP extension

Install on PHP 8.5 with Behat 4.1 and Imbo's Behat API extension 7.

```sh
composer require --dev ggiraud/behat-mcp-extension guzzlehttp/guzzle
```

Register Imbo's `BehatApiExtension` for JSON matchers. Share one `McpClient` between both contexts. Guzzle is the PSR-18 transport in this example.

```php
use Behat\Config\Suite;
use GGiraud\BehatMcp\McpClient;
use GGiraud\BehatMcp\McpContext;
use GGiraud\BehatMcp\McpDiscoveryContext;
use GuzzleHttp\Client;

$client = new McpClient(new Client(['timeout' => 10, 'stream' => true]), 'http://localhost/mcp');
$suite = new Suite('mcp')
    ->withPaths(__DIR__.'/features')
    ->addContext(McpContext::class, ['client' => $client])
    ->addContext(McpDiscoveryContext::class, ['client' => $client]);
```

Use `headers` for common request headers. Run `I list the MCP tools` before using a tool that declares `x-mcp-header` arguments.

The client defaults to MCP `2026-07-28`. Set `protocolVersion: '2025-11-25'` for session-based servers. For session-based servers, the first request initializes the session. A failed initialization throws `McpInitializationException`. The `I initialize the MCP session` step exposes the initialization response directly.

```gherkin
When I call the MCP tool "create" with:
"""json
{
    "title": "Fixture"
}
"""
Then the MCP tool should succeed
And I store the MCP "structured content" at "/id" as "created-id"
When I call the MCP tool "read" with:
"""json
{
    "id": "%created-id%"
}
"""
Then the MCP "structured content" should contain JSON:
"""json
{
    "id": "%created-id%",
    "title": "Fixture"
}
"""
```

Assertions support structured content, JSON in text content, and the raw response. Use JSON Pointer to extract values. `contains JSON` uses Imbo's partial comparison. `equal JSON` distinguishes objects and arrays and checks array order.

Contribute at [Behat Toolkit](https://github.com/GregoireGiraud/behat-toolkit).
