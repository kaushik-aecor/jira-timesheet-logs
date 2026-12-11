<?php
declare(strict_types=1);

/**
 * Turns raw Jira data into the structures the dashboard / reports render.
 *
 * It loads assigned issues and their worklogs ONCE per date range (optionally
 * cached), then performs all weekly / monthly / dashboard aggregation in PHP.
 * Filters (project, status, ticket search) are applied in-memory so changing a
 * filter never triggers another round-trip to Jira.
 *
 * New report types (sprint, project, user, charts) can be added as further
 * public methods that reuse loadEntries().
 */
final class ReportService
{
    private JiraClient $jira;
    private Cache $cache;
    private string $tz;

    /** @var array{accountId:string,email:string}|null */
    private ?array $identity = null;

    public function __construct(JiraClient $jira, Cache $cache)
    {
        $this->jira = $jira;
        $this->cache = $cache;
        $this->tz = (string) Config::get('timezone', 'UTC');
    }

    public static function create(): self
    {
        return new self(JiraClient::fromConfig(), new Cache());
    }

    // ---------------------------------------------------------------------
    // Public reports
    // ---------------------------------------------------------------------

    /**
     * Weekly timesheet: tickets x weekdays (Mon–Fri), with daily and weekly totals.
     *
     * @param array<string,string> $filters
     */
    public function getWeeklyReport(string $anyDateInWeek, array $filters = []): array
    {
        $monday = $this->mondayOf($anyDateInWeek);
        $friday = $monday->modify('+4 days');

        $data = $this->loadEntries($monday->format('Y-m-d'), $friday->format('Y-m-d'), $filters);

        // Weekday column scaffold.
        $days = [];
        for ($i = 0; $i < 5; $i++) {
            $d = $monday->modify("+{$i} days");
            $days[] = [
                'date'  => $d->format('Y-m-d'),
                'label' => $d->format('D'),       // Mon, Tue …
                'short' => $d->format('d M'),      // 22 Jun
                'full'  => $d->format('D, d M'),
            ];
        }

        // ticketKey => [date => hours]
        $matrix = [];
        $ticketMeta = [];
        foreach ($data['entries'] as $e) {
            $key = $e['issueKey'];
            $ticketMeta[$key] = $data['issues'][$key] ?? $this->fallbackMeta($key);
            $matrix[$key][$e['date']] = ($matrix[$key][$e['date']] ?? 0) + $e['hours'];
        }

        $rows = [];
        $dailyTotals = array_fill_keys(array_column($days, 'date'), 0.0);
        $weeklyTotal = 0.0;

        foreach ($matrix as $key => $perDay) {
            $cells = [];
            $rowTotal = 0.0;
            foreach ($days as $day) {
                $h = round($perDay[$day['date']] ?? 0, 2);
                $cells[$day['date']] = $h;
                $rowTotal += $h;
                $dailyTotals[$day['date']] += $h;
            }
            $weeklyTotal += $rowTotal;
            $rows[] = [
                'ticket'  => $key,
                'url'     => $this->issueUrl($key),
                'summary' => $ticketMeta[$key]['summary'],
                'status'  => $ticketMeta[$key]['status'],
                'project' => $ticketMeta[$key]['project'],
                'cells'   => $cells,
                'total'   => round($rowTotal, 2),
            ];
        }

        // Sort by total descending for a useful default ordering.
        usort($rows, static fn($a, $b) => $b['total'] <=> $a['total']);

        return [
            'type'        => 'weekly',
            'weekStart'   => $monday->format('Y-m-d'),
            'weekEnd'     => $friday->format('Y-m-d'),
            'label'       => $monday->format('d M') . ' – ' . $friday->format('d M Y'),
            'days'        => $days,
            'rows'        => $rows,
            'dailyTotals' => array_map(static fn($v) => round($v, 2), $dailyTotals),
            'weeklyTotal' => round($weeklyTotal, 2),
            'today'       => (new DateTimeImmutable('now', new DateTimeZone($this->tz)))->format('Y-m-d'),
        ];
    }

