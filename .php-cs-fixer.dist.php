<?php

/**
 * Estilo de código (https://cs.symfony.com). Se ejecuta en CI con el phar
 * oficial, sin Composer, igual que PHPStan:
 *   php php-cs-fixer.phar check --diff     (verifica)
 *   php php-cs-fixer.phar fix              (corrige)
 */

$finder = (new PhpCsFixer\Finder())
    ->in([__DIR__ . '/api', __DIR__ . '/webapp', __DIR__ . '/tests'])
    ->exclude(['data']);

// php-cs-fixer 3.95 solo admite oficialmente hasta PHP 8.5 y se niega a correr
// en 8.6 sin este permiso. Quitarlo cuando admita PHP 8.6.
return (new PhpCsFixer\Config())
    ->setUnsupportedPhpVersionAllowed(true)
    ->setRules(['@PER-CS' => true])
    ->setFinder($finder);
