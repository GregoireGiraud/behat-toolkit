<?php

declare(strict_types=1);

namespace GGiraud\BehatSymfony\Coverage\Rest;

/**
 * Finds the documented operation a request path belongs to; the most specific path template wins.
 *
 * @internal
 */
final readonly class OperationMatcher
{
    /** @var list<array{string, RestOperation}> Regex and operation, most specific first */
    private array $candidates;

    /** @param list<RestOperation> $operations */
    public function __construct(array $operations)
    {
        usort($operations, static fn (RestOperation $left, RestOperation $right): int => [self::specificity($left), $left->id()] <=> [self::specificity($right), $right->id()]);

        $this->candidates = array_map(static fn (RestOperation $operation): array => [self::regex($operation->path), $operation], $operations);
    }

    /** @param string $path Request path without query string; "%name%" variables stand for a single segment */
    public function match(string $method, string $path): ?RestOperation
    {
        $path = '/' === $path ? $path : rtrim($path, '/');

        return $this->find($method, $path) ?? $this->find($method, (string) preg_replace('/\.[A-Za-z]+$/D', '', $path));
    }

    private function find(string $method, string $path): ?RestOperation
    {
        foreach ($this->candidates as [$regex, $operation]) {
            if ($operation->method === $method && 1 === preg_match($regex, $path)) {
                return $operation;
            }
        }

        return null;
    }

    /** @return array{int, int} Fewer placeholders first, then more literal characters first */
    private static function specificity(RestOperation $operation): array
    {
        return [substr_count($operation->path, '{'), -\strlen(implode('', self::literals($operation->path)))];
    }

    private static function regex(string $template): string
    {
        return '#^'.implode('[^/]+', array_map(static fn (string $literal): string => preg_quote($literal, '#'), self::literals($template))).'$#D';
    }

    /** @return list<string> */
    private static function literals(string $template): array
    {
        return preg_split('/\{[^}]*\}/', $template) ?: [$template];
    }
}
