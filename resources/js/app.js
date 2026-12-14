import '@fontsource-variable/inter';

let apexChartsPromise = null;

const loadApexCharts = () => {
    if (window.ApexCharts) return Promise.resolve(window.ApexCharts);

    if (! apexChartsPromise) {
        apexChartsPromise = import('./charts').then(({ default: ApexCharts }) => {
            window.ApexCharts = ApexCharts;
            return ApexCharts;
        });
    }

    return apexChartsPromise;
};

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

    async render(el, options) {
        if (! el) return null;

        const ApexCharts = await loadApexCharts();

        if (! ApexCharts || ! el.isConnected) return null;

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

        const chart = new ApexCharts(el, config);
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

const RESPONSE_LIVE_WINDOW = 3 * 60 * 1000;
const RESPONSE_REMINDER_AFTER = 3 * 60 * 1000;
const RESPONSE_LIVE_DURATION = 9000;
const RESPONSE_REMINDER_DURATION = 6000;

const readResponseState = (key) => {
    try {
        return JSON.parse(window.localStorage.getItem(key) || '{}') || {};
    } catch (error) {
        return {};
    }
};

window.responsePulse = (userId, initialCount = 0) => ({
    active: 0,
    count: initialCount,
    paused: false,
    carouselTimer: null,
    popup: null,
    queue: [],
    popupTimer: null,
    reminderTimers: [],
    storageKey: `ites-reach:response-pulse:${userId}`,
    state: { live: [], reminded: [], opened: [] },

    init() {
        this.state = { live: [], reminded: [], opened: [], ...readResponseState(this.storageKey) };
        this.startCarousel();
    },

    startCarousel() {
        this.stopCarousel();
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        if (this.count > 1) {
            this.carouselTimer = window.setInterval(() => {
                if (! this.paused) this.next();
            }, 5200);
        }
    },

    stopCarousel() {
        if (this.carouselTimer) window.clearInterval(this.carouselTimer);
        this.carouselTimer = null;
    },

    next() {
        if (! this.count) return;
        this.active = (this.active + 1) % this.count;
    },

    previous() {
        if (! this.count) return;
        this.active = (this.active - 1 + this.count) % this.count;
    },

    go(index) {
        if (! this.count) return;
        this.active = index % this.count;
        this.startCarousel();
    },

    saveState() {
        try {
            window.localStorage.setItem(this.storageKey, JSON.stringify(this.state));
        } catch (error) {
            // Storage can be unavailable in private windows; popups still work for this visit.
        }
    },

    has(list, id) {
        return (this.state[list] || []).includes(id);
    },

    mark(list, id) {
        this.state[list] = [...new Set([...(this.state[list] || []), id])];
        this.saveState();
    },

    scan(items) {
        if (! Array.isArray(items)) return;

        this.count = items.length;
        if (this.active >= this.count) this.active = 0;
        this.startCarousel();

        this.reminderTimers.forEach((timer) => window.clearTimeout(timer));
        this.reminderTimers = [];

        const pendingIds = new Set(items.filter((item) => item.needs_review).map((item) => item.id));
        this.queue = this.queue.filter((entry) => entry.type !== 'reminder' || pendingIds.has(entry.id));

        if (this.popup?.type === 'reminder' && ! pendingIds.has(this.popup.id)) {
            this.dismiss(false);
        }

        const now = Date.now();

        items.forEach((item) => {
            const received = Date.parse(item.received_at || '');
            const age = Number.isFinite(received) ? now - received : RESPONSE_LIVE_WINDOW;
            const isFresh = age >= 0 && age <= RESPONSE_LIVE_WINDOW;
            const liveSeen = this.has('live', item.id);
            const reminderSeen = this.has('reminded', item.id);
            const opened = this.has('opened', item.id);

            if (! liveSeen) {
                this.mark('live', item.id);
                if (isFresh) this.enqueue({ ...item, type: 'live' });
            }

            if (item.needs_review && ! opened && ! reminderSeen) {
                const dueIn = Number.isFinite(received)
                    ? received + RESPONSE_REMINDER_AFTER - now
                    : 1200;
                const delay = Math.max(1200, dueIn);

                const timer = window.setTimeout(() => {
                    this.mark('reminded', item.id);
                    if (! this.has('opened', item.id)) this.enqueue({ ...item, type: 'reminder' });
                }, Math.min(delay, 2147483000));

                this.reminderTimers.push(timer);
            }
        });
    },

    enqueue(item) {
        if (! item || ! item.id) return;

        if (this.popup && this.popup.id === item.id && this.popup.type === item.type) return;
        if (this.queue.some((entry) => entry.id === item.id && entry.type === item.type)) return;

        this.queue.push(item);

        if (! this.popup) this.showNext();
    },

    showNext() {
        this.clearPopupTimer();

        if (! this.queue.length) {
            this.popup = null;
            return;
        }

        this.popup = this.queue.shift();
        const duration = this.popup.type === 'reminder' ? RESPONSE_REMINDER_DURATION : RESPONSE_LIVE_DURATION;
        this.popupTimer = window.setTimeout(() => this.dismiss(false), duration);
    },

    dismiss(markOpened = false) {
        if (markOpened && this.popup) this.mark('opened', this.popup.id);
        this.clearPopupTimer();
        this.popup = null;
        window.setTimeout(() => this.showNext(), 260);
    },

    markResponseOpened(id) {
        this.mark('opened', id);
        this.queue = this.queue.filter((entry) => entry.id !== id);
        if (this.popup?.id === id) this.dismiss(false);
    },

    clearPopupTimer() {
        if (this.popupTimer) window.clearTimeout(this.popupTimer);
        this.popupTimer = null;
    },

    destroy() {
        this.stopCarousel();
        this.clearPopupTimer();
        this.reminderTimers.forEach((timer) => window.clearTimeout(timer));
        this.reminderTimers = [];
    },
});

window.campaignResponseCarousel = (initialCount = 0) => ({
    active: 0,
    count: initialCount,
    paused: false,
    timer: null,

    init() {
        this.start();
    },

    start() {
        this.stop();

        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        if (this.count < 2) return;

        this.timer = window.setInterval(() => {
            if (! this.paused) this.next();
        }, 6000);
    },

    stop() {
        if (this.timer) window.clearInterval(this.timer);
        this.timer = null;
    },

    next() {
        if (! this.count) return;
        this.active = (this.active + 1) % this.count;
    },

    previous() {
        if (! this.count) return;
        this.active = (this.active - 1 + this.count) % this.count;
    },

    go(index) {
        if (! this.count) return;
        this.active = index % this.count;
        this.start();
    },

    destroy() {
        this.stop();
    },
});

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

        const primaryHeader = headerLabels.findIndex((label) => /^(campaign|contact|user|email|name|school|week beginning|report date|when|group)$/.test(label));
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

const shouldNavigateInternally = (link, event) => {
    if (! link || event.defaultPrevented || event.button !== 0) return false;
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return false;
    if (link.target || link.hasAttribute('download') || link.dataset.noNavigate !== undefined) return false;

    // Livewire links manage their own navigation (and may prefetch on hover).
    if ([...link.attributes].some((attribute) => attribute.name.startsWith('wire:'))) return false;

    const href = link.getAttribute('href');

    if (! href || href.startsWith('#') || /^(mailto:|tel:|javascript:)/i.test(href)) return false;

    const url = new URL(link.href, window.location.href);

    if (url.origin !== window.location.origin) return false;
    if (url.pathname === window.location.pathname && url.search === window.location.search) return false;
    if (url.pathname.startsWith('/logout')) return false;
    if (/(\/|^)(pdf|excel|export|csv)(\/|$)/i.test(url.pathname)) return false;
    if (/\.(pdf|xlsx?|csv|zip|docx?|jpe?g|png|gif|svg)$/i.test(url.pathname)) return false;

    return true;
};

document.addEventListener('click', (event) => {
    if (! window.Livewire?.navigate) return;

    const target = event.target instanceof Element ? event.target : null;
    const link = target?.closest('a');

    if (! shouldNavigateInternally(link, event)) return;

    event.preventDefault();
    window.Livewire.navigate(link.href);
});

window.addEventListener('livewire:navigating', () => {
    ITESReach.charts.forEach((chart) => {
        try {
            chart.destroy();
        } catch (error) {
            // The chart's DOM may already be gone.
        }
    });
    ITESReach.charts.clear();
});

window.addEventListener('livewire:navigated', () => {
    setupResponsiveTables();
    scheduleTableNormalization();
});

const LOADING_TRIGGER_WINDOW = 5000;

let pendingTrigger = null;
let pendingTriggerAt = 0;

const isRequestTrigger = (element) => {
    if (! (element instanceof HTMLElement)) return false;
    if ([...element.attributes].some((attribute) => attribute.name.startsWith('wire:click'))) return true;

    return element.matches('button[type="submit"], input[type="submit"]');
};

const rememberTrigger = (element) => {
    if (! isRequestTrigger(element)) return;

    pendingTrigger = element;
    pendingTriggerAt = performance.now();
};

document.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target : null;

    rememberTrigger(target?.closest('button, [role="button"], input[type="submit"]'));
}, true);

