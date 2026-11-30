Feature: SQLite isolation through the Symfony Behat extension

  Scenario: Share variables and writes between Imbo and MCP during a scenario
    Given I log in as "marker@example.test"
    And the request body is:
    """json
    {
        "label": "REST marker"
    }
    """
    When I request "/markers" using HTTP "POST"
    Then the response code is 201
    And the response body contains JSON:
    """json
    { "actor": "marker@example.test", "contentType": "application/ld+json" }
    """
    And I save the response property "id" as "restId"
    When I call the MCP tool "read_marker" with:
    """json
    {
        "id": "%restId%"
    }
    """
    Then the MCP tool should succeed with "marker@example.test" at "/actor" in "structured content"
    And the MCP "structured content" should contain JSON:
    """json
    {
        "label": "REST marker"
    }
    """
    When I call the MCP tool "write_marker" with:
    """json
    {
        "label": "MCP marker"
    }
    """
    Then the MCP tool should succeed
    And I store the MCP "structured content" at "/id" as "mcpId"
    When I request "/markers/%mcpId%"
    Then the response code is 200
    And the response body contains JSON:
    """json
    {
        "label": "MCP marker"
    }
    """
    When I request "/inspect" using HTTP "PATCH"
    Then the response body contains JSON:
    """json
    { "contentType": "application/merge-patch+json" }
    """
    Given the "Content-Type" request header is "application/json"
    When I request "/inspect" using HTTP "PATCH"
    Then the response body contains JSON:
    """json
    { "contentType": "application/json" }
    """

  Scenario: The next scenario starts with an empty database and fresh scenario state
    Then the kernel transport should require selecting an actor
    And the scenario variable "restId" should be unknown
    And the scenario variable "mcpId" should be unknown
    Given I am unauthenticated
    When I request "/markers"
    Then the response code is 200
    And the response body contains JSON:
    """json
    []
    """
    When I call the MCP tool "count_markers"
    Then the MCP tool should succeed with 0 at "/count" in "structured content"
    And the MCP "structured content" should contain JSON:
    """json
    { "actor": null }
    """
