# Jira Timesheet Dashboard (Read-Only)

A lightweight, dependency-free PHP app that reads your Jira Cloud worklogs and
shows weekly & monthly timesheet reports. **It never writes to Jira.**

## Stack
PHP 8.4 · Bootstrap 5 (CDN) · Bootstrap Icons · vanilla JS + Fetch API.
Optional MySQL caching. No Laravel / React / Vue / Node / Composer.

## Setup
1. Edit **`config.php`**:
   ```php
   'jira' => [
       'base_url'  => 'https://your-company.atlassian.net',
       'email'     => 'you@example.com',
       'api_token' => 'YOUR_API_TOKEN',
   ],
   ```
   Create a token at <https://id.atlassian.com/manage-profile/security/api-tokens>.
2. Set your `timezone` (used to bucket worklogs into days/weeks).
3. (Optional) Enable MySQL caching under `cache` — leave `enabled => false` to
   run fully against the live API. The cache table is created automatically.
4. Serve the folder (Laragon: <http://jira.test> or <http://localhost/jira>).

## Verify the connection
Open `api/jira.php?action=ping` — it returns your Jira account on success, or a
descriptive error (bad token, permissions, etc.).

## Pages
- `index.php` — dashboard cards (week hours, month hours, tickets, worklogs).
- `weekly.php` — ticket × weekday (Mon–Fri) matrix with daily/weekly totals.
- `monthly.php` — worklogs grouped by date with daily/monthly totals.

Filters (project, status, ticket search, week/month picker) apply via AJAX with
no page reload. Each report exports to **Excel (.xlsx)**, **CSV**, and **Markdown**.

## Structure
```
config.php              Jira + cache configuration
index.php               Dashboard
weekly.php / monthly.php Report pages
api/jira.php            Read-only Jira passthrough / connectivity check
api/report.php          AJAX data + export endpoint
includes/               bootstrap (autoloader) + header/footer chrome
classes/                Config, JiraClient, Cache, ReportService, Exporter
assets/css, assets/js   Styles + per-page vanilla JS
```

## Notes
- `JiraClient::searchIssues()` uses the modern `/rest/api/3/search/jql` endpoint
  and transparently falls back to the legacy `/rest/api/3/search` route.
- Worklogs are filtered to the configured user (by accountId, then email).
- Comments arrive as Atlassian Document Format and are flattened to plain text.

## Extending (future-ready)
Add new report types as methods on `ReportService` (sprint, project, user,
charts) — they reuse the cached `loadEntries()` fetch — and expose them through
`api/report.php`. New exports just produce the `{title, headers, rows}` shape
that `Exporter` already understands.
```
