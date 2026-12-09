# Behat Symfony testing

Requires PHP 8.5, Symfony 8.1 or later in the Symfony 8 series, Behat 4.1 and FriendsOfBehat Symfony Extension 2.7.

```sh
composer require --dev ggiraud/behat-symfony-testing
```

Enable both bundles in the test environment:

```php
FriendsOfBehat\SymfonyExtension\Bundle\FriendsOfBehatSymfonyExtensionBundle::class => ['test' => true],
GGiraud\BehatSymfony\BehatSymfonyTestingBundle::class => ['test' => true],
```

Enable `framework.test`. Register FriendsOfBehat's `SymfonyExtension` and Imbo's `BehatApiExtension` in the Behat profile. Add `AuthenticationContext` and `RestContext` to the REST suite:

```gherkin
Given I am unauthenticated
When I request "/health"
Then the response code is 200
```

`KernelHttpClient` sends PSR-18 requests through BrowserKit in the Behat process. To simulate an authenticated user, register `TestHeaderAuthenticator` on a **test-only firewall** with a user provider. Use `I log in as "tester@example.test"`, with optional `with all scopes`, `with scopes "read write"` or `without scopes`. An explicit Authorization header takes precedence.

The bundle defaults to `application/ld+json` for JSON and `application/merge-patch+json` for PATCH. Configure `json_content_type`, `patch_content_type`, `authentication_header` and `require_authentication_selection` under `behat_symfony_testing`.

For MCP, install `ggiraud/behat-mcp-extension`, set `behat_symfony_testing.mcp_endpoint` and add `McpContext` and optionally `McpDiscoveryContext` to the suite. REST and MCP share the client and scenario variables. The [standalone test profile](tests/scenarios/behat.php) also shows how to use DAMA for database rollback.

## Coverage reports

With API Platform 5.0, register `GGiraud\BehatSymfony\Command\ApiPlatformMcpCoverageCommand` (with the MCP loader) or `ApiPlatformRestCoverageCommand` (with the OpenAPI and metadata services) as an autowired and autoconfigured test service. The commands require the matching API Platform components from the host application.

- `ops:mcp:coverage` reads the MCP registry and defaults to `tests/Behat/Mcp`.
- `ops:api:coverage` reads the OpenAPI document and defaults to `tests/Behat/Http`.

Use `--features` to select a path and `--export-inventory` / `--inventory` to work from a captured inventory. Reports support table, JSON and JUnit. Use `--no-timestamp` for deterministic reports and `--no-fail` for an informational result. The MCP command also accepts `--json-report` as an alias for `--json`.

Contribute at [Behat Toolkit](https://github.com/GregoireGiraud/behat-toolkit).
