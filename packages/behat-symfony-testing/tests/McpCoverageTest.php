<?php

declare(strict_types=1);

use Behat\Gherkin\GherkinCompatibilityMode;
use Behat\Gherkin\Keywords\CachedArrayKeywords;
use Behat\Gherkin\Lexer;
use Behat\Gherkin\Node\FeatureNode;
use Behat\Gherkin\Parser;
use Ggiraud\BehatSymfony\Coverage\FeatureScenarios;
use Ggiraud\BehatSymfony\Coverage\Mcp\CoverageReport;
use Ggiraud\BehatSymfony\Coverage\Mcp\FeatureCalls;
use PHPUnit\Framework\TestCase;

final class McpCoverageTest extends TestCase
{
    public function testOutlineExamplesKeepBackgroundTagsAndAssertionsWithTheirOperation(): void
    {
        $parser = new Parser(new Lexer(CachedArrayKeywords::withDefaultKeywords()), GherkinCompatibilityMode::GHERKIN_42);
        $feature = $parser->parse(<<<'GHERKIN'
            @feature
            Feature: Catalogue

              Background:
                Given I list the MCP tools
                Then the MCP tool count should be 3

              @rule
              Rule: Lookups

                @process
                Scenario Outline: Query <tool>
                  When I call the MCP tool '<tool>' with:
                  """json
                  { "iri": "%createdIri%", "<property>": true }
                  """
                  Then the MCP tool should fail with error code "<code>" in "structured content"
                  And the MCP "structured content" should contain JSON:
                  """json
                  { "field": "<property>" }
                  """
                  When I send the MCP request 'tools/call' with:
                  """json
                  { "name": "unknown", "arguments": {} }
                  """
                  Then the MCP request should be rejected as invalid parameters
                  And the MCP 'raw response' should contain JSON:
                  """json
                  { "error": { "data": { "validation_errors": [{ "pointer": "/test" }] } } }
                  """
                  When I read the MCP resource "%resource%"
                  Then the MCP HTTP status should be 200

                  @violation
                  Examples:
                    | tool  | property | code    |
                    | first | filter   | failed  |
                    | first | extra    | invalid |

                Scenario: Call without asserting
                  When I call the MCP tool "second"
            GHERKIN);
        $this->assertInstanceOf(FeatureNode::class, $feature);
        $schema = (object) ['properties' => (object) ['iri' => new stdClass(), 'filter' => new stdClass()], 'required' => ['iri']];
        $inventory = array_map(static fn (string $name): stdClass => (object) ['name' => $name, 'inputSchema' => $schema], ['second', 'absent', 'first']);
        $scenarios = new FeatureScenarios()->extract($feature, 'mcp.feature');
        $report = new CoverageReport()->build($inventory, new FeatureCalls()->extract($scenarios));

        $this->assertSame(['absent'], $report['missing']);
        $this->assertSame(['first', 'second'], array_values(array_diff(array_keys($report['tools']), $report['missing'])));
        $this->assertSame(0, $report['tools']['second']['assertedCalls']);
        $this->assertCount(2, $report['tools']['first']['calls']);
        $this->assertSame(4, $report['tools']['first']['assertions']);
        $this->assertSame(['success' => 0, 'isError' => 2, 'jsonRpcError' => 0], $report['tools']['first']['outcomes']);
        $this->assertSame(['failed', 'invalid'], $report['tools']['first']['codes']);
        $this->assertSame(['extra', 'filter'], $report['tools']['first']['fields']);
        $this->assertSame(['iri' => 2], $report['tools']['first']['required']);
        $this->assertSame(['filter' => 1], $report['tools']['first']['optional']);
        $this->assertSame(['extra' => 1], $report['tools']['first']['undeclared']);
        $this->assertSame(['@feature', '@process', '@rule', '@violation'], $report['tools']['first']['calls'][0]->tags);
        $this->assertNotSame($report['tools']['first']['calls'][0]->example, $report['tools']['first']['calls'][1]->example);
        $this->assertCount(2, $report['unmatched']);
        $this->assertSame('unknown', $report['unmatched'][0]->tool);
        $this->assertSame(['/test'], $report['unmatched'][0]->fields);
        $this->assertSame([-32602], $report['unmatched'][0]->rpcCodes);
        $this->assertCount(2, $report['otherOperations']['resources/read']);
        $this->assertCount(3, $report['otherOperations']['tools/list']);
    }
}
