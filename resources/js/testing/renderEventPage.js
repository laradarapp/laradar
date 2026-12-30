import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';

/**
 * Renders an event page with its figures, as text without tags. A test must mock "@inertiajs/vue3" and the chart.
 */
export async function renderEventPage(page, summary, rows = [], period = '24H') {
    const props = {
        period: { value: period, width: 3_600, now: 1_798_600_000 },
        periods: ['1H', '24H'],
        query: { search: '', sort: '', descending: true },
        summary,
        chart: { starts: [], series: {} },
        table: { rows, total: rows.length, page: 1, per_page: 25 },
    };
    const html = await renderToString(createSSRApp({ render: () => h(page, props) }));

    return html
        .replace(/<!--.*?-->/g, '')
        .replace(/<[^>]*>/g, '\n')
        .replace(/\s*\n\s*/g, '\n');
}
