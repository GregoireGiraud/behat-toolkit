<?php

declare(strict_types=1);

return new PhpCsFixer\Config()
    ->setRules(['no_unused_imports' => true, 'single_blank_line_at_eof' => true])
    ->setUsingCache(false);
