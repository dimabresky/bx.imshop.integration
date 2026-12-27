<?php

/**
 * Autoload module classes and Bitrix stubs for CLI unit tests.
 */

declare(strict_types=1);

require_once __DIR__ . '/stubs/bitrix.php';
require_once __DIR__ . '/Support/TestCase.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'Bx\\Imshop\\Integration\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
    $path = dirname(__DIR__) . '/lib/' . $relative . '.php';
    if (is_file($path)) {
        require_once $path;
    }
});

/**
 * Reset mutable stubs between tests.
 */
function bx_imshop_test_reset(): void
{
    \Bitrix\Main\Config\Option::reset();
    \Bitrix\Main\EventManager::reset();
    \Bitrix\Main\Loader::reset();
    \Bitrix\Main\Application::reset();
    \Bitrix\Catalog\ProductTable::reset();
    \Bitrix\Main\UserPhoneAuthTable::reset();
    unset($_SERVER['REQUEST_METHOD'], $_SERVER['REDIRECT_HTTP_AUTHORIZATION'], $_SERVER['HTTP_AUTHORIZATION']);
}
