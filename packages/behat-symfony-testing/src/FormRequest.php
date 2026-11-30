<?php

declare(strict_types=1);

namespace Ggiraud\BehatSymfony;

use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final readonly class FormRequest
{
    public function __construct(private KernelHttpClient $http)
    {
    }

    /** @param array<string, mixed> $options */
    public function send(RequestInterface $request, array $options): ResponseInterface
    {
        /** @var array<string, mixed> $parameters */
        $parameters = [];
        /** @var list<array{name: string, contents: mixed, filename?: string, headers?: array<string, string>}> $parts */
        $parts = $options['behat_multipart'] ?? [];
        if (str_starts_with($request->getHeaderLine('Content-Type'), 'application/x-www-form-urlencoded')) {
            parse_str((string) $request->getBody(), $parameters);
        }

        $files = [];
        $temporaryPaths = [];

        try {
            foreach ($parts as $part) {
                if (!isset($part['filename']) && !\is_resource($part['contents'])) {
                    $this->assignField($parameters, $part['name'], $part['contents']);
                    continue;
                }

                $path = tempnam(sys_get_temp_dir(), 'behat-upload-');
                if (false === $path) {
                    throw new \RuntimeException('Could not allocate a multipart upload.');
                }

                $temporaryPaths[] = $path;
                $contents = \is_resource($part['contents']) ? stream_get_contents($part['contents']) : (string) $part['contents'];
                if (false === $contents || false === file_put_contents($path, $contents)) {
                    throw new \RuntimeException('Could not prepare the multipart upload.');
                }

                $this->assignField($files, $part['name'], new UploadedFile(
                    $path,
                    $part['filename'] ?? basename($path),
                    $part['headers']['Content-Type'] ?? null,
                    test: true,
                ));
            }

            return $this->http->send($request, $parameters, $files, $parts ? '' : null);
        } finally {
            foreach ($temporaryPaths as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }

    /** @param array<array-key, mixed> $fields */
    private function assignField(array &$fields, string $name, mixed $value): void
    {
        $segments = explode('[', str_replace(']', '', $name));
        $last = array_pop($segments);
        $target = &$fields;
        foreach ($segments as $segment) {
            if ('' === $segment) {
                $target[] = [];
                $segment = array_key_last($target);
            }

            if (!isset($target[$segment]) || !\is_array($target[$segment])) {
                $target[$segment] = [];
            }

            $target = &$target[$segment];
        }

        if ('' === $last) {
            $target[] = $value;
        } else {
            $target[$last] = $value;
        }
    }
}
