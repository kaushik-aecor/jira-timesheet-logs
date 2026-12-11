/* Weekly report: ticket x weekday matrix, AJAX filtering, navigation, export. */
(function () {
    'use strict';

    let currentDate = isoToday();

    function isoToday() {
        return new Date().toISOString().slice(0, 10);
    }

    function shiftDays(iso, days) {
        const d = new Date(iso + 'T00:00:00');
        d.setDate(d.getDate() + days);
        return d.toISOString().slice(0, 10);
    }

    /** Build the current query params (date + active filters). */
    function params() {
        const form = document.getElementById('filter-form');
        return Object.assign({ type: 'weekly', date: currentDate }, App.readFilters(form));
    }

    function render(report) {
        const days = report.days;
        const today = report.today;

        let head = '<thead><tr><th class="sticky-col">Ticket</th>';
        days.forEach(function (day) {
            const cls = day.date === today ? ' is-today' : '';
            head += '<th class="num' + cls + '" title="' + App.esc(day.full) + '">' +
                App.esc(day.label) +
                '<div class="day-date fw-normal">' + App.esc(day.short) + '</div></th>';
        });
        head += '<th class="num">Weekly Total</th></tr></thead>';

        let body = '<tbody>';
        if (report.rows.length === 0) {
            body += '<tr><td colspan="' + (days.length + 2) +
                '" class="text-center text-muted py-4">No worklogs for this week.</td></tr>';
        }
        report.rows.forEach(function (row) {
            body += '<tr><th class="sticky-col">' +
                '<div class="fw-semibold">' + App.ticketLink(row.url, row.ticket) + '</div>' +
                '<div class="small text-muted text-truncate" style="max-width:240px" title="' +
                App.esc(row.summary) + '">' +
                App.ticketLink(row.url, row.summary, 'ticket-link-sub') + '</div></th>';
            days.forEach(function (day) {
                const cls = day.date === today ? ' is-today' : '';
                body += '<td class="num' + cls + '">' + App.hours(row.cells[day.date]) + '</td>';
            });
            body += '<td class="num fw-semibold">' + Number(row.total).toFixed(2) + '</td></tr>';
        });
        body += '</tbody>';

        let foot = '<tfoot><tr><th class="sticky-col">Daily Total</th>';
        days.forEach(function (day) {
            const cls = day.date === today ? ' is-today' : '';
            foot += '<th class="num' + cls + '">' + Number(report.dailyTotals[day.date] || 0).toFixed(2) + '</th>';
        });
        foot += '<th class="num">' + Number(report.weeklyTotal).toFixed(2) + '</th></tr></tfoot>';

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
            currentDate = report.weekStart; // normalise to the Monday
            render(report);
        } catch (e) {
            zone.innerHTML = '';
            App.alert('Could not load weekly report: ' + e.message);
        }
    }

    function initDateFromUrl() {
        const url = new URLSearchParams(window.location.search);
        const nav = url.get('nav');
        if (url.get('date')) { currentDate = url.get('date'); }
        else if (nav === 'prev') { currentDate = shiftDays(isoToday(), -7); }
        else if (nav === 'next') { currentDate = shiftDays(isoToday(), 7); }
    }

    document.addEventListener('DOMContentLoaded', function () {
        initDateFromUrl();
        document.getElementById('f-date').value = currentDate;
        App.loadFilterOptions();

        document.getElementById('filter-form').addEventListener('submit', function (e) {
            e.preventDefault();
            const picked = document.getElementById('f-date').value;
            if (picked) { currentDate = picked; }
            load();
        });

        document.getElementById('reset-btn').addEventListener('click', function () {
            setTimeout(function () {
                currentDate = isoToday();
                document.getElementById('f-date').value = currentDate;
                load();
            }, 0);
        });

        document.querySelectorAll('[data-nav]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const nav = btn.getAttribute('data-nav');
                if (nav === 'prev') { currentDate = shiftDays(currentDate, -7); }
                else if (nav === 'next') { currentDate = shiftDays(currentDate, 7); }
                else { currentDate = isoToday(); }
                document.getElementById('f-date').value = currentDate;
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
