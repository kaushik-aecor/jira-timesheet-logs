/* Shared front-end helpers used by every page. Vanilla JS + Fetch API only. */
(function (window) {
    'use strict';

    const App = {
        /**
         * Call the report API and return the decoded JSON envelope.
         * @param {Object} params query string params
         */
        async api(params) {
            const qs = new URLSearchParams(params).toString();
            const res = await fetch('api/report.php?' + qs, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) {
                throw new Error('HTTP ' + res.status);
            }
            const json = await res.json();
            if (!json.ok) {
                throw new Error(json.error || 'Unknown error from Jira API.');
            }
            return json.data;
        },

        /** Trigger a file download for an export format. */
        download(params, format) {
            const merged = Object.assign({}, params, { format: format });
            const qs = new URLSearchParams(merged).toString();
            window.location.href = 'api/report.php?' + qs;
        },

        /** Show a dismissible Bootstrap alert. */
        alert(message, type) {
            type = type || 'danger';
            const zone = document.getElementById('alert-zone');
            if (!zone) { return; }
            zone.innerHTML =
                '<div class="alert alert-' + type + ' alert-dismissible fade show shadow-sm" role="alert">' +
                '<i class="bi bi-exclamation-triangle me-1"></i>' + App.esc(message) +
                '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
        },

        clearAlerts() {
            const zone = document.getElementById('alert-zone');
            if (zone) { zone.innerHTML = ''; }
        },

        /** Escape a string for safe HTML insertion. */
        esc(value) {
            return String(value === null || value === undefined ? '' : value)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        },

        /** Format an hours value; returns '0' styled muted when zero. */
        hours(value) {
            const n = Number(value) || 0;
            if (n === 0) { return '<span class="zero">0</span>'; }
            return n.toFixed(n % 1 === 0 ? 1 : 2);
        },

        /** Read the current filter form into a params object. */
        readFilters(form) {
            return {
                project: form.project ? form.project.value : '',
                status: form.status ? form.status.value : '',
                search: form.search ? form.search.value.trim() : ''
            };
        },

        /** Populate the project + status dropdowns from the API. */
        async loadFilterOptions() {
            try {
                const data = await App.api({ type: 'filters' });
                App.fillSelect('f-project', data.projects);
                App.fillSelect('f-status', data.statuses);
            } catch (e) {
                /* Non-fatal: the report will still load and surface any real error. */
            }
        },

        fillSelect(id, items) {
            const sel = document.getElementById(id);
            if (!sel || !Array.isArray(items)) { return; }
            items.forEach(function (item) {
                const opt = document.createElement('option');
                opt.value = item;
                opt.textContent = item;
                sel.appendChild(opt);
            });
        },

        /**
         * Render text as a link to the absolute Jira issue URL supplied by the API
         * (e.g. https://aecor.atlassian.net/browse/RETSUP-135). Falls back to plain
         * escaped text when the row carries no URL.
         */
        ticketLink(url, text, cls) {
            const label = App.esc(text);
            if (!url) { return label; }
            return '<a class="ticket-link' + (cls ? ' ' + cls : '') + '" href="' + App.esc(url) +
                '" target="_blank" rel="noopener" title="Open ' + App.esc(text) + ' in Jira">' +
                label + '</a>';
        },

        /** Status name -> bootstrap badge class. */
        statusBadge(status) {
            const s = (status || '').toLowerCase();
            let cls = 'text-bg-secondary';
            if (s.indexOf('done') !== -1 || s.indexOf('closed') !== -1 || s.indexOf('resolved') !== -1) {
                cls = 'text-bg-success';
            } else if (s.indexOf('progress') !== -1 || s.indexOf('review') !== -1) {
                cls = 'text-bg-primary';
            } else if (s.indexOf('block') !== -1) {
                cls = 'text-bg-danger';
            } else if (s.indexOf('to do') !== -1 || s.indexOf('open') !== -1 || s.indexOf('backlog') !== -1) {
                cls = 'text-bg-light border';
            }
            return '<span class="badge ' + cls + '">' + App.esc(status || 'Unknown') + '</span>';
        }
    };

    window.App = App;
})(window);
