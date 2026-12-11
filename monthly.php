<?php
$pageTitle  = 'Monthly Report · Jira Timesheet';
$activeNav  = 'monthly';
$pageScript = 'monthly.js';
require __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <h1 class="h4 mb-0"><i class="bi bi-calendar-month me-2"></i>Monthly Report</h1>
    <div class="btn-group">
        <button class="btn btn-outline-success btn-sm" data-export="xlsx"><i class="bi bi-file-earmark-excel me-1"></i>Excel</button>
        <button class="btn btn-outline-secondary btn-sm" data-export="csv"><i class="bi bi-filetype-csv me-1"></i>CSV</button>
        <button class="btn btn-outline-dark btn-sm" data-export="md"><i class="bi bi-markdown me-1"></i>Markdown</button>
    </div>
</div>

<!-- Filters -->
<div class="card border-0 shadow-sm rounded-3 mb-3">
    <div class="card-body">
        <form id="filter-form" class="row g-2 align-items-end">
            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label small mb-1">Month</label>
                <input type="month" class="form-control form-control-sm" name="month" id="f-month">
            </div>
            <div class="col-6 col-md-3 col-lg-3">
                <label class="form-label small mb-1">Project</label>
                <select class="form-select form-select-sm" name="project" id="f-project">
                    <option value="">All projects</option>
                </select>
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label small mb-1">Status</label>
                <select class="form-select form-select-sm" name="status" id="f-status">
                    <option value="">All statuses</option>
                </select>
            </div>
            <div class="col-6 col-md-3 col-lg-3">
                <label class="form-label small mb-1">Ticket search</label>
                <input type="search" class="form-control form-control-sm" name="search" id="f-search" placeholder="Key or summary…">
            </div>
            <div class="col-12 col-lg-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-fill"><i class="bi bi-funnel me-1"></i>Apply</button>
                <button type="reset" class="btn btn-outline-secondary btn-sm" id="reset-btn"><i class="bi bi-arrow-counterclockwise"></i></button>
            </div>
        </form>
    </div>
</div>

<!-- Month navigation -->
<div class="d-flex flex-wrap justify-content-between align-items-center mb-2 gap-2">
    <div class="btn-group">
        <button class="btn btn-outline-secondary btn-sm" data-nav="prev"><i class="bi bi-chevron-left"></i> Previous</button>
        <button class="btn btn-outline-secondary btn-sm" data-nav="current">Current Month</button>
        <button class="btn btn-outline-secondary btn-sm" data-nav="next">Next <i class="bi bi-chevron-right"></i></button>
    </div>
    <span class="badge text-bg-light fs-6 border" id="range-label">&nbsp;</span>
</div>

<!-- Report -->
<div class="card border-0 shadow-sm rounded-3">
    <div class="card-body p-0">
        <div id="report-zone" class="table-responsive sticky-table-wrap">
            <div class="p-5 text-center text-muted" id="loading">
                <div class="spinner-border text-primary" role="status"></div>
                <div class="mt-2">Loading worklogs…</div>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
