<?php

$finder = (new PhpCsFixer\Finder())
    ->in(__DIR__)
    ->exclude(['var', 'vendor', 'tests/Support/_generated', 'tests/_output'])
    ->notPath(['config/bundles.php', 'config/reference.php']);

return (new PhpCsFixer\Config())
    ->setParallelConfig(PhpCsFixer\Runner\Parallel\ParallelConfigFactory::detect())
    ->setCacheFile(__DIR__.'/var/php-cs-fixer.cache')
    ->setRules([
        '@Symfony' => true,
        // Codeception copies the comments of the helpers into its own namespace, so they need full class names.
        'fully_qualified_strict_types' => ['phpdoc_tags' => []],
    ])
    ->setFinder($finder);
