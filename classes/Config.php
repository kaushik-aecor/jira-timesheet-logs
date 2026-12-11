<?php
declare(strict_types=1);

/**
 * Loads config.php once and exposes typed accessors with dot notation.
 *
 * Usage:
 *   Config::get('jira.base_url');
 *   Config::get('cache.enabled', false);
 */
final class Config
{
    /** @var array<string,mixed>|null */
    private static ?array $data = null;

    /** Load (and memoise) the config array from config.php. */
    private static function load(): array
    {
        if (self::$data === null) {
            $path = dirname(__DIR__) . '/config.php';
            if (!is_file($path)) {
                throw new RuntimeException('config.php not found. Copy and edit it first.');
            }
            self::$data = require $path;
        }
        return self::$data;
    }

    /**
     * Fetch a value using dot notation, e.g. "cache.db.host".
     *
     * @param mixed $default returned when the key is absent
     * @return mixed
     */
    public static function get(string $key, $default = null)
    {
        $value = self::load();
        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }
        return $value;
    }
}
