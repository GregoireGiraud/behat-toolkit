Feature: HTTP authentication

  Scenario: Preserve an HTTP authentication error
    When I initialize the MCP session
    Then the MCP HTTP status should be 401
