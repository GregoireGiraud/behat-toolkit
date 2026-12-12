# Behat Toolkit

Make package changes here. GitHub Actions publishes the three Packagist mirrors from `packages/` through a subtree split.

| Package directory | Responsibility |
| --- | --- |
| `packages/behat-scenario-variables` | Typed values and substitutions within a scenario. Keep it independent of Behat and Symfony. |
| `packages/behat-mcp-extension` | Behat steps and a PSR-18 client for MCP Streamable HTTP. Keep the extension usable without Symfony. |
| `packages/behat-symfony-testing` | Symfony kernel integration for REST and optional MCP, plus opt-in API Platform coverage. |

## Verify your change

From the repository root, run `make install`, then the grouped quality and compatibility checks. Select a package with `PACKAGE`; include consumers when changing a shared contract.

```sh
make lint PACKAGE=behat-mcp-extension
make test-lowest PACKAGE=behat-mcp-extension
make test-highest PACKAGE=behat-mcp-extension
PHP_VERSION=8.6.0 make test-highest PACKAGE=behat-mcp-extension
```

Docker Compose uses an ephemeral PHP CLI service. Refresh it with `make build`; PHP patches and the Composer tag are configurable. CI uses the same Makefile through `make no-docker` inside the prepared runtime. The compatibility matrix includes both resolutions on PHP 8.5 and 8.6.

Follow the existing PHP style and typing. Cover behavior changes through the affected public entry point and keep tests with their package. The check script installs unpublished siblings from the working tree and runs the checks selected for that package. The Symfony smoke check needs PDO SQLite.

## Check the contract

- For public API, `@internal` types or compatibility, read the [public API ADR](docs/adr/0001-public-api.md).
- For dependency changes, update the owning manifest and check the minimum and maximum versions. Review the dependency audit and license checks.
- For issues and PRs, use [CONTRIBUTING.md](CONTRIBUTING.md). For release or split changes, read the [maintainer guide](docs/maintainers.md).
- Report vulnerabilities through [SECURITY.md](SECURITY.md). Keep credentials and private data out of issues, tests and commits.
