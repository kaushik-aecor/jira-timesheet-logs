/* Monthly report: worklogs grouped by date, AJAX filtering, navigation, export. */
(function () {
    'use strict';

    let currentDate = firstOfThisMonth();

    function firstOfThisMonth() {
        const d = new Date();
        return d.toISOString().slice(0, 7) + '-01';
    }

    function shiftMonths(iso, months) {
        const d = new Date(iso + 'T00:00:00');
        d.setMonth(d.getMonth() + months, 1);
        return d.toISOString().slice(0, 10);
    }

    function params() {
        const form = document.getElementById('filter-form');
        return Object.assign({ type: 'monthly', date: currentDate }, App.readFilters(form));
    }

    function render(report) {
        const today = report.today;
        const cols = 4; // Ticket, Summary, Hours, Comment

        let head = '<thead><tr>' +
            '<th class="sticky-col">Ticket</th>' +
            '<th>Summary</th>' +
            '<th class="num">Hours</th>' +
            '<th>Comment</th></tr></thead>';

        let body = '<tbody>';
        if (report.groups.length === 0) {
            body += '<tr><td colspan="' + cols + '" class="text-center text-muted py-4">No worklogs for this month.</td></tr>';
        }
        report.groups.forEach(function (group) {
            const todayCls = group.date === today ? ' is-today' : '';
            body += '<tr class="date-group' + todayCls + '"><th colspan="' + cols + '" class="sticky-col">' +
                '<i class="bi bi-calendar-day me-1"></i>' + App.esc(group.label) + '</th></tr>';

            group.rows.forEach(function (row) {
                body += '<tr>' +
                    '<th class="sticky-col"><span class="fw-semibold">' +
                    App.ticketLink(row.url, row.ticket) + '</span><br>' +
                    App.statusBadge(row.status) + '</th>' +
                    '<td class="text-truncate" style="max-width:320px" title="' + App.esc(row.summary) + '">' +
                    App.ticketLink(row.url, row.summary) + '</td>' +
                    '<td class="num">' + Number(row.hours).toFixed(2) + '</td>' +
                    '<td class="text-truncate" style="max-width:360px" title="' + App.esc(row.comment) + '">' +
                    App.esc(row.comment) + '</td></tr>';
            });

            body += '<tr class="table-light"><th class="sticky-col text-end">Daily Total</th>' +
                '<td></td><td class="num fw-semibold">' + Number(group.dailyTotal).toFixed(2) + '</td><td></td></tr>';
        });
        body += '</tbody>';

        let foot = '<tfoot><tr><th class="sticky-col">Monthly Total</th><td></td>' +
            '<th class="num">' + Number(report.monthlyTotal).toFixed(2) + '</th><td></td></tr></tfoot>';

        document.getElementById('report-zone').innerHTML =
            '<table class="timesheet">' + head + body + foot + '</table>';
        document.getElementById('range-label').textContent = report.label;
    }

    async function load() {
        App.clearAlerts();
        const zone = document.getElementById('report-zone');
        zone.innerHTML = '<div class="p-5 text-center text-muted">' +
            '<div class="spinner-border text-primary"></div><div class="mt-2">Loading worklogs…</div></div>';
        try {
            const report = await App.api(params());
            currentDate = report.monthStart;
            render(report);
        } catch (e) {
            zone.innerHTML = '';
            App.alert('Could not load monthly report: ' + e.message);
        }
    }

    function initDateFromUrl() {
        const url = new URLSearchParams(window.location.search);
        const nav = url.get('nav');
        if (url.get('date')) { currentDate = url.get('date'); }
        else if (nav === 'prev') { currentDate = shiftMonths(firstOfThisMonth(), -1); }
        else if (nav === 'next') { currentDate = shiftMonths(firstOfThisMonth(), 1); }
    }

    document.addEventListener('DOMContentLoaded', function () {
        initDateFromUrl();
        document.getElementById('f-month').value = currentDate.slice(0, 7);
        App.loadFilterOptions();

        document.getElementById('filter-form').addEventListener('submit', function (e) {
            e.preventDefault();
            const picked = document.getElementById('f-month').value;
            if (picked) { currentDate = picked + '-01'; }
            load();
        });

        document.getElementById('reset-btn').addEventListener('click', function () {
            setTimeout(function () {
                currentDate = firstOfThisMonth();
                document.getElementById('f-month').value = currentDate.slice(0, 7);
                load();
            }, 0);
        });

        document.querySelectorAll('[data-nav]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const nav = btn.getAttribute('data-nav');
                if (nav === 'prev') { currentDate = shiftMonths(currentDate, -1); }
                else if (nav === 'next') { currentDate = shiftMonths(currentDate, 1); }
                else { currentDate = firstOfThisMonth(); }
                document.getElementById('f-month').value = currentDate.slice(0, 7);
                load();
            });
        });

        document.querySelectorAll('[data-export]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                App.download(params(), btn.getAttribute('data-export'));
            });
        });

        load();
    });
})();
