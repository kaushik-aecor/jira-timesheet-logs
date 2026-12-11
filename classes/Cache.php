<?php
declare(strict_types=1);

/**
 * Optional PDO-backed cache for Jira payloads.
 *
 * Caching is fully optional: when cache.enabled is false (or the DB is
 * unreachable) every method degrades gracefully to a no-op, so the app keeps
 * working straight against the live API.
 *
 * The cache stores opaque JSON blobs keyed by a string, with a TTL. This keeps
 * Jira from being hit repeatedly for the same week/month within the TTL window.
 */
final class Cache
{
    private ?PDO $pdo = null;
    private bool $enabled;
    private int $ttl;

    public function __construct()
    {
        $this->enabled = (bool) Config::get('cache.enabled', false);
        $this->ttl = (int) Config::get('cache.ttl', 600);

        if ($this->enabled) {
            $this->connect();
        }
    }

    public function isEnabled(): bool
    {
        return $this->enabled && $this->pdo !== null;
    }

    /**
     * Fetch a cached value. Returns null on miss / expiry / disabled cache.
     *
     * @return mixed
     */
    public function get(string $key)
    {
        if (!$this->isEnabled()) {
            return null;
        }
        $stmt = $this->pdo->prepare(
            'SELECT payload FROM jira_cache WHERE cache_key = :k AND expires_at > :now LIMIT 1'
        );
        $stmt->execute([':k' => $key, ':now' => time()]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }
        return json_decode((string) $row['payload'], true);
    }

    /** Store a value under a key with the configured TTL. */
    public function set(string $key, $value): void
    {
        if (!$this->isEnabled()) {
            return;
        }
        $stmt = $this->pdo->prepare(
            'REPLACE INTO jira_cache (cache_key, payload, expires_at) VALUES (:k, :p, :e)'
        );
        $stmt->execute([
            ':k' => $key,
            ':p' => json_encode($value),
            ':e' => time() + $this->ttl,
        ]);
    }

    /** Connect with PDO + create the cache table if needed. Failures disable caching. */
    private function connect(): void
    {
        $db = Config::get('cache.db', []);
        try {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                $db['host'] ?? '127.0.0.1',
                (int) ($db['port'] ?? 3306),
                $db['database'] ?? '',
                $db['charset'] ?? 'utf8mb4'
            );
            $this->pdo = new PDO($dsn, $db['username'] ?? 'root', $db['password'] ?? '', [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
            $this->pdo->exec(
                'CREATE TABLE IF NOT EXISTS jira_cache (
                    cache_key  VARCHAR(191) NOT NULL PRIMARY KEY,
                    payload    LONGTEXT NOT NULL,
                    expires_at INT UNSIGNED NOT NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
            );
        } catch (Throwable $e) {
            // Caching is best-effort: disable it silently rather than break the app.
            $this->pdo = null;
            $this->enabled = false;
        }
    }
}
