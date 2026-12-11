<?php
declare(strict_types=1);

/**
 * AJAX + export endpoint. All filtering and report rendering data flows through
 * here so pages can refresh without a full reload.
 *
 * Query params:
 *   type   = dashboard | weekly | monthly | filters   (required)
 *   date   = any date inside the target week/month (Y-m-d, defaults to today)
 *   format = json (default) | csv | md | xlsx          (export formats)
 *   project, status, search = optional filters
 *
 * JSON responses are shaped { ok: bool, data?: ..., error?: string }.
 */

require __DIR__ . '/../includes/bootstrap.php';

$type   = $_GET['type']   ?? 'dashboard';
$date   = $_GET['date']   ?? date('Y-m-d');
$format = $_GET['format'] ?? 'json';

$filters = [
    'project' => $_GET['project'] ?? '',
    'status'  => $_GET['status']  ?? '',
    'search'  => $_GET['search']  ?? '',
];

// Validate the supplied date; fall back to today on anything malformed.
$d = DateTime::createFromFormat('Y-m-d', (string) $date);
if (!$d || $d->format('Y-m-d') !== $date) {
    $date = date('Y-m-d');
}

try {
    $service = ReportService::create();

    switch ($type) {
        case 'weekly':
            $report = $service->getWeeklyReport($date, $filters);
            handleOutput('weekly', $report, $format);
            break;

        case 'monthly':
            $report = $service->getMonthlyReport($date, $filters);
            handleOutput('monthly', $report, $format);
            break;

        case 'filters':
            jsonResponse(true, $service->getFilterOptions());
            break;

        case 'dashboard':
        default:
            jsonResponse(true, $service->getDashboardStats($filters));
            break;
    }
} catch (Throwable $e) {
    jsonResponse(false, null, $e->getMessage());
}

/**
 * Render a report either as JSON (for the UI) or as a downloadable export.
 */
function handleOutput(string $type, array $report, string $format): void
{
    if ($format === 'json') {
        jsonResponse(true, $report);
        return;
    }

    $table = $type === 'weekly'
        ? Exporter::weeklyTable($report)
        : Exporter::monthlyTable($report);

    $base = $type === 'weekly'
        ? 'weekly-timesheet-' . ($report['weekStart'] ?? date('Y-m-d'))
        : 'monthly-timesheet-' . ($report['monthStart'] ?? date('Y-m'));

    switch ($format) {
        case 'csv':
            Exporter::csv($table, $base);
            break;
        case 'md':
            Exporter::markdown($table, $base);
            break;
        case 'xlsx':
            Exporter::xlsx($table, $base);
            break;
        default:
            jsonResponse(false, null, 'Unknown export format: ' . $format);
            return;
    }
    exit;
}

/** Emit a JSON envelope and stop. */
function jsonResponse(bool $ok, $data = null, ?string $error = null): void
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok'    => $ok,
        'data'  => $data,
        'error' => $error,
    ]);
    exit;
}
