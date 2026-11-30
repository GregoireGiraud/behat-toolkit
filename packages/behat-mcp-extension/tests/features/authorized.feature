Feature: Drive an autonomous MCP server

  Scenario: Discover tools across two pages and call a tool in one scenario
    When I list the MCP tools
    Then the MCP tool count should be 2
    And the MCP tools should be exactly:
      | create |
      | read   |
    And the MCP tool "read" should contain JSON:
    """json
    {
        "description": "@regExp(/Read a value/)"
    }
    """
    When I call the MCP tool "create"
    Then the MCP tool should succeed with 42 at "/id" in "structured content"

  Scenario: Call two tools and mirror the discovered header while preserving JSON types in an SSE response
    When I list the MCP tools
    When I call the MCP tool "create"
    Then the MCP tool should succeed with false at "/enabled" in "structured content"
    And I store the MCP "structured content" at "/id" as "id"
    And I store the MCP "structured content" at "/enabled" as "enabled"
    When I call the MCP tool "read" with:
    """json
    {
        "id": "%id%",
        "enabled": "%enabled%"
    }
    """
    Then the MCP tool should succeed
    And the MCP "text JSON" should equal JSON:
    """json
    {
        "id": 42,
        "enabled": false
    }
    """
    And the MCP "raw response" should not include "/result/structuredContent"

  Scenario: Report a JSON-RPC error separately from a tool error
    When I send the MCP request "unknown"
    Then the MCP HTTP status should be 404
    And the MCP JSON-RPC error code should be -32601
    When I call the MCP tool "requires_argument"
    Then the MCP request should be rejected as invalid parameters
    When I call the MCP tool "fail_structured"
    Then the MCP tool should fail with error code "fixture/rejected"
    When I call the MCP tool "fail"
    Then the MCP tool should fail with error code "fixture/rejected" in "text JSON"

  Scenario: Retrieve binary resource content
    When I read the MCP resource "fixture://example"
    Then the MCP resource at index 0 should have MIME type "application/pdf"
    And the MCP resource at index 0 should decode to bytes starting with "%PDF-"