    /**
     * Monthly timesheet: one row per worklog grouped by date, plus daily totals
     * and a monthly total.
     *
     * @param array<string,string> $filters
     */
    public function getMonthlyReport(string $anyDateInMonth, array $filters = []): array
    {
        $first = $this->firstOfMonth($anyDateInMonth);
        $last = $first->modify('last day of this month');

        $data = $this->loadEntries($first->format('Y-m-d'), $last->format('Y-m-d'), $filters);

        // Group entries by date.
        $byDate = [];
        foreach ($data['entries'] as $e) {
            $byDate[$e['date']][] = $e;
        }
        ksort($byDate);

        $groups = [];
        $monthlyTotal = 0.0;
        foreach ($byDate as $date => $entries) {
            $dayTotal = 0.0;
            $rows = [];
            foreach ($entries as $e) {
                $meta = $data['issues'][$e['issueKey']] ?? $this->fallbackMeta($e['issueKey']);
                $dayTotal += $e['hours'];
                $rows[] = [
                    'date'    => $date,
                    'ticket'  => $e['issueKey'],
                    'url'     => $this->issueUrl($e['issueKey']),
                    'summary' => $meta['summary'],
                    'status'  => $meta['status'],
                    'project' => $meta['project'],
                    'hours'   => $e['hours'],
                    'comment' => $e['comment'],
                ];
            }
            $monthlyTotal += $dayTotal;
            $groups[] = [
                'date'      => $date,
                'label'     => (new DateTimeImmutable($date))->format('d M (D)'),
                'rows'      => $rows,
                'dailyTotal' => round($dayTotal, 2),
            ];
        }

        return [
            'type'         => 'monthly',
            'monthStart'   => $first->format('Y-m-d'),
            'monthEnd'     => $last->format('Y-m-d'),
            'label'        => $first->format('F Y'),
            'groups'       => $groups,
            'monthlyTotal' => round($monthlyTotal, 2),
            'today'        => (new DateTimeImmutable('now', new DateTimeZone($this->tz)))->format('Y-m-d'),
        ];
    }

    /**
     * High-level numbers for the dashboard cards.
     *
     * @param array<string,string> $filters
     */
    public function getDashboardStats(array $filters = []): array
    {
        $tz = new DateTimeZone($this->tz);
        $today = new DateTimeImmutable('now', $tz);

        $weekStart = $this->mondayOf($today->format('Y-m-d'));
        $weekEnd   = $weekStart->modify('+6 days');
        $monthStart = $this->firstOfMonth($today->format('Y-m-d'));
        $monthEnd   = $monthStart->modify('last day of this month');

        // Load the union of [week] and [month] in a single fetch.
        $from = min($weekStart, $monthStart)->format('Y-m-d');
        $to   = max($weekEnd, $monthEnd)->format('Y-m-d');
        $data = $this->loadEntries($from, $to, $filters);

        $weekHours = 0.0;
        $monthHours = 0.0;
        $weekTickets = [];
        $monthWorklogs = 0;

        $ws = $weekStart->format('Y-m-d');
        $we = $weekEnd->format('Y-m-d');
        $ms = $monthStart->format('Y-m-d');
        $me = $monthEnd->format('Y-m-d');

        $monthTickets = [];
        foreach ($data['entries'] as $e) {
            if ($e['date'] >= $ms && $e['date'] <= $me) {
                $monthHours += $e['hours'];
                $monthWorklogs++;
                $monthTickets[$e['issueKey']] = true;
            }
            if ($e['date'] >= $ws && $e['date'] <= $we) {
                $weekHours += $e['hours'];
                $weekTickets[$e['issueKey']] = true;
            }
        }

        return [
            'weekHours'     => round($weekHours, 2),
            'monthHours'    => round($monthHours, 2),
            'ticketCount'   => count($monthTickets),
            'weekTickets'   => count($weekTickets),
            'worklogCount'  => $monthWorklogs,
            'weekLabel'     => $weekStart->format('d M') . ' – ' . $weekEnd->format('d M'),
            'monthLabel'    => $monthStart->format('F Y'),
        ];
    }

    /**
     * Distinct projects and statuses across tickets the user has logged work on
     * recently — powers the filter dropdowns (covers non-assigned tickets too).
     */
    public function getFilterOptions(): array
    {
        $tz = new DateTimeZone($this->tz);
        $today = new DateTimeImmutable('now', $tz);
        $from = $today->modify('-120 days')->format('Y-m-d');
        $to   = $today->modify('+7 days')->format('Y-m-d');

        $cacheKey = 'filteropts:' . $this->identityKey() . ":{$from}:{$to}";
        $issues = $this->cache->get($cacheKey);
        if (!is_array($issues)) {
            $issues = $this->jira->getMyWorklogIssues($from, $to);
            $this->cache->set($cacheKey, $issues);
        }

        $projects = [];
        $statuses = [];
        foreach ($issues as $issue) {
            if ($issue['project'] !== '') {
                $projects[$issue['project']] = true;
            }
            if ($issue['status'] !== '') {
                $statuses[$issue['status']] = true;
            }
        }
        $projectNames = array_keys($projects);
        $statusNames = array_keys($statuses);
        sort($projectNames);
        sort($statusNames);

        return ['projects' => $projectNames, 'statuses' => $statusNames];
    }

    // ---------------------------------------------------------------------
    // Data loading (single round trip per range, optionally cached)
    // ---------------------------------------------------------------------

