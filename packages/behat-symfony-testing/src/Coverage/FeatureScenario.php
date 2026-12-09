<?php

declare(strict_types=1);

namespace GGiraud\BehatSymfony\Coverage;

use Behat\Gherkin\Node\StepNode;

/** @internal */
final readonly class FeatureScenario
{
    /**
     * @param list<StepNode> $steps
     * @param list<string>   $tags
     */
    public function __construct(
        public string $file,
        public string $name,
        public ?int $exampleLine,
        public array $steps,
        public array $tags,
    ) {
    }
}
