/* Dashboard: load the four stat cards from the API. */
(function () {
    'use strict';

    function setStat(name, value) {
        document.querySelectorAll('[data-stat="' + name + '"]').forEach(function (el) {
            el.textContent = value;
        });
    }

    async function load() {
        App.clearAlerts();
        try {
            const d = await App.api({ type: 'dashboard' });
            setStat('weekHours', Number(d.weekHours).toFixed(2));
            setStat('monthHours', Number(d.monthHours).toFixed(2));
            setStat('ticketCount', d.ticketCount);
            setStat('worklogCount', d.worklogCount);
            setStat('weekLabel', d.weekLabel);
            setStat('monthLabel', d.monthLabel);
        } catch (e) {
            App.alert('Could not load dashboard: ' + e.message);
            ['weekHours', 'monthHours', 'ticketCount', 'worklogCount'].forEach(function (k) {
                setStat(k, '—');
            });
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        load();
        const btn = document.getElementById('refresh-btn');
        if (btn) { btn.addEventListener('click', load); }
    });
})();
