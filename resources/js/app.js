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

window.addEventListener('livewire:navigated', () => ITESReach.charts.clear());
