</main>

<footer class="container-fluid py-4 text-center text-muted small">
    <hr>
    Jira Timesheet Dashboard &middot; Read-only reporting &middot; <?= date('Y') ?>
</footer>

<!-- Bootstrap bundle (includes Popper) -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/app.js"></script>
<?php if (!empty($pageScript)): ?>
<script src="assets/js/<?= htmlspecialchars($pageScript) ?>"></script>
<?php endif; ?>
</body>
</html>
