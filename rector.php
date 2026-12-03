<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\PHPUnit\PHPUnit100\Rector\Class_\StaticDataProviderClassMethodRector;

/*
 * Automated modernisation: PHP 8.1 syntax, type declarations, PHPUnit attributes.
 * Dry run: composer rector — apply: vendor/bin/rector process
 *
 * PHPUnit version-based sets are not used on purpose: PHP 8.1 runs PHPUnit 10, the code must stay compatible
 * with PHPUnit 10.5, 11.5 and 12.
 */
return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/src',
        __DIR__.'/tests',
    ])
    ->withCache(__DIR__.'/var/cache/rector')
    ->withPhpSets(php81: true)
    ->withPreparedSets(typeDeclarations: true)
    ->withAttributesSets(phpunit: true)
    ->withRules([StaticDataProviderClassMethodRector::class])
    ->withImportNames(importShortClasses: false, removeUnusedImports: true);
