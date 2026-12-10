# Behat Symfony testing

**In-process functional testing of REST APIs and MCP tools with Behat, Gherkin and the Symfony kernel.**

Build on FriendsOfBehat's Symfony extension and Imbo's Behat API extension to test real application routes, controllers, security rules and business logic without starting an HTTP server. REST works on its own; add MCP when your application exposes an MCP endpoint.

- Reuse Imbo's HTTP and JSON assertion steps through `RestContext`.
- Test REST and MCP in the same scenario, sharing authentication selection and typed scenario variables.
- Select a test actor and control time with reusable contexts.
- Integrate with DAMA Doctrine Test Bundle for database rollback, and optionally report REST and MCP scenario coverage for API Platform.

If you only want to test a running MCP server over the network, regardless of its implementation language, use the standalone [behat-mcp-extension](https://github.com/GregoireGiraud/behat-toolkit/tree/main/packages/behat-mcp-extension) instead. It does not require Symfony.

## Quickstart: REST

Requires PHP 8.5 or later in the PHP 8 series, Symfony 8.1 or later in the Symfony 8 series, Behat 4.1 and FriendsOfBehat Symfony Extension 2.7 (or compatible versions).

```sh
composer require --dev ggiraud/behat-symfony-testing
```

Enable both bundles in the test environment in `config/bundles.php`:

```php
FriendsOfBehat\SymfonyExtension\Bundle\FriendsOfBehatSymfonyExtensionBundle::class => ['test' => true],
GGiraud\BehatSymfony\BehatSymfonyTestingBundle::class => ['test' => true],
```

Enable the Symfony test client in `config/packages/test/framework.yaml`:

```yaml
framework:
    test: true
```

Create or adapt `behat.php` at the project root:

```php
<?php

declare(strict_types=1);

use App\Kernel;
use Behat\Config\Config;
use Behat\Config\Extension;
use Behat\Config\Profile;
use Behat\Config\Suite;
use FriendsOfBehat\SymfonyExtension\ServiceContainer\SymfonyExtension;
use GGiraud\BehatSymfony\AuthenticationContext;
use GGiraud\BehatSymfony\RestContext;
use Imbo\BehatApiExtension\ServiceContainer\BehatApiExtension;

return new Config()->withProfile(
    new Profile('default')
        ->withExtension(new Extension(SymfonyExtension::class, [
            'kernel' => ['class' => Kernel::class, 'environment' => 'test'],
        ]))
        ->withExtension(new Extension(BehatApiExtension::class, [
            'apiClient' => ['base_uri' => 'http://localhost'],
        ]))
        ->withSuite(new Suite('api')
            ->withPaths(__DIR__.'/features')
            ->withContexts(AuthenticationContext::class, RestContext::class)),
);
```

Adjust the kernel class for your application. `KernelHttpClient` sends PSR-18 requests through BrowserKit in the Behat process; the example base URI does not require a listening web server.

Save a feature under `features/`, adapting the route to your application:

```gherkin
Feature: Application health

  Scenario: Check public health
    Given I am unauthenticated
    When I request "/health"
    Then the response code is 200
```

```sh
APP_ENV=test vendor/bin/behat
```

## Add MCP testing

Install the MCP package:

```sh
composer require --dev ggiraud/behat-mcp-extension
```

Configure the endpoint in `config/packages/test/behat_symfony_testing.yaml`:

```yaml
behat_symfony_testing:
    mcp_endpoint: 'http://localhost/mcp'
```

Use your application's actual MCP route. Add `GGiraud\BehatMcp\McpContext::class` and, for tool discovery, `GGiraud\BehatMcp\McpDiscoveryContext::class` to the suite's `withContexts()` call. The bundle configures the MCP client with the same in-process transport as REST; its default protocol is MCP `2026-07-28`.

Both protocols can participate in one functional workflow. For an application exposing a REST endpoint to create markers and an MCP tool to read them:

```gherkin
Scenario: Read through MCP what was created through REST
  Given I log in as "tester@example.test"
  And the request body is:
    """json
    {"label": "REST marker"}
    """
  When I request "/markers" using HTTP "POST"
  Then the response code is 201
  And I save the response property "id" as "marker-id"
  When I call the MCP tool "read_marker" with:
    """json
    {"id": "%marker-id%"}
    """
  Then the MCP tool should succeed
  And the MCP "structured content" should contain JSON:
    """json
    {"label": "REST marker"}
    """
```

Adapt the endpoints and fixtures to your own application. The authenticated example assumes the test authentication setup below. The package's [scenario test profile](tests/scenarios/behat.php) and [lifecycle feature](tests/scenarios/lifecycle.feature) also demonstrate shared state and DAMA database rollback.

## Authentication, clock and configuration

By default, select an actor before requests: `I am unauthenticated` or `I log in as "tester@example.test"`.

To simulate an authenticated user, register `TestHeaderAuthenticator` on a **test-only firewall** with a user provider (or supply your own test authenticator). Actor selection can include `with all scopes`, `with scopes "read write"` or `without scopes`. The built-in authenticator resolves the user from a test header; scope enforcement is the responsibility of your application's authorization logic. An explicit Authorization header takes precedence.

Never enable the test header authenticator in production. Test authentication is useful for exercising application authorization; it is not a replacement for tests of the real OAuth or login flow.

Add `GGiraud\BehatSymfony\ClockContext::class` to use `Given the date is set to "2026-01-01"` (or specify a timezone). The Symfony clock is restored after the scenario.

Configure these keys under `behat_symfony_testing`:

| Key | Default |
| --- | --- |
| `json_content_type` | `application/ld+json` |
| `patch_content_type` | `application/merge-patch+json` |
| `authentication_header` | `X-Email` |
| `require_authentication_selection` | `true` |
| `mcp_endpoint` | `null` (MCP integration disabled) |

The bundle does not automatically prepare the test database or load application fixtures. Configure your test lifecycle and, if using Doctrine, your preferred isolation strategy. The [scenario test profile](tests/scenarios/behat.php) shows how to register DAMA's Behat extension.

In-process requests exercise application behavior but do not verify the deployed network, reverse proxy or TLS. Use black-box testing against a deployed endpoint when those boundaries matter.

## Coverage reports

With API Platform 5.0, register `GGiraud\BehatSymfony\Command\ApiPlatformMcpCoverageCommand` (with the MCP loader) or `ApiPlatformRestCoverageCommand` (with the OpenAPI and metadata services) as an autowired and autoconfigured test service. The commands require the matching API Platform components from the host application.

- `ops:mcp:coverage` reads the MCP registry and defaults to `tests/Behat/Mcp`.
- `ops:api:coverage` reads the OpenAPI document and defaults to `tests/Behat/Http`.

Use `--features` to select a path and `--export-inventory` / `--inventory` to work from a captured inventory. Reports support table, JSON and JUnit. Use `--no-timestamp` for deterministic reports and `--no-fail` for an informational result. The MCP command also accepts `--json-report` as an alias for `--json`.

These commands report whether exposed operations or tools are referenced by scenarios. They do not measure code coverage or prove that scenarios have run successfully.

Contribute at [Behat Toolkit](https://github.com/GregoireGiraud/behat-toolkit).
