<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

/**
 * Shared page chrome. Pages set $pageTitle and $activeNav before including.
 */
$pageTitle = $pageTitle ?? 'Jira Timesheet';
$activeNav = $activeNav ?? '';

/** Mark the active nav link. */
function navActive(string $name, string $active): string
{
    return $name === $active ? ' active' : '';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($pageTitle) ?></title>

    <!-- Bootstrap 5 + Bootstrap Icons (CDN) -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/app.css" rel="stylesheet">
</head>
<body class="bg-body-tertiary">

<nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm">
    <div class="container-fluid">
        <a class="navbar-brand fw-semibold" href="index.php">
            <i class="bi bi-clock-history me-1"></i> Jira Timesheet
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="nav">
            <ul class="navbar-nav me-auto">
                <li class="nav-item">
                    <a class="nav-link<?= navActive('dashboard', $activeNav) ?>" href="index.php">
                        <i class="bi bi-speedometer2 me-1"></i>Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link<?= navActive('weekly', $activeNav) ?>" href="weekly.php">
                        <i class="bi bi-calendar-week me-1"></i>Weekly
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link<?= navActive('monthly', $activeNav) ?>" href="monthly.php">
                        <i class="bi bi-calendar-month me-1"></i>Monthly
                    </a>
                </li>
            </ul>
            <span class="navbar-text text-white-50 small">
                <i class="bi bi-shield-lock me-1"></i>Read-only
            </span>
        </div>
    </div>
</nav>

<div id="alert-zone" class="container-fluid mt-3"></div>

<main class="container-fluid py-3">
