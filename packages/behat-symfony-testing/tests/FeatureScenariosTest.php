<?php

declare(strict_types=1);

use Behat\Gherkin\GherkinCompatibilityMode;
use Behat\Gherkin\Keywords\CachedArrayKeywords;
use Behat\Gherkin\Lexer;
use Behat\Gherkin\Node\FeatureNode;
use Behat\Gherkin\Parser;
use GGiraud\BehatSymfony\Coverage\FeatureScenario;
use GGiraud\BehatSymfony\Coverage\FeatureScenarios;
use PHPUnit\Framework\TestCase;

final class FeatureScenariosTest extends TestCase
{
    public function testScenariosKeepTheirNameAndExamplesAreNumberedPerTable(): void
    {
        $scenarios = $this->scenarios(new FeatureScenarios());

        $this->assertSame(['Plain', 'Outline one #1', 'Outline two #1', 'Tagged'], array_map(static fn (FeatureScenario $scenario): string => $scenario->name, $scenarios));
    }

    public function testTagFilterAcceptsTagsWithOrWithoutTheAtSign(): void
    {
        foreach ([['@wanted'], ['wanted']] as $tags) {
            $names = array_map(static fn (FeatureScenario $scenario): string => $scenario->name, $this->scenarios(new FeatureScenarios($tags)));

            $this->assertSame(['Outline two #1', 'Tagged'], $names);
        }
    }

    public function testTagFilterMatchesAnyOfTheTags(): void
    {
        $names = array_map(static fn (FeatureScenario $scenario): string => $scenario->name, $this->scenarios(new FeatureScenarios(['wanted', 'other'])));

        $this->assertSame(['Outline two #1', 'Tagged'], $names);
    }

    public function testFeatureTagsApplyToEveryScenario(): void
    {
        $this->assertCount(4, $this->scenarios(new FeatureScenarios(['feature'])));
    }

    /** @return list<FeatureScenario> */
    private function scenarios(FeatureScenarios $reader): array
    {
        $parser = new Parser(new Lexer(CachedArrayKeywords::withDefaultKeywords()), GherkinCompatibilityMode::GHERKIN_42);
        $feature = $parser->parse(<<<'GHERKIN'
            @feature
            Feature: Filtering

              Scenario: Plain
                When I request "/a"

              Scenario Outline: Outline <name>
                When I request "/<name>"

                Examples:
                  | name |
                  | one  |

                @wanted
                Examples:
                  | name |
                  | two  |

              @wanted @other
              Scenario: Tagged
                When I request "/c"
            GHERKIN);
        $this->assertInstanceOf(FeatureNode::class, $feature);

        return iterator_to_array($reader->extract($feature, 'filtering.feature'), false);
    }
}
