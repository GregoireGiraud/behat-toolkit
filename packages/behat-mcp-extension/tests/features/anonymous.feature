Feature: HTTP authentication

  Scenario: Preserve an HTTP authentication error
    When I send the MCP request "tools/list"
    Then the MCP HTTP status should be 401
