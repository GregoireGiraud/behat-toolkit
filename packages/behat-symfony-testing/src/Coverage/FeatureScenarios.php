<?php

declare(strict_types=1);

namespace Ggiraud\BehatSymfony\Coverage;

use Behat\Gherkin\GherkinCompatibilityMode;
use Behat\Gherkin\Keywords\CachedArrayKeywords;
use Behat\Gherkin\Lexer;
use Behat\Gherkin\Node\FeatureNode;
use Behat\Gherkin\Node\OutlineNode;
use Behat\Gherkin\Node\RuleNode;
use Behat\Gherkin\Node\StepNode;
use Behat\Gherkin\Parser;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Finder\Finder;

final readonly class FeatureScenarios
{
    /** @return \Generator<int, FeatureScenario> */
    public function read(string $directory, string $root): \Generator
    {
        $parser = new Parser(new Lexer(CachedArrayKeywords::withDefaultKeywords()), GherkinCompatibilityMode::GHERKIN_42);
        $files = Finder::create()->files()->name('*.feature')->in($directory)->sortByName();
        foreach ($files as $file) {
            $path = Path::makeRelative($file->getPathname(), $root);
            $feature = $parser->parseFile($file->getPathname());
            if (null === $feature) {
                throw new \RuntimeException('Expected a feature in '.$path.'.');
            }

            yield from $this->extract($feature, $path);
        }
    }

    /** @return \Generator<int, FeatureScenario> */
    public function extract(FeatureNode $feature, string $file): \Generator
    {
        yield from $this->walk($feature, $file, [], []);
    }

    /**
     * @param list<StepNode> $background
     * @param list<string>   $tags
     *
     * @return \Generator<int, FeatureScenario>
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
                $exampleLine = $child instanceof OutlineNode ? $scenario->getLine() : null;
                $scenarioTags = array_values(array_unique([...$tags, ...$scenario->getTags()]));
                sort($scenarioTags, \SORT_STRING);

                yield new FeatureScenario($file, $exampleLine, [...$background, ...array_values($scenario->getSteps())], $scenarioTags);
            }
        }
    }
}
