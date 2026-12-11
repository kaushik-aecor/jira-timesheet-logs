<?php
$pageTitle = 'Dashboard · Jira Timesheet';
$activeNav  = 'dashboard';
$pageScript = 'dashboard.js';
require __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <h1 class="h4 mb-0"><i class="bi bi-speedometer2 me-2"></i>Dashboard</h1>
    <button id="refresh-btn" class="btn btn-outline-primary btn-sm">
        <i class="bi bi-arrow-clockwise me-1"></i>Refresh
    </button>
</div>

<!-- Stat cards -->
<div class="row g-3" id="stat-cards">
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="card stat-card border-0 shadow-sm rounded-3 h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="text-muted small text-uppercase">Hours This Week</div>
                        <div class="display-6 fw-semibold" data-stat="weekHours">–</div>
                        <div class="small text-muted" data-stat="weekLabel">&nbsp;</div>
                    </div>
                    <span class="stat-icon bg-primary-subtle text-primary"><i class="bi bi-clock"></i></span>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="card stat-card border-0 shadow-sm rounded-3 h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="text-muted small text-uppercase">Hours This Month</div>
                        <div class="display-6 fw-semibold" data-stat="monthHours">–</div>
                        <div class="small text-muted" data-stat="monthLabel">&nbsp;</div>
                    </div>
                    <span class="stat-icon bg-success-subtle text-success"><i class="bi bi-calendar-month"></i></span>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="card stat-card border-0 shadow-sm rounded-3 h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="text-muted small text-uppercase">Jira Tickets</div>
                        <div class="display-6 fw-semibold" data-stat="ticketCount">–</div>
                        <div class="small text-muted">Worked this month</div>
                    </div>
                    <span class="stat-icon bg-info-subtle text-info"><i class="bi bi-ticket-detailed"></i></span>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="card stat-card border-0 shadow-sm rounded-3 h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="text-muted small text-uppercase">Worklogs This Month</div>
                        <div class="display-6 fw-semibold" data-stat="worklogCount">–</div>
                        <div class="small text-muted">Logged entries</div>
                    </div>
                    <span class="stat-icon bg-warning-subtle text-warning"><i class="bi bi-journal-text"></i></span>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Quick navigation -->
<div class="row g-3 mt-1">
    <div class="col-12 col-lg-6">
        <div class="card border-0 shadow-sm rounded-3 h-100">
            <div class="card-body">
                <h2 class="h6 text-muted text-uppercase"><i class="bi bi-calendar-week me-1"></i>Weekly Report</h2>
                <p class="small text-muted mb-3">Tickets vs. weekdays (Mon–Fri) with daily and weekly totals.</p>
                <div class="btn-group" role="group">
                    <a class="btn btn-outline-secondary btn-sm" href="weekly.php?nav=prev"><i class="bi bi-chevron-left"></i> Previous Week</a>
                    <a class="btn btn-primary btn-sm" href="weekly.php">Current Week</a>
                    <a class="btn btn-outline-secondary btn-sm" href="weekly.php?nav=next">Next Week <i class="bi bi-chevron-right"></i></a>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12 col-lg-6">
        <div class="card border-0 shadow-sm rounded-3 h-100">
            <div class="card-body">
                <h2 class="h6 text-muted text-uppercase"><i class="bi bi-calendar-month me-1"></i>Monthly Report</h2>
                <p class="small text-muted mb-3">Every worklog grouped by date with daily and monthly totals.</p>
                <div class="btn-group" role="group">
                    <a class="btn btn-outline-secondary btn-sm" href="monthly.php?nav=prev"><i class="bi bi-chevron-left"></i> Previous Month</a>
                    <a class="btn btn-success btn-sm" href="monthly.php">Current Month</a>
                    <a class="btn btn-outline-secondary btn-sm" href="monthly.php?nav=next">Next Month <i class="bi bi-chevron-right"></i></a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
