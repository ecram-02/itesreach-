import '@fontsource-variable/inter';
import './bootstrap';
import ApexCharts from 'apexcharts';

window.ApexCharts = ApexCharts;

const ITESReach = {
    charts: new Map(),

    defaults() {
        return {
            chart: {
                fontFamily: "'Inter Variable', Inter, 'Instrument Sans', ui-sans-serif, system-ui, sans-serif",
                toolbar: { show: false },
                zoom: { enabled: false },
                parentHeightOffset: 0,
                animations: {
                    enabled: ! window.matchMedia('(prefers-reduced-motion: reduce)').matches,
                    speed: 320,
                },
            },
            grid: {
                borderColor: '#EEF2F7',
                strokeDashArray: 3,
                padding: { left: 5, right: 8, top: 2, bottom: 0 },
            },
            dataLabels: { enabled: false },
            legend: { show: false },
            tooltip: {
                theme: 'light',
                style: { fontSize: '11px', fontFamily: 'inherit' },
            },
            states: {
                hover: { filter: { type: 'lighten', value: 0.04 } },
                active: { filter: { type: 'none' } },
            },
        };
    },

    render(el, options) {
        if (! el || ! window.ApexCharts) return null;

        const key = el.id || el.dataset.chartId;

        if (key && this.charts.has(key)) {
            try { this.charts.get(key).destroy(); } catch (error) { /* already gone */ }
            this.charts.delete(key);
        }

        const base = this.defaults();
        const config = {
            ...base,
            ...options,
            chart: { ...base.chart, ...(options.chart || {}) },
            grid: { ...base.grid, ...(options.grid || {}) },
            tooltip: { ...base.tooltip, ...(options.tooltip || {}) },
        };

        const chart = new window.ApexCharts(el, config);
        chart.render();

        if (key) this.charts.set(key, chart);

        return chart;
    },

    update(key, options) {
        const chart = this.charts.get(key);
        if (! chart) return;
        chart.updateOptions(options, false, true, true);
    },
};

window.ITESReach = ITESReach;

const MOBILE_QUERY = '(max-width: 760px)';

