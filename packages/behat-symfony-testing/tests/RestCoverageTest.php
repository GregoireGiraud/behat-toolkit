<?php

declare(strict_types=1);

use Behat\Gherkin\GherkinCompatibilityMode;
use Behat\Gherkin\Keywords\CachedArrayKeywords;
use Behat\Gherkin\Lexer;
use Behat\Gherkin\Parser;
use Ggiraud\BehatSymfony\Command\RestCoverageInput;
use Ggiraud\BehatSymfony\Coverage\FeatureScenario;
use Ggiraud\BehatSymfony\Coverage\FeatureScenarios;
use Ggiraud\BehatSymfony\Coverage\Report\AccessKind;
use Ggiraud\BehatSymfony\Coverage\Report\CoverageDocument;
use Ggiraud\BehatSymfony\Coverage\Report\CoverageItem;
use Ggiraud\BehatSymfony\Coverage\Report\UnmatchedCall;
use Ggiraud\BehatSymfony\Coverage\Rest\OpenApiInventory;
use Ggiraud\BehatSymfony\Coverage\Rest\OperationMatcher;
use Ggiraud\BehatSymfony\Coverage\Rest\OperationType;
use Ggiraud\BehatSymfony\Coverage\Rest\RestCall;
use Ggiraud\BehatSymfony\Coverage\Rest\RestCalls;
use Ggiraud\BehatSymfony\Coverage\Rest\RestCoverageReport;
use Ggiraud\BehatSymfony\Coverage\Rest\RestFocus;
use Ggiraud\BehatSymfony\Coverage\Rest\RestOperation;
use Ggiraud\BehatSymfony\Coverage\Rest\RestSelection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RestCoverageTest extends TestCase
{
    public function testInventoryDescribesOperationsTypesStatusesAndFilters(): void
    {
        $operations = [];
        foreach (new OpenApiInventory()->operations(self::api()) as $operation) {
            $operations[$operation->id()] = $operation;
        }

        $this->assertSame([
            'DELETE /api/pieces/{id}', 'GET /api/pieces', 'GET /api/pieces/popular', 'GET /api/pieces/{id}',
            'PATCH /api/pieces/{id}', 'POST /api/pieces', 'POST /api/pieces/{id}/operations/{operationName}',
        ], array_keys($operations));

        $collection = $operations['GET /api/pieces'];
        $this->assertSame(OperationType::Collection, $collection->type);
        $this->assertSame('GetCollection', $collection->name());
        $this->assertSame([200, 401], $collection->statuses);
        $this->assertSame(['exists[draft]', 'order[title]', 'owner', 'tags', 'title'], $collection->filters, 'path-level and referenced parameters count; pagination, headers and "[]" suffixes do not');

        $this->assertSame(OperationType::Item, $operations['GET /api/pieces/{id}']->type);
        $this->assertSame('Get', $operations['GET /api/pieces/{id}']->name());
        $this->assertSame([], $operations['GET /api/pieces/{id}']->filters, 'only collection reads are filterable');
        $this->assertSame([], $operations['POST /api/pieces']->filters, 'path-level parameters do not make a write filterable');
        $this->assertSame(AccessKind::Read, $operations['GET /api/pieces']->access());
        $this->assertSame(AccessKind::Write, $operations['PATCH /api/pieces/{id}']->access());
        $this->assertSame(AccessKind::Destructive, $operations['DELETE /api/pieces/{id}']->access());
    }

    /**
     * @param array<string, mixed> $operation
     * @param list<string>         $filters
     */
    #[DataProvider('readOperations')]
    public function testReadsAreClassifiedFromTheDeclaredTypeThenTheResponseSchemaThenThePath(string $path, array $operation, OperationType $type, string $name, array $filters): void
    {
        $document = [
            'paths' => [$path => ['get' => $operation]],
            'components' => ['schemas' => [
                'Resource' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]],
                'Page' => ['type' => 'object', 'properties' => ['hydra:member' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Resource']]]],
                'Loop' => ['allOf' => [['$ref' => '#/components/schemas/Loop']]],
            ]],
        ];

        [$read] = new OpenApiInventory()->operations($document);

        $this->assertSame([$type, $name, $filters], [$read->type, $read->name(), $read->filters]);
    }

    /** @return iterable<string, array{string, array<string, mixed>, OperationType, string, list<string>}> */
    public static function readOperations(): iterable
    {
        $json = static fn (array $schema, string $media = 'application/ld+json'): array => ['responses' => ['200' => ['content' => [$media => ['schema' => $schema]]]]];
        $ref = static fn (string $name): array => ['$ref' => '#/components/schemas/'.$name];
        $order = ['parameters' => [['name' => 'order[title]', 'in' => 'query'], ['name' => 'page', 'in' => 'query']]];

        yield 'single resource under a literal segment' => ['/api/me', $json($ref('Resource')), OperationType::Item, 'Get', []];
        yield 'binary content of an item' => ['/api/files/{id}/content', $json(['type' => 'string', 'format' => 'binary'], 'application/octet-stream'), OperationType::Item, 'Get', []];
        yield 'collection under an item' => ['/api/pieces/{id}/usages', $json(['allOf' => [$ref('Page'), ['properties' => ['hydra:totalItems' => ['type' => 'integer']]]]]) + $order, OperationType::Collection, 'GetCollection', ['order[title]']];
        yield 'plain array' => ['/api/tags', $json(['type' => 'array', 'items' => $ref('Resource')], 'application/json'), OperationType::Collection, 'GetCollection', []];
        yield 'member property' => ['/api/tags', $json(['properties' => ['member' => ['type' => 'array']]]), OperationType::Collection, 'GetCollection', []];
        yield 'self-referencing schema' => ['/api/loops', $json($ref('Loop')), OperationType::Item, 'Get', []];
        yield 'declared collection wins over the schema' => ['/api/files/{id}/content', ['x-operation-type' => 'collection'] + $json($ref('Resource')), OperationType::Collection, 'GetCollection', []];
        yield 'declared item wins over the schema' => ['/api/pieces', ['x-operation-type' => 'item'] + $json($ref('Page')) + $order, OperationType::Item, 'Get', []];
        yield 'unknown declaration falls back on the schema' => ['/api/pieces', ['x-operation-type' => 'list'] + $json($ref('Page')), OperationType::Collection, 'GetCollection', []];
        yield 'no schema, path ending with a variable' => ['/api/pieces/{id}', ['responses' => ['200' => []]], OperationType::Item, 'Get', []];
        yield 'no schema, path ending with a segment' => ['/api/pieces/popular', ['responses' => ['204' => []]], OperationType::Collection, 'GetCollection', []];
        yield 'no success response' => ['/api/pieces', ['responses' => ['404' => ['content' => ['application/json' => ['schema' => ['type' => 'object']]]]]], OperationType::Collection, 'GetCollection', []];
    }

    public function testInventoryReadsEveryMethodAPathItemCanDocument(): void
    {
        $item = array_fill_keys(['get', 'put', 'post', 'delete', 'options', 'head', 'patch', 'trace'], ['responses' => ['200' => []]]);
        $operations = new OpenApiInventory()->operations(['paths' => ['/api/ping' => $item + ['summary' => 'Not an operation']]]);

        $this->assertSame(['DELETE', 'GET', 'HEAD', 'OPTIONS', 'PATCH', 'POST', 'PUT', 'TRACE'], array_map(static fn (RestOperation $operation): string => $operation->method, $operations));
        $this->assertSame(AccessKind::Read, $operations[3]->access());
        $this->assertSame(AccessKind::Read, $operations[7]->access());

        $input = new RestCoverageInput();
        $input->method = 'trace';
        $this->assertSame('TRACE', $input->selection()->method);
    }

    public function testInventoryRejectsADocumentWithoutPaths(): void
    {
        $this->expectException(RuntimeException::class);

        new OpenApiInventory()->operations(['openapi' => '3.1.0']);
    }

    #[DataProvider('requests')]
    public function testMatcherPicksTheMostSpecificOperation(string $method, string $path, ?string $expected): void
    {
        $matcher = new OperationMatcher(new OpenApiInventory()->operations(self::api()));

        $this->assertSame($expected, $matcher->match($method, $path)?->id());
    }

    /** @return iterable<string, array{string, string, ?string}> */
    public static function requests(): iterable
    {
        yield 'collection' => ['GET', '/api/pieces', 'GET /api/pieces'];
        yield 'trailing slash' => ['GET', '/api/pieces/', 'GET /api/pieces'];
        yield 'format suffix' => ['GET', '/api/pieces.jsonld', 'GET /api/pieces'];
        yield 'item' => ['GET', '/api/pieces/12', 'GET /api/pieces/{id}'];
        yield 'variable standing for an identifier' => ['DELETE', '/api/pieces/%createdId%', 'DELETE /api/pieces/{id}'];
        yield 'literal segment wins over a placeholder' => ['GET', '/api/pieces/popular', 'GET /api/pieces/popular'];
        yield 'placeholder still matches other segments' => ['GET', '/api/pieces/popularity', 'GET /api/pieces/{id}'];
        yield 'nested placeholders' => ['POST', '/api/pieces/12/operations/list', 'POST /api/pieces/{id}/operations/{operationName}'];
        yield 'method is part of the identity' => ['PUT', '/api/pieces', null];
        yield 'unknown path' => ['GET', '/api/nothing', null];
        yield 'placeholders do not span segments' => ['GET', '/api/pieces/1/2', null];
    }

    public function testCallsReadRequestsAndWhatTheirAssertionsSay(): void
    {
        $byScenario = [];
        foreach ($this->calls(self::FEATURE) as $call) {
            $byScenario[$call->scenario][] = $call;
        }

        $filtered = $byScenario['Filtered listing'][0];
        $this->assertSame(['GET', '/api/pieces/'], [$filtered->method, $filtered->path], 'a request without verb is a GET and the query string is not part of the path');
        $this->assertSame(['title', 'order[title]', 'tags', 'unknown'], $filtered->query);
        $this->assertSame([200], $filtered->statuses);
        $this->assertSame(2, $filtered->assertions, 'status and header assertions count, setup steps do not');
        $this->assertSame(['@filters'], $filtered->tags);

        $invalid = $byScenario['Invalid creation'][0];
        $this->assertSame('POST', $invalid->method);
        $this->assertSame([422], $invalid->statuses);
        $this->assertSame(['title'], $invalid->violationPaths);
        $this->assertSame(['blank'], $invalid->codes);

        $this->assertSame(['not-found'], $byScenario['Unknown piece'][0]->problemTypes);
        $this->assertSame(['PATCH', '/api/pieces/1'], [$byScenario['Quoted with apostrophes'][0]->method, $byScenario['Quoted with apostrophes'][0]->path]);

        $bare = $byScenario['Bare request'][0];
        $this->assertSame(['exists[draft]'], $bare->query, 'query parameter steps apply to the next request');
        $this->assertSame(0, $bare->assertions);

        $this->assertSame(['Operations #1', 'Operations #2'], array_values(array_filter(array_keys($byScenario), static fn (string $name): bool => str_starts_with($name, 'Operations'))));
        [$list, $bogus] = [$byScenario['Operations #1'][0], $byScenario['Operations #2'][0]];
        $this->assertSame(['/api/pieces/12/operations/list', '/api/pieces/12/operations/bogus'], [$list->path, $bogus->path], 'outline placeholders are expanded');
        $this->assertSame([[200], [400]], [$list->statuses, $bogus->statuses]);
        $this->assertNotSame($list->example, $bogus->example);
    }

    public function testStatusesAreOnlyInferredFromTheAssertedBodyWhenRequested(): void
    {
        $guessed = static function (bool $infer): RestCall {
            foreach (new RestCalls($infer)->extract(self::scenarios(self::FEATURE)) as $call) {
                if ('Forbidden patch' === $call->scenario) {
                    return $call;
                }
            }

            throw new LogicException('Scenario not found.');
        };

        $this->assertSame([[], []], [$guessed(false)->statuses, $guessed(false)->inferred]);
        $this->assertSame([[], [403]], [$guessed(true)->statuses, $guessed(true)->inferred]);
    }

    public function testReportAggregatesWhatScenariosVerifyAboutEachOperation(): void
    {
        $document = $this->document();
        $items = $this->items($document);

        $this->assertSame('rest', $document->kind);
        $this->assertSame(['GET /api/pieces/{id}'], array_map(static fn (CoverageItem $item): string => $item->id, $document->uncovered()), 'an operation without a call is uncovered');

        $listing = $items['GET /api/pieces']->details;
        $this->assertCount(3, $items['GET /api/pieces']->calls);
        $this->assertSame([['status' => 200, 'count' => 2]], $listing['statuses']);
        $this->assertSame([401], $listing['untestedStatuses']);
        $this->assertSame(['exists[draft]', 'order[title]', 'tags', 'title'], $listing['filters']['used']);
        $this->assertSame(['owner'], $listing['filters']['unused']);
        $this->assertSame([3, 2], [$listing['assertions'], $listing['assertedCalls']]);

        $creation = $items['POST /api/pieces']->details;
        $this->assertSame([201], $creation['untestedStatuses']);
        $this->assertSame(['blank'], $creation['codes']);
        $this->assertSame(['title'], $creation['violationPaths']);

        $this->assertSame(['not-found'], $items['DELETE /api/pieces/{id}']->details['problemTypes']);
        $this->assertSame([['status' => 403, 'count' => 1]], $items['PATCH /api/pieces/{id}']->details['statuses']);
        $this->assertSame([403], $items['PATCH /api/pieces/{id}']->details['undocumentedStatuses']);
        $this->assertSame([403], $items['PATCH /api/pieces/{id}']->details['inferredStatuses']);
        $this->assertCount(2, $items['POST /api/pieces/{id}/operations/{operationName}']->calls);

        $this->assertSame(['GET /api/nothing', 'PUT /api/pieces'], array_map(static fn (UnmatchedCall $call): ?string => $call->label, $document->unmatched));
    }

    public function testDocumentIsDeterministicAndTracksTheInventory(): void
    {
        $first = $this->document();
        $this->assertSame($first->inventoryHash, $this->document()->inventoryHash);

        $api = self::api();
        $api['paths']['/api/pieces']['post']['responses']['500'] = [];
        $changed = new RestCoverageReport()->build(new OpenApiInventory()->operations($api), []);

        $this->assertNotSame($first->inventoryHash, $changed->inventoryHash);
        $this->assertSame($first->summary()['items'], $changed->summary()['items']);
    }

    /** @param list<string> $expected */
    #[DataProvider('selections')]
    public function testSelectionNarrowsOperationsAndCalls(RestSelection $selection, array $expected): void
    {
        $document = $this->document($selection);

        $this->assertSame($expected, array_map(static fn (CoverageItem $item): string => $item->id, $document->items));
    }

    /** @return iterable<string, array{RestSelection, list<string>}> */
    public static function selections(): iterable
    {
        yield 'method' => [new RestSelection(method: 'DELETE'), ['DELETE /api/pieces/{id}']];
        yield 'operation name ignores the case' => [new RestSelection(operation: 'getcollection'), ['GET /api/pieces', 'GET /api/pieces/popular']];
        yield 'operation type' => [new RestSelection(type: OperationType::Item), ['DELETE /api/pieces/{id}', 'GET /api/pieces/{id}', 'PATCH /api/pieces/{id}', 'POST /api/pieces/{id}/operations/{operationName}']];
        yield 'operations documenting a 422' => [new RestSelection(focus: RestFocus::Unprocessable), ['POST /api/pieces']];
        yield 'operations documenting an error' => [new RestSelection(focus: RestFocus::Errors), ['DELETE /api/pieces/{id}', 'GET /api/pieces', 'GET /api/pieces/{id}', 'PATCH /api/pieces/{id}', 'POST /api/pieces', 'POST /api/pieces/{id}/operations/{operationName}']];
        yield 'excluded paths' => [new RestSelection(type: OperationType::Collection, exclude: ['/api/pieces/pop*']), ['GET /api/pieces', 'POST /api/pieces']];
        yield 'excluded method and path' => [new RestSelection(focus: RestFocus::Errors, exclude: ['DELETE *', 'POST /api/pieces/{id}/*', '*{id}']), ['GET /api/pieces', 'POST /api/pieces']];
        yield 'filterable operations' => [new RestSelection(focus: RestFocus::Filters), ['GET /api/pieces', 'GET /api/pieces/popular']];
    }

    public function testFocusOnlyCountsTheCallsItIsAbout(): void
    {
        $items = $this->items($this->document(new RestSelection(focus: RestFocus::Violations)));

        $this->assertSame(['POST /api/pieces'], array_keys($items));
        $this->assertCount(1, $items['POST /api/pieces']->calls);

        $listing = $this->items($this->document(new RestSelection(focus: RestFocus::Filters)))['GET /api/pieces'];
        $this->assertCount(2, $listing->calls, 'calls without a query string do not exercise filters');
    }

    #[DataProvider('filterRequests')]
    public function testFiltersFocusOnlyCountsCallsUsingADocumentedFilter(string $operation, string $target, int $expected): void
    {
        $feature = sprintf("Feature: Filters\n  Scenario: Listing\n    When I request \"%s\"\n", $target);
        $document = new RestCoverageReport()->build(new OpenApiInventory()->operations(self::api()), $this->calls($feature), new RestSelection(focus: RestFocus::Filters));

        $this->assertCount($expected, $this->items($document)[$operation]->calls);
    }

    /** @return iterable<string, array{string, string, int}> */
    public static function filterRequests(): iterable
    {
        yield 'pagination only' => ['GET /api/pieces', '/api/pieces?page=2', 0];
        yield 'pagination parameters only' => ['GET /api/pieces', '/api/pieces?page=2&itemsPerPage=5', 0];
        yield 'unknown parameter' => ['GET /api/pieces', '/api/pieces?unknown=1', 0];
        yield 'documented filter' => ['GET /api/pieces', '/api/pieces?title=a', 1];
        yield 'documented filter with brackets' => ['GET /api/pieces', '/api/pieces?tags[]=x', 1];
        yield 'documented filter next to pagination' => ['GET /api/pieces', '/api/pieces?page=2&owner=1', 1];
        yield 'filter documented on another operation' => ['GET /api/pieces/popular', '/api/pieces/popular?title=a', 0];
        yield 'filter of the operation itself' => ['GET /api/pieces/popular', '/api/pieces/popular?limit=3', 1];
    }

    /** @param array<string, mixed> $options */
    #[DataProvider('invalidOptions')]
    public function testInvalidRestOptionsAreRejected(array $options, string $message): void
    {
        $input = new RestCoverageInput();
        foreach ($options as $name => $value) {
            $input->$name = $value;
        }

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        $input->validate();
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function invalidOptions(): iterable
    {
        yield 'method' => [['method' => 'FETCH'], 'Unknown method "FETCH"'];
        yield 'operation' => [['operation' => 'Explode'], 'Unknown operation "Explode"'];
        yield 'operation type' => [['operationType' => 'leaf'], 'Unknown operation type "leaf"'];
        yield 'focus' => [['focus' => '5xx'], 'Unknown focus "5xx"'];
        yield 'shared option' => [['access' => 'admin'], 'Unknown access "admin"'];
    }

    private const string FEATURE = <<<'GHERKIN'
        Feature: Pieces

          Background:
            Given I log in as "me@example.test"

          @filters
          Scenario: Filtered listing
            When I request "/api/pieces/?title=a&order[title]=asc&tags[]=x&tags[]=y&unknown=1"
            Then the response code is 200
            And the "Content-Type" response header exists

          Scenario: Plain listing
            When I request "/api/pieces"
            Then the response code is 200

          Scenario: Bare request
            Given the query parameter "exists[draft]" is "true"
            When I request "/api/pieces.jsonld"

          Scenario: Popular pieces
            When I request "/api/pieces/popular"
            Then the response code is 200

          Scenario: Invalid creation
            Given the request body is:
              """
              {}
              """
            When I request "/api/pieces" using HTTP "POST"
            Then the response code is 422 with the following violations:
              | field | code  | message |
              | title | blank | invalid |

          Scenario: Unknown piece
            When I request "/api/pieces/%createdId%" using HTTP "DELETE"
            Then the response code is 404 with problem type "not-found"

          Scenario: Quoted with apostrophes
            When I request '/api/pieces/1' using HTTP 'PATCH'

          Scenario: Forbidden patch
            When I request "/api/pieces/1" using HTTP "PATCH"
            Then the response body contains JSON:
              """
              { "status": 403 }
              """

          Scenario Outline: Operations
            When I request "/api/pieces/12/operations/<action>" using HTTP "POST"
            Then the response code is <code>

            Examples:
              | action | code |
              | list   | 200  |
              | bogus  | 400  |

          Scenario: Nowhere
            When I request "/api/nothing"
            Then the response code is 404

          Scenario: Wrong method
            When I request "/api/pieces" using HTTP "PUT"
            Then the response code is 405
        GHERKIN;

    /** @return array<string, mixed> */
    private static function api(): array
    {
        $responses = static fn (int ...$statuses): array => array_fill_keys($statuses, ['description' => '']);

        return [
            'paths' => [
                '/api/pieces' => [
                    'parameters' => [['name' => 'page', 'in' => 'query'], ['$ref' => '#/components/parameters/title']],
                    'get' => [
                        'operationId' => 'api_pieces_get_collection',
                        'parameters' => [
                            ['name' => 'order[title]', 'in' => 'query'], ['name' => 'tags[]', 'in' => 'query'], ['name' => 'itemsPerPage', 'in' => 'query'],
                            ['name' => 'exists[draft]', 'in' => 'query'], ['name' => 'owner', 'in' => 'query'], ['name' => 'X-Trace', 'in' => 'header'],
                        ],
                        'responses' => $responses(200, 401),
                    ],
                    'post' => ['operationId' => 'api_pieces_post', 'responses' => $responses(201, 422)],
                ],
                '/api/pieces/popular' => ['get' => ['operationId' => 'popularPieces', 'parameters' => [['name' => 'limit', 'in' => 'query']], 'responses' => $responses(200)]],
                '/api/pieces/{id}' => [
                    'get' => ['operationId' => 'api_pieces_id_get', 'parameters' => [['name' => 'ignored', 'in' => 'query']], 'responses' => $responses(200, 404)],
                    'patch' => ['operationId' => 'api_pieces_id_patch', 'responses' => $responses(200, 404)],
                    'delete' => ['operationId' => 'api_pieces_id_delete', 'responses' => $responses(204, 404)],
                    'summary' => 'Not an operation',
                ],
                '/api/pieces/{id}/operations/{operationName}' => ['post' => ['operationId' => 'executeOperation', 'responses' => $responses(200, 400)]],
            ],
            'components' => ['parameters' => ['title' => ['name' => 'title', 'in' => 'query']]],
        ];
    }

    /** @return list<FeatureScenario> */
    private static function scenarios(string $gherkin): array
    {
        $parser = new Parser(new Lexer(CachedArrayKeywords::withDefaultKeywords()), GherkinCompatibilityMode::GHERKIN_42);
        $feature = $parser->parse($gherkin);
        self::assertNotNull($feature);

        return iterator_to_array(new FeatureScenarios()->extract($feature, 'rest.feature'), false);
    }

    /** @return list<RestCall> */
    private function calls(string $gherkin, bool $infer = true): array
    {
        return iterator_to_array(new RestCalls($infer)->extract(self::scenarios($gherkin)), false);
    }

    private function document(RestSelection $selection = new RestSelection()): CoverageDocument
    {
        return new RestCoverageReport()->build(new OpenApiInventory()->operations(self::api()), $this->calls(self::FEATURE), $selection);
    }

    /** @return array<string, CoverageItem> */
    private function items(CoverageDocument $document): array
    {
        $items = [];
        foreach ($document->items as $item) {
            $items[$item->id] = $item;
        }

        return $items;
    }
}
