# Public package boundaries

Scenario variables are independent of Behat and Symfony. The MCP context and its PSR-18 client can run without a Symfony application. The Symfony bundle enables MCP only when an endpoint is configured.

The extension points are:

- `GGiraud\BehatScenario\ScenarioVariables`, including typed JSON and path expansion.
- `GGiraud\BehatMcp\McpClient`, `McpResponse`, `McpInitializationException`, `McpContext` and `McpDiscoveryContext`, with the documented steps.
- `GGiraud\BehatSymfony\BehatSymfonyTestingBundle`, its configuration keys, `KernelHttpClient`, `AuthenticationContext`, `ClockContext`, `RestContext`, `FormRequest` and `TestHeaderAuthenticator`.
- The two opt-in API Platform command services and their command names, options, report formats and exit codes. A complete report exits with 0. Uncovered items exit with 1 unless `--no-fail` is set. Invalid inputs exit with 2.

Types marked `@internal` support those entry points and can change. Releases use SemVer in the 0.x series. Starting with 1.0, breaking changes require a major release and migration instructions in `UPGRADE.md`.
