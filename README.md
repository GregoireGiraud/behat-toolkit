# Behat Toolkit

Behat contexts for testing MCP servers and Symfony applications.

| Package | Use |
| --- | --- |
| [behat-scenario-variables](packages/behat-scenario-variables) | Share typed values between steps in a scenario. |
| [behat-mcp-extension](packages/behat-mcp-extension) | Test MCP servers over Streamable HTTP with a PSR-18 client. |
| [behat-symfony-testing](packages/behat-symfony-testing) | Test REST and optionally MCP in a Symfony kernel and report scenario coverage. |

Install the package you need with Composer using the instructions in its README. All packages require PHP 8.5 or later in the PHP 8 series. The Symfony integration supports Symfony 8.1 and later in the Symfony 8 series. Its optional coverage commands target API Platform 5.0.

Report issues and send changes to this repository. GitHub package mirrors are generated for Packagist. See [the public API decision](docs/adr/0001-public-api.md) for what each package supports.

## Development

Docker Compose and Make are the default development entry points. Run `make build` to refresh the PHP and Composer image, then `make install`, `make lint`, `make test-lowest` and `make test-highest`. Use `PACKAGE=behat-mcp-extension` to select one package. The default PHP patch is 8.5.13; use `PHP_VERSION=8.6.0 make test-highest` to check PHP 8.6. Composer defaults to stable 2 and can be overridden with `COMPOSER_VERSION`. Each command runs in an ephemeral container and generated package resolutions are not committed. See [Contributing](CONTRIBUTING.md) for details.
