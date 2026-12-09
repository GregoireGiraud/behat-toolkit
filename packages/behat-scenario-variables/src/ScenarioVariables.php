<?php

declare(strict_types=1);

namespace GGiraud\BehatScenario;

final class ScenarioVariables
{
    /** @var array<string, mixed> */
    private array $values = [];

    public function set(string $name, mixed $value): void
    {
        $this->values[$name] = $value;
    }

    public function reset(): void
    {
        $this->values = [];
    }

    public function get(string $name): mixed
    {
        if (!\array_key_exists($name, $this->values)) {
            throw new \InvalidArgumentException('Unknown scenario value: '.$name);
        }

        return $this->values[$name];
    }

    public function expandPath(string $path): string
    {
        $expanded = '';
        $cursor = 0;
        while (preg_match('/%([A-Za-z_][\w.-]*)%|%[0-9A-Fa-f]{2}/', $path, $matches, \PREG_OFFSET_CAPTURE, $cursor)) {
            [$token, $offset] = $matches[0];
            $expanded .= substr($path, $cursor, $offset - $cursor);
            $name = $matches[1][0] ?? null;
            $tokenEnd = $offset + \strlen($token);

            // An encoded byte followed by text can share a delimiter with the next token.
            $encodedByte = null === $name || (
                !\array_key_exists($name, $this->values)
                && preg_match('/^[0-9A-Fa-f]{2}/', $name)
                && preg_match('/\G%(?:[0-9A-Fa-f]{2}|[A-Za-z_][\w.-]*%)/', $path, offset: $tokenEnd - 1)
            );
            if ($encodedByte) {
                $expanded .= substr($token, 0, 3);
                $cursor = $offset + 3;
                continue;
            }

            $value = $this->get($name);
            if (!\is_string($value) && !\is_int($value)) {
                throw new \InvalidArgumentException('A path placeholder requires a string or integer: '.$name);
            }

            $expanded .= rawurlencode((string) $value);
            $cursor = $tokenEnd;
        }

        return $expanded.substr($path, $cursor);
    }

    public function expand(mixed $value): mixed
    {
        if (\is_string($value) && preg_match('/^%([A-Za-z_][\w.-]*)%$/D', $value, $matches)) {
            return $this->get($matches[1]);
        }

        if ($value instanceof \stdClass) {
            foreach (get_object_vars($value) as $key => $item) {
                $value->{$key} = $this->expand($item);
            }
        } elseif (\is_array($value)) {
            return array_map($this->expand(...), $value);
        }

        return $value;
    }
}
