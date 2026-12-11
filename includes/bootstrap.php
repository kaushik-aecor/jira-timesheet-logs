<?php
declare(strict_types=1);

/**
 * Shared bootstrap: PSR-style autoloader for /classes and global error setup.
 * Every entry point (pages + API) requires this first.
 */

spl_autoload_register(static function (string $class): void {
    $file = dirname(__DIR__) . '/classes/' . $class . '.php';
    if (is_file($file)) {
        require $file;
    }
});

// Apply the configured timezone app-wide so date math is consistent.
date_default_timezone_set((string) Config::get('timezone', 'UTC'));
