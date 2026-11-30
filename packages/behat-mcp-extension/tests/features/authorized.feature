Feature: Drive an autonomous MCP server

  Scenario: Discover tools across two pages
    When I list the MCP tools
    Then the MCP tool count should be 2
    And the MCP tools should be exactly:
      """
      create read
      """
    And the MCP tool "read" should contain JSON:
      """
      {"description":"@regExp(/Read a value/)"}
      """

  Scenario: Call twice in one session and preserve JSON types in an SSE response
    When I call the MCP tool "create"
    Then the MCP tool should succeed
    And I store the MCP "structured content" at "/id" as "id"
    And I store the MCP "structured content" at "/enabled" as "enabled"
    When I call the MCP tool "read" with:
      """
      {"id":"%id%","enabled":"%enabled%"}
      """
    Then the MCP tool should succeed
    And the MCP "text JSON" should equal JSON:
      """
      {"id":42,"enabled":false}
      """
    And the MCP "raw response" should not include "/result/structuredContent"

  Scenario: Report a JSON-RPC error separately from a tool error
    When I send the MCP request "unknown"
    Then the MCP HTTP status should be 200
    And the MCP JSON-RPC error code should be -32601
    When I call the MCP tool "fail"
    Then the MCP tool should fail
    And the MCP "text JSON" error code should be "fixture/rejected"

  Scenario: Retrieve binary resource content
    When I read the MCP resource "fixture://example"
    Then the MCP resource at index 0 should have MIME type "application/pdf"
    And the MCP resource at index 0 should decode to bytes starting with "%PDF-"
