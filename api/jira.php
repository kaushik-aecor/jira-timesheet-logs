<?php
declare(strict_types=1);

/**
 * Low-level, read-only Jira passthrough — handy for diagnostics and for future
 * features that need raw Jira data without report aggregation.
 *
 * Query params:
 *   action = ping | myself | issues   (default: ping)
 *
 * Only whitelisted, GET-style actions are exposed. The application never
 * writes to Jira.
 */

require __DIR__ . '/../includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

$action = $_GET['action'] ?? 'ping';

try {
    $jira = JiraClient::fromConfig();

    switch ($action) {
        case 'myself':
            $data = $jira->getMyself();
            break;

        case 'issues':
            $data = $jira->getAssignedIssues();
            break;

        case 'ping':
        default:
            // Lightweight connectivity + auth check.
            $me = $jira->getMyself();
            $data = [
                'connected'   => true,
                'accountId'   => $me['accountId'] ?? null,
                'displayName' => $me['displayName'] ?? null,
            ];
            break;
    }

    echo json_encode(['ok' => true, 'data' => $data]);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'data' => null, 'error' => $e->getMessage()]);
}
