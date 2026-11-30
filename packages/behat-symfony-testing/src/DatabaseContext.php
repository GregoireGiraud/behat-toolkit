<?php

declare(strict_types=1);

namespace Ggiraud\BehatSymfony;

use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;

final class DatabaseContext implements Context
{
    /** @var \Closure(list<string>): void */
    private readonly \Closure $load;

    /** @param callable(list<string>): void $load */
    public function __construct(callable $load)
    {
        $this->load = $load(...);
    }

    #[Given('the following fixtures are loaded:')]
    public function loadFiles(TableNode $table): void
    {
        ($this->load)(array_map(static fn (array $row): string => $row['file'], $table->getHash()));
    }

    #[Given('the default fixtures are loaded')]
    public function loadDefaults(): void
    {
        ($this->load)([]);
    }
}
