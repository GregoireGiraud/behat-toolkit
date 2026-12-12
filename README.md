# Behat Toolkit

**Black-box functional testing for MCP servers with Behat and Gherkin**, plus in-process REST and MCP testing for Symfony applications.

Test a running MCP server written in Python, TypeScript, Go, PHP or any other language over Streamable HTTP. PHP and Behat are required on the test runner side only: the server does not need to use Symfony, run PHP or integrate a test-specific SDK.

```gherkin
Scenario: Add two numbers using an MCP tool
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

[Start testing an MCP server →](packages/behat-mcp-extension#quickstart)

## Testing Symfony applications

For Symfony projects, the toolkit adds an in-process transport and reusable contexts on top of Behat, FriendsOfBehat's Symfony extension and Imbo's Behat API extension. Exercise real application routes and security rules without starting an HTTP server, test REST and MCP in the same scenario, and share typed values between the two protocols.

The Symfony integration also provides test authentication and clock contexts, and optional REST and MCP scenario coverage reports for API Platform. Use DAMA Doctrine Test Bundle when you need database rollback between scenarios.

[Set up REST and MCP testing in Symfony →](packages/behat-symfony-testing)

## Packages

| Package | Use |
| --- | --- |
| [behat-mcp-extension](packages/behat-mcp-extension) | Black-box MCP testing over Streamable HTTP, with tool discovery, calls and JSON assertions. No server-side framework required. |
| [behat-symfony-testing](packages/behat-symfony-testing) | In-process REST testing and optional MCP integration with a Symfony kernel, plus API Platform coverage. |
| [behat-scenario-variables](packages/behat-scenario-variables) | Share typed values between steps in a scenario, independently of Behat and Symfony. |

Install only the package you need with Composer using the instructions in its README. All packages require PHP 8.5 or later in the PHP 8 series. The Symfony integration supports Symfony 8.1 and later in the Symfony 8 series. Its optional coverage commands target API Platform 5.0.

Report issues and send changes to this repository. GitHub package mirrors are generated for Packagist. See [the public API decision](docs/adr/0001-public-api.md) for what each package supports.

## Development

Docker Compose and Make are the default development entry points. Run `make build` to refresh the PHP and Composer image, then `make install`, `make lint`, `make test-lowest` and `make test-highest`. Use `PACKAGE=behat-mcp-extension` to select one package. The default PHP patch is 8.5.13; use `PHP_VERSION=8.6.0 make test-highest` to check PHP 8.6. Composer defaults to stable 2 and can be overridden with `COMPOSER_VERSION`. Each command runs in an ephemeral container and generated package resolutions are not committed. See [Contributing](CONTRIBUTING.md) for details.
