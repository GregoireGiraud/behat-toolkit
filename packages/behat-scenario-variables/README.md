# Behat scenario variables

```sh
composer require --dev ggiraud/behat-scenario-variables
```

This package requires PHP 8.5. Inject one `GGiraud\BehatScenario\ScenarioVariables` into the contexts that share data and give each scenario a fresh instance. `expand()` preserves the value's JSON type when a string is exactly a placeholder such as `%id%`. `expandPath()` encodes substitutions in URL paths and preserves existing escapes such as `%20`. A variable name starts with a letter or an underscore.

In the MCP context, for example:

```gherkin
Then I store the MCP "structured content" at "/id" as "created-id"
When I call the MCP tool "read" with:
  """json
  {"id": "%created-id%"}
  """
```

Contribute at [Behat Toolkit](https://github.com/GregoireGiraud/behat-toolkit).
