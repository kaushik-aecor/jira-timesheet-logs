<?php
declare(strict_types=1);

/**
 * Thin, read-only wrapper around the Jira Cloud REST API (v3).
 *
 * Responsibilities:
 *   - Perform authenticated GET requests using HTTP Basic auth
 *     (email + API token, as required by Atlassian Cloud).
 *   - Provide reusable, high-level methods (current user, assigned issues,
 *     worklogs) so callers never hand-build URLs.
 *
 * This class NEVER issues POST/PUT/DELETE — the application is read-only.
 *
 * Designed to be extended later (sprints, projects, users) by simply adding
 * new public methods that lean on the private get() helper.
 */
final class JiraClient
{
    private string $baseUrl;
    private string $authHeader;

    public function __construct(string $baseUrl, string $email, string $apiToken)
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        // Basic auth header used on every request.
        $this->authHeader = 'Basic ' . base64_encode($email . ':' . $apiToken);
    }

    /** Build a client straight from config.php values. */
    public static function fromConfig(): self
    {
        return new self(
            (string) Config::get('jira.base_url'),
            (string) Config::get('jira.email'),
            (string) Config::get('jira.api_token')
        );
    }

    // ---------------------------------------------------------------------
    // High level API
    // ---------------------------------------------------------------------

    /**
     * Current authenticated user (used to filter worklogs to "me").
     *
     * @return array{accountId:string,emailAddress?:string,displayName?:string}
     */
    public function getMyself(): array
    {
        return $this->get('/rest/api/3/myself');
    }

    /**
     * Fetch issues assigned to the current user.
     *
     * Returns a normalised list: each entry has key, summary, status, project.
     * Handles pagination automatically and works against both the modern
     * `/search/jql` endpoint and the legacy `/search` endpoint.
     *
     * @param string|null $extraJql additional JQL ANDed onto the base clause
     * @return array<int,array{key:string,summary:string,status:string,project:string,projectKey:string}>
     */
    public function getAssignedIssues(?string $extraJql = null): array
    {
        $jql = 'assignee = currentUser()';
        if ($extraJql !== null && trim($extraJql) !== '') {
            $jql .= ' AND (' . $extraJql . ')';
        }
        $jql .= ' ORDER BY updated DESC';

        return $this->normaliseIssues($this->searchIssues($jql, ['summary', 'status', 'project']));
    }

    /**
     * Fetch every issue the current user logged work on within a date range.
     *
     * This is what drives the timesheet: a worklog belongs in your report
     * because YOU logged it, regardless of who the issue is assigned to.
     * JQL's worklogDate filters by the Jira server day, so callers should pass
     * a slightly widened range and re-filter precisely in PHP.
     *
     * @return array<int,array{key:string,summary:string,status:string,project:string,projectKey:string}>
     */
    public function getMyWorklogIssues(string $from, string $to): array
    {
        $jql = sprintf(
            "worklogAuthor = currentUser() AND worklogDate >= '%s' AND worklogDate <= '%s' ORDER BY updated DESC",
            $from,
            $to
        );
        return $this->normaliseIssues($this->searchIssues($jql, ['summary', 'status', 'project']));
    }

    /**
     * Reduce raw Jira issue objects to the flat shape the app uses.
     *
     * @param array<int,array<string,mixed>> $issues
     * @return array<int,array{key:string,summary:string,status:string,project:string,projectKey:string}>
     */
    private function normaliseIssues(array $issues): array
    {
        $normalised = [];
        foreach ($issues as $issue) {
            $f = $issue['fields'] ?? [];
            $normalised[] = [
                'key'        => (string) ($issue['key'] ?? ''),
                'summary'    => (string) ($f['summary'] ?? ''),
                'status'     => (string) ($f['status']['name'] ?? 'Unknown'),
                'project'    => (string) ($f['project']['name'] ?? 'Unknown'),
                'projectKey' => (string) ($f['project']['key'] ?? ''),
            ];
        }
        return $normalised;
    }

    /**
     * Raw issue search with automatic pagination. Tries the current
     * `/rest/api/3/search/jql` endpoint first, falling back to the legacy
     * `/rest/api/3/search` endpoint if the modern one is unavailable.
     *
     * @param string[] $fields
     * @return array<int,array<string,mixed>>
     */
    public function searchIssues(string $jql, array $fields): array
    {
        try {
            return $this->searchViaJqlEndpoint($jql, $fields);
        } catch (RuntimeException $e) {
            // Older Jira instances (or permission quirks) — try the legacy route.
            return $this->searchViaLegacyEndpoint($jql, $fields);
        }
    }

    /**
     * Worklogs for a single issue, filtered to a specific author/date range.
     *
     * @return array<int,array{
     *   id:string, issueKey:string, author:string, accountId:string,
     *   started:string, date:string, seconds:int, hours:float, comment:string
     * }>
     */
    public function getWorklogs(string $issueKey, ?string $accountId, ?string $email, string $tz): array
    {
        $response = $this->get('/rest/api/3/issue/' . rawurlencode($issueKey) . '/worklog');
        $worklogs = $response['worklogs'] ?? [];

        $timezone = new DateTimeZone($tz);
        $result = [];
        foreach ($worklogs as $log) {
            $author = $log['author'] ?? [];
            // Only keep worklogs created by the configured user.
            if (!$this->isConfiguredAuthor($author, $accountId, $email)) {
                continue;
            }
            $startedRaw = (string) ($log['started'] ?? '');
            $started = $this->parseJiraDate($startedRaw, $timezone);
            $seconds = (int) ($log['timeSpentSeconds'] ?? 0);

            $result[] = [
                'id'        => (string) ($log['id'] ?? ''),
                'issueKey'  => $issueKey,
                'author'    => (string) ($author['displayName'] ?? ''),
                'accountId' => (string) ($author['accountId'] ?? ''),
                'started'   => $startedRaw,
                'date'      => $started !== null ? $started->format('Y-m-d') : '',
                'seconds'   => $seconds,
                'hours'     => round($seconds / 3600, 2),
                'comment'   => $this->extractText($log['comment'] ?? null),
            ];
        }
        return $result;
    }

    // ---------------------------------------------------------------------
    // Search endpoint variants
    // ---------------------------------------------------------------------

    private function searchViaJqlEndpoint(string $jql, array $fields): array
    {
        $issues = [];
        $nextPageToken = null;
        do {
            $query = [
                'jql'        => $jql,
                'fields'     => implode(',', $fields),
                'maxResults' => 100,
            ];
            if ($nextPageToken !== null) {
                $query['nextPageToken'] = $nextPageToken;
            }
            $page = $this->get('/rest/api/3/search/jql', $query);
            foreach (($page['issues'] ?? []) as $issue) {
                $issues[] = $issue;
            }
            $nextPageToken = $page['nextPageToken'] ?? null;
            $isLast = $page['isLast'] ?? true;
        } while (!$isLast && $nextPageToken !== null);

        return $issues;
    }

    private function searchViaLegacyEndpoint(string $jql, array $fields): array
    {
        $issues = [];
        $startAt = 0;
        do {
            $page = $this->get('/rest/api/3/search', [
                'jql'        => $jql,
                'fields'     => implode(',', $fields),
                'startAt'    => $startAt,
                'maxResults' => 100,
            ]);
            $batch = $page['issues'] ?? [];
            foreach ($batch as $issue) {
                $issues[] = $issue;
            }
            $total = (int) ($page['total'] ?? 0);
            $startAt += count($batch);
        } while ($startAt < $total && count($batch) > 0);

        return $issues;
    }

    // ---------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------

    /** Does this worklog author match the configured user? */
    private function isConfiguredAuthor(array $author, ?string $accountId, ?string $email): bool
    {
        if ($accountId !== null && $accountId !== '' && ($author['accountId'] ?? null) === $accountId) {
            return true;
        }
        if ($email !== null && $email !== '') {
            $authorEmail = strtolower((string) ($author['emailAddress'] ?? ''));
            if ($authorEmail !== '' && $authorEmail === strtolower($email)) {
                return true;
            }
        }
        // If we could resolve neither identifier, fall back to "keep it".
        return $accountId === null && $email === null;
    }

    private function parseJiraDate(string $raw, DateTimeZone $tz): ?DateTimeImmutable
    {
        if ($raw === '') {
            return null;
        }
        try {
            $dt = new DateTimeImmutable($raw);
            return $dt->setTimezone($tz);
        } catch (Exception $e) {
            return null;
        }
    }

    /**
     * Flatten a worklog comment to plain text.
     *
     * Jira v3 returns comments as Atlassian Document Format (a nested JSON
     * tree). We walk it collecting every "text" node. Strings (older shape)
     * are returned as-is.
     *
     * @param mixed $comment
     */
    private function extractText($comment): string
    {
        if ($comment === null) {
            return '';
        }
        if (is_string($comment)) {
            return trim($comment);
        }
        if (!is_array($comment)) {
            return '';
        }

        $parts = [];
        $walk = static function ($node) use (&$walk, &$parts): void {
            if (!is_array($node)) {
                return;
            }
            if (isset($node['text']) && is_string($node['text'])) {
                $parts[] = $node['text'];
            }
            if (isset($node['content']) && is_array($node['content'])) {
                foreach ($node['content'] as $child) {
                    $walk($child);
                }
            }
        };
        $walk($comment);

        return trim(implode(' ', $parts));
    }

    /**
     * Perform an authenticated GET request and decode the JSON response.
     *
     * @param array<string,mixed> $query
     * @return array<string,mixed>
     * @throws RuntimeException on transport or HTTP errors
     */
    private function get(string $path, array $query = []): array
    {
        $url = $this->baseUrl . $path;
        if ($query !== []) {
            $url .= '?' . http_build_query($query);
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => [
                'Authorization: ' . $this->authHeader,
                'Accept: application/json',
            ],
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);

        $body = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($errno !== 0) {
            throw new RuntimeException("Network error talking to Jira: {$error}");
        }
        if ($status < 200 || $status >= 300) {
            $hint = $this->describeStatus($status);
            throw new RuntimeException("Jira API returned HTTP {$status}{$hint}", $status);
        }

        $decoded = json_decode((string) $body, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Jira returned an unexpected (non-JSON) response.');
        }
        return $decoded;
    }

    private function describeStatus(int $status): string
    {
        return match ($status) {
            401 => ' — check your email / API token in config.php.',
            403 => ' — the account lacks permission for this resource.',
            404, 410 => ' — endpoint not found (Jira may have changed APIs).',
            429 => ' — rate limited by Jira, try again shortly.',
            default => '.',
        };
    }
}
