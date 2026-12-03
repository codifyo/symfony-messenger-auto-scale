<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;

/*
 * Automated modernisation (PHP 8.1 syntax, PHPUnit attributes).
 * Dry run: composer rector — apply: vendor/bin/rector process
 */
return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/src',
        __DIR__.'/tests',
    ])
    ->withCache(__DIR__.'/var/cache/rector')
    ->withPhpSets(php81: true)
    ->withAttributesSets(phpunit: true)
    ->withComposerBased(phpunit: true)
    ->withImportNames(importShortClasses: false, removeUnusedImports: true);