document.addEventListener('submit', (event) => {
    const form = event.target;
    const submitter = event.submitter instanceof HTMLElement
        ? event.submitter
        : form?.querySelector('button[type="submit"], input[type="submit"]');

    rememberTrigger(submitter);

    const isLivewireForm = form instanceof HTMLFormElement
        && [...form.attributes].some((attribute) => attribute.name.startsWith('wire:submit'));

    if (form instanceof HTMLFormElement && ! isLivewireForm) {
        setTriggerLoading(submitter, true);
    }
}, true);

const setTriggerLoading = (element, loading, hideContent = true) => {
    if (! element) return;

    if (loading) {
        element.dataset.loadingWasDisabled = element.disabled ? '1' : '';
        element.classList.add(hideContent ? 'is-loading' : 'is-busy');
        element.setAttribute('aria-busy', 'true');

        if ('disabled' in element) {
            element.disabled = true;
        } else {
            element.setAttribute('aria-disabled', 'true');
        }

        return;
    }

    element.classList.remove('is-loading', 'is-busy');
    element.removeAttribute('aria-busy');

    if ('disabled' in element) {
        element.disabled = element.dataset.loadingWasDisabled === '1';
    } else {
        element.removeAttribute('aria-disabled');
    }

    delete element.dataset.loadingWasDisabled;
};

const takePendingTrigger = () => {
    const trigger = pendingTrigger;
    const isFresh = trigger && performance.now() - pendingTriggerAt < LOADING_TRIGGER_WINDOW;

    pendingTrigger = null;

    return isFresh ? trigger : null;
};

const hasCustomLoadingFeedback = (element) => [...element.querySelectorAll('*')].some((child) =>
    [...child.attributes].some((attribute) =>
        attribute.name === 'wire:loading' || attribute.name === 'wire:loading.remove'
    )
);

let livewireHookRegistered = false;

const registerLivewireHook = () => {
    if (livewireHookRegistered || ! window.Livewire?.hook) return;

    livewireHookRegistered = true;

    window.Livewire.hook('request', ({ succeed, fail }) => {
        const trigger = takePendingTrigger();

        if (! trigger || ! trigger.isConnected) return;

        setTriggerLoading(trigger, true, ! hasCustomLoadingFeedback(trigger));
        succeed(() => setTriggerLoading(trigger, false));
        fail(() => setTriggerLoading(trigger, false));
    });
};

document.addEventListener('livewire:init', registerLivewireHook);
registerLivewireHook();

window.addEventListener('livewire:navigated', () => {
    pendingTrigger = null;
});
