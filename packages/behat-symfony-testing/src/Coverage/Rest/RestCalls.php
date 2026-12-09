<?php

declare(strict_types=1);

namespace GGiraud\BehatSymfony\Coverage\Rest;

use Behat\Gherkin\Node\PyStringNode;
use Behat\Gherkin\Node\StepNode;
use Behat\Gherkin\Node\TableNode;
use GGiraud\BehatSymfony\Coverage\FeatureScenario;

/**
 * Turns the request and response steps of scenarios into calls.
 *
 * @phpstan-type Draft array{method: string, path: string, query: list<string>, statuses: list<int>, guesses: list<int>, assertions: int, violationPaths: list<string>, codes: list<string>, problemTypes: list<string>, file: string, scenario: string, line: int, example: ?int, tags: list<string>}
 * @internal
 */
final readonly class RestCalls
{
    private const string QUOTED = '(?:"([^"]*)"|\'([^\']*)\')';

    /** @param bool $infer Deduce the status of a call from the body it asserts when it asserts no status */
    public function __construct(private bool $infer = false)
    {
    }

    /**
     * @param iterable<FeatureScenario> $scenarios
     *
     * @return \Generator<int, RestCall>
     */
    public function extract(iterable $scenarios): \Generator
    {
        foreach ($scenarios as $scenario) {
            $draft = null;
            $pending = [];
            foreach ($scenario->steps as $step) {
                $request = $this->request($step);
                if (null !== $request) {
                    if (null !== $draft) {
                        yield $this->call($draft);
                    }

                    $draft = $this->start($scenario, $step, $request, $pending);
                    $pending = [];
                } elseif ([] !== ($names = $this->queryNames($step))) {
                    $pending = [...$pending, ...$names];
                } elseif (null !== $draft) {
                    $this->assertion($draft, $step);
                }
            }

            if (null !== $draft) {
                yield $this->call($draft);
            }
        }
    }

    /** @return array{string, string}|null Method and request target */
    private function request(StepNode $step): ?array
    {
        if (1 !== preg_match('/^I request '.self::QUOTED.'(?: using HTTP (?:"([A-Za-z]+)"|\'([A-Za-z]+)\'|([A-Za-z]+)))?$/D', $step->getText(), $match)) {
            return null;
        }

        return [strtoupper(($match[3] ?? '').($match[4] ?? '').($match[5] ?? '')) ?: 'GET', ($match[1] ?? '').($match[2] ?? '')];
    }

    /** @return list<string> Query parameter names set by a setup step */
    private function queryNames(StepNode $step): array
    {
        $text = $step->getText();
        if (1 === preg_match('/^the query parameter (?:"([^"]+)"|\'([^\']+)\'|(\S+)) is\b/', $text, $match)) {
            return [OpenApiInventory::filterName($match[1].($match[2] ?? '').($match[3] ?? ''))];
        }

        $table = $step->getArguments()[0] ?? null;
        if ('the following query parameters are set:' === $text && $table instanceof TableNode) {
            return array_values(array_filter(array_map(static fn (array $row): string => OpenApiInventory::filterName($row['name'] ?? ''), $table->getHash())));
        }

        return [];
    }

    /**
     * @param array{string, string} $request
     * @param list<string>          $pending
     *
     * @return Draft
     */
    private function start(FeatureScenario $scenario, StepNode $step, array $request, array $pending): array
    {
        [$method, $target] = $request;
        $target = (string) preg_replace('~^https?://[^/]+~i', '', explode('#', $target, 2)[0]);
        [$path, $query] = explode('?', $target, 2) + [1 => ''];

        $names = $pending;
        foreach (explode('&', $query) as $pair) {
            $name = urldecode(explode('=', $pair, 2)[0]);
            if ('' !== $name) {
                $names[] = OpenApiInventory::filterName($name);
            }
        }

        return [
            'method' => $method, 'path' => '' === $path ? '/' : $path, 'query' => array_values(array_unique($names)),
            'statuses' => [], 'guesses' => [], 'assertions' => 0, 'violationPaths' => [], 'codes' => [], 'problemTypes' => [],
            'file' => $scenario->file, 'scenario' => $scenario->name, 'line' => $step->getLine(), 'example' => $scenario->exampleLine, 'tags' => $scenario->tags,
        ];
    }

    /** @param Draft $draft */
    private function assertion(array &$draft, StepNode $step): void
    {
        $text = $step->getText();
        if (1 !== preg_match('/^the (?:response\b|.+ response header\b)/', $text)) {
            return;
        }
        ++$draft['assertions'];

        $argument = $step->getArguments()[0] ?? null;
        if (1 === preg_match('/^the response code is "?(\d{3})"?(?: and the property .*| with the following violations:| with problem type "?([^"]*)"?:?)?$/D', $text, $match)) {
            $draft['statuses'][] = (int) $match[1];
            if ('' !== ($match[2] ?? '')) {
                $draft['problemTypes'][] = $match[2];
            }
            if ($argument instanceof TableNode) {
                foreach ($argument->getHash() as $row) {
                    $this->violation($draft, $row['field'] ?? '', $row['code'] ?? '');
                }
            }
        } elseif ($argument instanceof PyStringNode && 1 === preg_match('/^the response body (?:contains JSON|is):$/D', $text)) {
            $this->body($draft, $argument->getRaw());
        }
    }

    /** @param Draft $draft */
    private function body(array &$draft, string $json): void
    {
        $body = json_decode($json, true);
        if (!\is_array($body)) {
            return;
        }

        $violations = $body['violations'] ?? null;
        if (\is_array($violations)) {
            $draft['guesses'][] = 422;
            foreach ($violations as $violation) {
                $this->violation($draft, \is_array($violation) && \is_string($violation['propertyPath'] ?? null) ? $violation['propertyPath'] : '', \is_array($violation) && \is_string($violation['code'] ?? null) ? $violation['code'] : '');
            }
        } elseif (\is_int($body['status'] ?? null)) {
            $draft['guesses'][] = $body['status'];
        }
    }

    /** @param Draft $draft */
    private function violation(array &$draft, string $path, string $code): void
    {
        if ('' !== $path) {
            $draft['violationPaths'][] = $path;
        }
        if ('' !== $code) {
            $draft['codes'][] = $code;
        }
    }

    /** @param Draft $draft */
    private function call(array $draft): RestCall
    {
        $unique = static function (array $values): array {
            $values = array_values(array_unique($values));
            sort($values);

            return $values;
        };

        return new RestCall(
            $draft['method'],
            $draft['path'],
            $draft['file'],
            $draft['scenario'],
            $draft['line'],
            $draft['example'],
            $draft['tags'],
            $draft['query'],
            $unique($draft['statuses']),
            $this->infer && [] === $draft['statuses'] ? $unique($draft['guesses']) : [],
            $draft['assertions'],
            $unique($draft['violationPaths']),
            $unique($draft['codes']),
            $unique($draft['problemTypes']),
        );
    }
}
