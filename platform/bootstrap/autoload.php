<?php
declare(strict_types=1);

/**
 * DCP PSR-4-style autoloader for the new namespaced architecture.
 * Legacy global classes remain explicitly loaded during the migration.
 */
spl_autoload_register(static function (string $class): void {
    $prefix = 'Dcp\\';
    if (!str_starts_with($class, $prefix)) return;
    $relative = substr($class, strlen($prefix));
    $file = dirname(__DIR__) . '/app/' . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';
    if (is_file($file)) require_once $file;
});
