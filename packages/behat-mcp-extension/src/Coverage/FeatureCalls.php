<?php

declare(strict_types=1);

namespace Ggiraud\BehatMcp\Coverage;

use Behat\Behat\Definition\Pattern\Policy\TurnipPatternPolicy;
use Behat\Gherkin\Node\FeatureNode;
use Behat\Gherkin\Node\OutlineNode;
use Behat\Gherkin\Node\PyStringNode;
use Behat\Gherkin\Node\RuleNode;
use Behat\Gherkin\Node\StepNode;
use Mcp\Schema\JsonRpc\Error;

/**
 * @phpstan-type CallDraft array{method: string, tool: ?string, arguments: list<string>, file: string, line: int, example: ?int, tags: list<string>, assertions: int, outcomes: list<'success'|'isError'|'jsonRpcError'>, codes: list<string>, rpcCodes: list<int>, fields: list<string>}
 */
final readonly class FeatureCalls
{
    private TurnipPatternPolicy $patterns;

    public function __construct()
    {
        $this->patterns = new TurnipPatternPolicy();
    }

    /** @return \Generator<int, CoverageCall> */
    public function extract(FeatureNode $feature, string $file): \Generator
    {
        yield from $this->walk($feature, $file, [], []);
    }

    /**
     * @param list<StepNode> $background
     * @param list<string>   $tags
     *
     * @return \Generator<int, CoverageCall>
     */
    private function walk(FeatureNode|RuleNode $node, string $file, array $background, array $tags): \Generator
    {
        $background = [...$background, ...array_values($node->getBackground()?->getSteps() ?? [])];
        $tags = [...$tags, ...$node->getTags()];

        foreach ($node->getExecutableChildren() as $child) {
            if ($child instanceof RuleNode) {
                yield from $this->walk($child, $file, $background, $tags);

                continue;
            }

            foreach ($child instanceof OutlineNode ? $child->getExamples() : [$child] as $scenario) {
                $example = $child instanceof OutlineNode ? $scenario->getLine() : null;
                $scenarioTags = array_values(array_unique([...$tags, ...$scenario->getTags()]));
                sort($scenarioTags, \SORT_STRING);
                $call = null;

                foreach ([...$background, ...$scenario->getSteps()] as $step) {
                    $stepCall = $this->operation($step, $file);
                    if (null !== $stepCall) {
                        if (null !== $call) {
                            yield new CoverageCall(...$call);
                        }

                        [$method, $tool, $arguments] = $stepCall;
                        $call = [
                            'method' => $method, 'tool' => $tool, 'arguments' => $arguments,
                            'file' => $file, 'line' => $step->getLine(), 'example' => $example,
                            'tags' => $scenarioTags, 'assertions' => 0, 'outcomes' => [],
                            'codes' => [], 'rpcCodes' => [], 'fields' => [],
                        ];
                    } elseif (null !== $call) {
                        $this->assertion($call, $step);
                    }
                }

                if (null !== $call) {
                    yield new CoverageCall(...$call);
                }
            }
        }
    }

    /** @return array{string, ?string, list<string>}|null */
    private function operation(StepNode $step, string $file): ?array
    {
        $text = $step->getText();
        foreach (['I call the MCP tool :name' => true, 'I send the MCP request :name' => false] as $pattern => $dedicatedTool) {
            $withArguments = preg_match($this->patterns->transformPatternToRegex($pattern.' with:'), $text, $match);
            if (!$withArguments && !preg_match($this->patterns->transformPatternToRegex($pattern), $text, $match)) {
                continue;
            }

            $params = $withArguments ? $this->json($step, $file) : new \stdClass();
            if (!$params instanceof \stdClass) {
                throw new \RuntimeException(sprintf('%s:%d: expected a JSON object.', $file, $step->getLine()));
            }
            if ($dedicatedTool) {
                return ['tools/call', $match['name'], $this->keys($params)];
            }

            $method = $match['name'];
            $name = $params->name ?? null;

            return [$method, 'tools/call' === $method && \is_string($name) ? $name : null, $this->keys($params->arguments ?? null)];
        }

        return match (true) {
            'I list the MCP tools' === $text => ['tools/list', null, []],
            'I initialize the MCP session' === $text => ['initialize', null, []],
            str_starts_with($text, 'I read the MCP resource ') => ['resources/read', null, []],
            default => null,
        };
    }

    /** @param CallDraft $call */
    private function assertion(array &$call, StepNode $step): void
    {
        $text = $step->getText();
        if (!preg_match('/^(?:the|all) MCP .*\bshould\b/', $text)) {
            return;
        }
        ++$call['assertions'];

        if (preg_match('/^the MCP tool should succeed(?:$| with )/', $text)) {
            $call['outcomes'][] = 'success';
        }
        if (preg_match('/^the MCP tool should fail(?:$| with error code )/', $text)) {
            $call['outcomes'][] = 'isError';
        }
        foreach (['the MCP tool should fail with error code :code', 'the MCP tool should fail with error code :code in :source', 'the MCP :source error code should be :code'] as $pattern) {
            if (preg_match($this->patterns->transformPatternToRegex($pattern), $text, $match)) {
                if ('JSON-RPC' !== ($match['source'] ?? null)) {
                    $call['codes'][] = $match['code'];
                }
                break;
            }
        }
        if ('the MCP request should be rejected as invalid parameters' === $text) {
            $call['outcomes'][] = 'jsonRpcError';
            $call['rpcCodes'][] = Error::INVALID_PARAMS;
        } elseif (preg_match('/^the MCP JSON-RPC error code should be "?(-?\d+)"?$/D', $text, $match)) {
            $call['outcomes'][] = 'jsonRpcError';
            $call['rpcCodes'][] = (int) $match[1];
        }

        $argument = $step->getArguments()[0] ?? null;
        if ($argument instanceof PyStringNode && preg_match('/ should (?:equal|contain) JSON:$/D', $text)) {
            $json = $this->json($step, $call['file']);
            $pointer = preg_match($this->patterns->transformPatternToRegex('the MCP :source at :pointer should equal JSON:'), $text, $match) ? $match['pointer'] : '';
            $source = $match['source'] ?? null;
            if (null === $source && preg_match($this->patterns->transformPatternToRegex('the MCP :source should '.(str_ends_with($text, 'equal JSON:') ? 'equal' : 'contain').' JSON:'), $text, $match)) {
                $source = $match['source'];
            }
            if (\in_array($source, ['raw response', 'structured content', 'text JSON'], true)) {
                $this->errorPayload($call, $json, $pointer, 'raw response' === $source);
            }
        }
    }

    /** @param CallDraft $call */
    private function errorPayload(array &$call, mixed $json, string $pointer, bool $raw): void
    {
        if ($raw) {
            [$json, $pointer] = $this->rawErrorPayload($call, $json, $pointer);
        }
        if ($json instanceof \stdClass && ('' === $pointer || preg_match('#^/violations/\d+$#D', $pointer))) {
            foreach (['code' => 'codes', 'field' => 'fields'] as $property => $key) {
                if (\is_string($json->{$property} ?? null)) {
                    $call[$key][] = $json->{$property};
                }
            }
            if (\is_array($json->violations ?? null)) {
                $this->errorPayload($call, $json->violations, '/violations', false);
            }
        } elseif ('/violations' === $pointer && \is_array($json)) {
            foreach ($json as $violation) {
                $this->errorPayload($call, $violation, '/violations/0', false);
            }
        } elseif (\is_string($json) && preg_match('#^/(?:violations/\d+/)?(code|field)$#D', $pointer, $match)) {
            $call['code' === $match[1] ? 'codes' : 'fields'][] = $json;
        }
    }

    /**
     * @param CallDraft $call
     *
     * @return array{mixed, string}
     */
    private function rawErrorPayload(array &$call, mixed $json, string $pointer): array
    {
        $result = '' === $pointer && $json instanceof \stdClass ? ($json->result ?? null) : null;
        $error = match ($pointer) {
            '' => $json instanceof \stdClass ? ($json->error ?? null) : null,
            '/error' => $json,
            '/error/code' => (object) ['code' => $json],
            '/error/data' => (object) ['data' => $json],
            '/error/data/validation_errors' => (object) ['data' => (object) ['validation_errors' => $json]],
            default => null,
        };
        $code = $error instanceof \stdClass ? ($error->code ?? null) : null;
        if ($error instanceof \stdClass) {
            $call['outcomes'][] = 'jsonRpcError';
        }
        if (\is_int($code)) {
            $call['rpcCodes'][] = $code;
        }
        $data = $error instanceof \stdClass ? ($error->data ?? null) : null;
        $violations = $data instanceof \stdClass ? ($data->validation_errors ?? null) : null;
        if (\is_array($violations)) {
            foreach ($violations as $violation) {
                if ($violation instanceof \stdClass && \is_string($violation->pointer ?? null)) {
                    $call['fields'][] = $violation->pointer;
                }
            }
        }
        if (\is_string($json) && preg_match('#^/error/data/validation_errors/\d+/pointer$#D', $pointer)) {
            $call['fields'][] = $json;
        }

        $isError = '/result/isError' === $pointer ? $json : ($result instanceof \stdClass ? ($result->isError ?? null) : null);
        if (\is_bool($isError)) {
            $call['outcomes'][] = $isError ? 'isError' : 'success';
        }

        if ('' === $pointer) {
            return [$result instanceof \stdClass ? ($result->structuredContent ?? null) : null, ''];
        }
        $prefix = '/result/structuredContent';
        if ($prefix === $pointer || str_starts_with($pointer, $prefix.'/')) {
            return [$json, substr($pointer, strlen($prefix))];
        }

        return [null, ''];
    }

    private function json(StepNode $step, string $file): mixed
    {
        $argument = $step->getArguments()[0] ?? null;
        if (!$argument instanceof PyStringNode) {
            throw new \RuntimeException(sprintf('%s:%d: expected a JSON docstring.', $file, $step->getLine()));
        }

        try {
            return json_decode((string) $argument, flags: \JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new \RuntimeException(sprintf('%s:%d: %s', $file, $step->getLine(), $exception->getMessage()), previous: $exception);
        }
    }

    /** @return list<string> */
    private function keys(mixed $value): array
    {
        $keys = $value instanceof \stdClass ? array_map(strval(...), array_keys(get_object_vars($value))) : [];
        sort($keys, \SORT_STRING);

        return $keys;
    }
}