    /**
     * Load every worklog entry (by the configured user) inside [$from, $to],
     * along with metadata for the parent issues. Filters are applied here.
     *
     * @param array<string,string> $filters
     * @return array{issues:array<string,array{summary:string,status:string,project:string,projectKey:string}>,entries:array<int,array<string,mixed>>}
     */
    private function loadEntries(string $from, string $to, array $filters): array
    {
        $raw = $this->loadRawRange($from, $to);

        $project = trim($filters['project'] ?? '');
        $status  = trim($filters['status'] ?? '');
        $search  = strtolower(trim($filters['search'] ?? ''));

        $issues = [];
        $entries = [];

        foreach ($raw['entries'] as $e) {
            $meta = $raw['issues'][$e['issueKey']] ?? $this->fallbackMeta($e['issueKey']);

            if ($project !== '' && $meta['project'] !== $project) {
                continue;
            }
            if ($status !== '' && $meta['status'] !== $status) {
                continue;
            }
            if ($search !== '') {
                $haystack = strtolower($e['issueKey'] . ' ' . $meta['summary']);
                if (strpos($haystack, $search) === false) {
                    continue;
                }
            }
            $entries[] = $e;
            $issues[$e['issueKey']] = $meta;
        }

        return ['issues' => $issues, 'entries' => $entries];
    }

    /**
     * Fetch (and cache) every issue the user logged work on in [$from, $to],
     * plus those in-range worklogs. This is the only method that actually hits
     * Jira for worklog data.
     *
     * Issues are discovered by worklog authorship (not assignment), so time
     * logged on tickets assigned to other people still appears in the report.
     */
    private function loadRawRange(string $from, string $to): array
    {
        $cacheKey = 'range:' . $this->identityKey() . ":{$from}:{$to}";
        $cached = $this->cache->get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $identity = $this->resolveIdentity();
        // Widen the JQL window by a day each side: worklogDate filters by the
        // Jira server day, but we bucket precisely by the configured timezone.
        $searchFrom = (new DateTimeImmutable($from))->modify('-1 day')->format('Y-m-d');
        $searchTo   = (new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d');
        $issues = $this->jira->getMyWorklogIssues($searchFrom, $searchTo);

        $issueMap = [];
        $entries = [];
        foreach ($issues as $issue) {
            $issueMap[$issue['key']] = [
                'summary'    => $issue['summary'],
                'status'     => $issue['status'],
                'project'    => $issue['project'],
                'projectKey' => $issue['projectKey'],
            ];

            $logs = $this->jira->getWorklogs(
                $issue['key'],
                $identity['accountId'],
                $identity['email'],
                $this->tz
            );
            foreach ($logs as $log) {
                if ($log['date'] >= $from && $log['date'] <= $to) {
                    $entries[] = $log;
                }
            }
        }

        $result = ['issues' => $issueMap, 'entries' => $entries];
        $this->cache->set($cacheKey, $result);
        return $result;
    }

    /** @return array{accountId:string,email:string} */
    private function resolveIdentity(): array
    {
        if ($this->identity !== null) {
            return $this->identity;
        }
        $email = (string) Config::get('jira.email', '');
        $accountId = '';
        try {
            $me = $this->jira->getMyself();
            $accountId = (string) ($me['accountId'] ?? '');
            $email = (string) ($me['emailAddress'] ?? $email);
        } catch (Throwable $e) {
            // Fall back to the configured email for author matching.
        }
        return $this->identity = ['accountId' => $accountId, 'email' => $email];
    }

    private function identityKey(): string
    {
        $id = $this->resolveIdentity();
        return md5($id['accountId'] . '|' . $id['email']);
    }

    // ---------------------------------------------------------------------
    // Date helpers
    // ---------------------------------------------------------------------

    private function mondayOf(string $date): DateTimeImmutable
    {
        $d = new DateTimeImmutable($date, new DateTimeZone($this->tz));
        // ISO-8601: Monday = 1 … Sunday = 7
        $dow = (int) $d->format('N');
        return $d->modify('-' . ($dow - 1) . ' days')->setTime(0, 0);
    }

    private function firstOfMonth(string $date): DateTimeImmutable
    {
        return (new DateTimeImmutable($date, new DateTimeZone($this->tz)))
            ->modify('first day of this month')->setTime(0, 0);
    }

    /** Absolute Jira link for an issue, e.g. https://acme.atlassian.net/browse/RETSUP-135 */
    private function issueUrl(string $key): string
    {
        $base = rtrim((string) Config::get('jira.base_url', ''), '/');
        return $base === '' ? '' : $base . '/browse/' . rawurlencode($key);
    }

    /** @return array{summary:string,status:string,project:string,projectKey:string} */
    private function fallbackMeta(string $key): array
    {
        return ['summary' => $key, 'status' => 'Unknown', 'project' => 'Unknown', 'projectKey' => ''];
    }
}
