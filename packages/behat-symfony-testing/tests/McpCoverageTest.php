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
use Ggiraud\BehatSymfony\Coverage\Report\AccessKind;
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
        $annotated = static fn (string $name, array $hints): stdClass => (object) ['name' => $name, 'inputSchema' => $schema, 'annotations' => (object) $hints];
        $inventory = [
            $annotated('second', ['readOnlyHint' => true]),
            $annotated('absent', ['readOnlyHint' => false, 'destructiveHint' => true]),
            $annotated('first', ['readOnlyHint' => false, 'destructiveHint' => false]),
            (object) ['name' => 'bare', 'inputSchema' => $schema],
        ];
        $scenarios = new FeatureScenarios()->extract($feature, 'mcp.feature');
        $document = new CoverageReport()->build($inventory, new FeatureCalls()->extract($scenarios));
        $items = [];
        foreach ($document->items as $item) {
            $items[$item->id] = $item;
        }

        $this->assertSame('mcp', $document->kind);
        $this->assertSame(['absent', 'bare'], array_map(static fn ($item): string => $item->id, $document->uncovered()));
        $this->assertSame(['absent', 'bare', 'first', 'second'], array_keys($items));
        $this->assertSame([AccessKind::Destructive, AccessKind::Destructive, AccessKind::Write, AccessKind::Read], array_map(static fn ($item): AccessKind => $item->access, array_values($items)));
        $this->assertSame(0, $items['second']->details['assertedCalls']);
        $this->assertCount(2, $items['first']->calls);
        $this->assertSame(4, $items['first']->details['assertions']);
        $this->assertSame(['success' => 0, 'isError' => 2, 'jsonRpcError' => 0], $items['first']->details['outcomes']);
        $this->assertSame(['failed', 'invalid'], $items['first']->details['codes']);
        $this->assertSame(['extra', 'filter'], $items['first']->details['fields']);
        $this->assertEquals((object) ['iri' => 2], $items['first']->details['required']);
        $this->assertEquals((object) ['filter' => 1], $items['first']->details['optional']);
        $this->assertEquals((object) ['extra' => 1], $items['first']->details['undeclared']);
        $this->assertSame(['@feature', '@process', '@rule', '@violation'], $items['first']->calls[0]->tags);
        $this->assertSame(['Query first #1', 'Query first #2'], array_map(static fn ($call): string => $call->scenario, $items['first']->calls));
        $this->assertNotSame($items['first']->calls[0]->example, $items['first']->calls[1]->example);
        $this->assertCount(2, $document->unmatched);
        $this->assertSame('unknown', $document->unmatched[0]->label);
        $this->assertSame(['/test'], $document->unmatched[0]->site->details['fields']);
        $this->assertSame([-32602], $document->unmatched[0]->site->details['rpcCodes']);
        $this->assertCount(2, $document->other['resources/read']);
        $this->assertCount(3, $document->other['tools/list']);
    }
}
