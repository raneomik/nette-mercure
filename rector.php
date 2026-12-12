<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\Php80\Rector\Class_\AnnotationToAttributeRector;
use Rector\Php80\ValueObject\AnnotationToAttribute;

return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/src',
        __DIR__ . '/tests',
    ])

    ->withPhpSets(php83: true)

    ->withImportNames(importShortClasses: false)

    ->withConfiguredRule(AnnotationToAttributeRector::class, [
        new AnnotationToAttribute('dataProvider', 'Tester\Attributes\DataProvider', useValueAsAttributeArgument: true),
        new AnnotationToAttribute('throws', 'Tester\Attributes\Throws', useValueAsAttributeArgument: true),
    ])

    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        codingStyle: true,
        typeDeclarations: true,
        symfonyCodeQuality: true,
    )
;