const normalizeDataTable = (table) => {
    if (table.hasAttribute('data-no-normalize')) return;

    const headerRow = table.querySelector('thead tr');
    if (! headerRow) return;

    if (! headerRow.querySelector('.row-number-header')) {
        const numberHeader = document.createElement('th');
        numberHeader.className = 'row-number-header';
        numberHeader.textContent = '#';
        headerRow.prepend(numberHeader);
    }

    const rows = [...table.querySelectorAll('tbody tr:not(.empty-row)')];
    const tableRoles = new Map();

    rows.forEach((row, index) => {
        let numberCell = row.querySelector('.row-number-cell');

        if (! numberCell) {
            numberCell = document.createElement('td');
            numberCell.className = 'row-number-cell';
            row.prepend(numberCell);
        }

        numberCell.textContent = String(index + 1);

        const cells = [...row.children].filter((cell) => cell !== numberCell);
        const headerLabels = [...headerRow.children]
            .slice(1)
            .map((cell) => cell.textContent.trim().toLowerCase());

        const primaryHeader = headerLabels.findIndex((label) => /^(campaign|contact|template|user|email|name|school|week beginning|report date|when|group)$/.test(label));
        let primaryIndex = primaryHeader >= 0
            ? primaryHeader
            : cells.findIndex((cell) => cell.querySelector('.cell-title, .record-link, .record-identity'));

        if (primaryIndex < 0) primaryIndex = 0;

        const statusHeader = headerLabels.findIndex((label) => /^(status|event|reason)$/.test(label));
        let statusIndex = statusHeader >= 0
            ? statusHeader
            : cells.findIndex((cell, cellIndex) => cellIndex !== primaryIndex && cell.querySelector('.status-pill'));

        const actionsHeader = headerLabels.findIndex((label) => /^(actions?|details|open)$/.test(label));
        const actionIndex = actionsHeader >= 0
            ? actionsHeader
            : cells.findIndex((cell) => cell.classList.contains('row-actions'));

        const actionsCell = actionIndex >= 0 ? cells[actionIndex] : null;
        const hasActions = Boolean(actionsCell?.querySelector('a, button, form, .button'));

        if (! hasActions) statusIndex = statusIndex === actionIndex ? -1 : statusIndex;

        const extraIndexes = [];
        cells.forEach((cell, cellIndex) => {
            if ([primaryIndex, statusIndex, actionIndex].includes(cellIndex)) return;

            const label = headerLabels[cellIndex] ?? '';
            if (cell.classList.contains('mobile-show') || label === 'next email' || label === 'scheduled for') {
                extraIndexes.push(cellIndex);
            }
        });

        cells.forEach((cell, cellIndex) => {
            cell.classList.remove('mobile-primary', 'mobile-status', 'mobile-actions', 'mobile-extra', 'mobile-hidden');

            if (cellIndex === primaryIndex) cell.classList.add('mobile-primary');
            else if (cellIndex === statusIndex) cell.classList.add('mobile-status');
            else if (cellIndex === actionIndex && hasActions) cell.classList.add('mobile-actions');
            else if (extraIndexes.includes(cellIndex)) cell.classList.add('mobile-extra');
            else cell.classList.add('mobile-hidden');
        });

        if (hasActions && ! actionsCell.querySelector('.table-actions')) {
            const group = actionsCell.querySelector('.action-group');
            const wrapper = document.createElement('details');
            const summary = document.createElement('summary');
            const menu = document.createElement('div');

            wrapper.className = 'table-actions';
            summary.textContent = 'Actions';
            menu.className = 'table-actions-menu';

            wrapper.open = ! window.matchMedia(MOBILE_QUERY).matches;
            actionsCell.append(wrapper);
            wrapper.append(summary, menu);

            if (group) {
                group.replaceWith(wrapper);
                menu.append(group);
            } else {
                while (actionsCell.firstChild && actionsCell.firstChild !== wrapper) {
                    menu.append(actionsCell.firstChild);
                }
            }

            menu.querySelectorAll('a, button').forEach((action) => {
                const label = action.getAttribute('aria-label') || action.querySelector('.sr-only')?.textContent || action.textContent;

                if (label?.trim()) action.dataset.actionLabel = label.trim().split(/\s+/)[0];
            });
        }

        tableRoles.set(row, { primaryIndex, statusIndex, actionIndex: hasActions ? actionIndex : -1 });
    });

    const firstRoles = rows.length ? tableRoles.get(rows[0]) : null;

    [...headerRow.children].forEach((cell, index) => {
        cell.classList.remove('mobile-primary-header', 'mobile-status-header', 'mobile-actions-header', 'mobile-hidden-header');

        if (index === 0) {
            cell.classList.add('row-number-header');
            return;
        }

        if (! firstRoles) {
            cell.classList.add('mobile-hidden-header');
            return;
        }

        const cellIndex = index - 1;

        if (cellIndex === firstRoles.primaryIndex) cell.classList.add('mobile-primary-header');
        else if (cellIndex === firstRoles.statusIndex) cell.classList.add('mobile-status-header');
        else if (cellIndex === firstRoles.actionIndex) cell.classList.add('mobile-actions-header');
        else cell.classList.add('mobile-hidden-header');
    });

    const columns = headerRow.children.length;
    table.querySelectorAll('tbody tr.empty-row td[colspan]').forEach((cell) => {
        cell.colSpan = columns;
    });

    table.classList.add('is-normalized');
};

const syncTableActionMenus = () => {
    const isMobile = window.matchMedia(MOBILE_QUERY).matches;

    document.querySelectorAll('.data-table .table-actions').forEach((details) => {
        details.open = ! isMobile;
    });
};

const normalizeDataTables = () => {
    document.querySelectorAll('.data-table').forEach(normalizeDataTable);
    syncTableActionMenus();
};

let tableNormalizationQueued = false;
let tableObserver = null;

const scheduleTableNormalization = () => {
    if (tableNormalizationQueued) return;

    tableNormalizationQueued = true;
    window.requestAnimationFrame(() => {
        tableNormalizationQueued = false;
        tableObserver?.disconnect();
        normalizeDataTables();
        tableObserver?.observe(document.body, { childList: true, subtree: true });
    });
};

const setupResponsiveTables = () => {
    normalizeDataTables();

    if (tableObserver) return;

    tableObserver = new MutationObserver((mutations) => {
        const hasNewElements = mutations.some((mutation) => mutation.type === 'childList'
            && [...mutation.addedNodes].some((node) => node.nodeType === 1));

        if (hasNewElements) scheduleTableNormalization();
    });

    tableObserver.observe(document.body, { childList: true, subtree: true });
};

setupResponsiveTables();

document.addEventListener('click', (event) => {
    if (! window.matchMedia(MOBILE_QUERY).matches) return;

    document.querySelectorAll('.data-table details.table-actions[open]').forEach((details) => {
        if (! details.contains(event.target)) details.open = false;
    });
});

window.addEventListener('resize', syncTableActionMenus);

window.addEventListener('livewire:navigated', () => {
    ITESReach.charts.clear();
    setupResponsiveTables();
    scheduleTableNormalization();
});
