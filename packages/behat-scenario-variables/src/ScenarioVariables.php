<?php

declare(strict_types=1);

namespace Ggiraud\BehatScenario;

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
        return preg_replace_callback('/%([A-Za-z_][\w.-]*)%/', function (array $matches): string {
            $value = $this->get($matches[1]);
            if (!\is_string($value) && !\is_int($value)) {
                throw new \InvalidArgumentException('A path placeholder requires a string or integer: '.$matches[1]);
            }

            return rawurlencode((string) $value);
        }, $path) ?? throw new \RuntimeException('Could not expand the request path.');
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
