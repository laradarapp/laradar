<template>
    <Layout title="Query Event" back="Queries" :back-path="`/environment/${environment.id}/queries`">
        <template #actions>
            <div class="flex items-center justify-between gap-3">
                <TimezoneSelector />
                <ReportingPeriod />
            </div>
        </template>
        <div class="space-y-3">
            <EventsCharts
                :analytics-url="`/environment/${environment.id}/queries/analytics/${queryInfo.identifier}`"
                :chart-types="['bar', 'line']"
                :series="[['count'], ['avg_duration', 'max_duration']]"
                :series-titles="[['Count'], ['Average', 'Max']]"
                :series-types="[['number'], ['duration', 'duration']]"
                :sub-headers="[[], ['avg_duration', 'max_duration']]"
                :sub-header-titles="[[], ['Avg', 'Max']]"
                :sub-header-types="[[], ['duration', 'duration']]"
                :colors="[['rgb(16, 185, 129)'], ['rgb(16, 185, 129)', 'rgb(220, 53, 69)']]"
                :header-titles="['Calls', 'Duration']"
                :header-values="['total_count', 'sum_duration']"
                :header-types="['number', 'duration']"
            />
            <Card :columns="2" inner-class="p-0 overflow-clip! max-h-64 scroll-auto">
                <template #column-none-1>
                    <div class="flex-1 flex flex-row h-full items-center">
                        <div class="flex-1 flex flex-col gap-4 font-mono p-3 text-sm">
                            <InfoItem title="Total Time" :information="formatDuration(queryInfo.sum_duration)" />
                            <InfoItem title="Avg Time" :information="avg_duration" />
                            <InfoItem title="Min Time" :information="min_duration" />
                            <InfoItem title="Max Time" :information="max_duration" />
                            <InfoItem title="Calls" :information="formatNumber(queryInfo.total_count)" />
                            <InfoItem title="Connection" :information="queryInfo.connection" />
                        </div>
                    </div>

                </template>
                <template #column-2>
                    <div class="max-h-full overflow-auto p-3">
                        <pre class="text-sm"><code class="hljs language-sql p-0! " v-html="highlightedSql"></code></pre>
                    </div>
                </template>
            </Card>
        </div>
    </Layout>
</template>

<script>
import Layout from "@/Layouts/Web/Layout.vue";
import Card from "@/Components/Card.vue";
import InfoItem from "@/Components/InfoItem.vue";
import ReportingPeriod from "@/Components/Analytics/ReportingPeriod.vue";
import {usePage} from "@inertiajs/vue3";
import TimezoneSelector from "@/Components/Analytics/TimezoneSelector.vue";
import EventsCharts from "@/Components/Analytics/Events/EventsCharts.vue";
import {useFormatter} from "@/Composables/useFormatter.js";
import { format } from 'sql-formatter';
import hljs from 'highlight.js/lib/core';
import sql from 'highlight.js/lib/languages/sql';
import 'highlight.js/styles/vs.css';

export default {
    name: 'Show',
    components: {EventsCharts, TimezoneSelector, ReportingPeriod, InfoItem, Card, Layout },
    props: {
        queryInfo: Object,
    },
    setup() {
        hljs.registerLanguage('sql', sql);

        const { formatDuration, formatNumber } = useFormatter();
        return { formatDuration, formatNumber };
    },
    computed: {
        environment() {
            return usePage().props.currentEnvironment;
        },
        avg_duration() {
            return this.queryInfo.avg_duration
                ? this.formatDuration(this.queryInfo.avg_duration)
                : 'N/A';
        },
        min_duration() {
            return this.queryInfo.min_duration
                ? this.formatDuration(this.queryInfo.min_duration)
                : 'N/A';
        },
        max_duration() {
            return this.queryInfo.max_duration
                ? this.formatDuration(this.queryInfo.max_duration)
                : 'N/A';
        },
        formattedSql() {
            if (!this.queryInfo.sql) return '';
            try {
                return format(this.queryInfo.sql, {
                    language: 'sql',
                    tabWidth: 2,
                    keywordCase: 'upper',
                    linesBetweenQueries: 2,
                });
            } catch (error) {
                console.error('SQL formatting error:', error);
                return this.queryInfo.sql;
            }
        },
        highlightedSql() {
            const formatted = this.formattedSql;
            if (!formatted) return '';

            try {
                const highlighted = hljs.highlight(formatted, { language: 'sql' });
                return highlighted.value;
            } catch (error) {
                console.error('Syntax highlighting error:', error);
                return this.escapeHtml(formatted);
            }
        }
    },
    methods: {
        escapeHtml(text) {
            const map = {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            };
            return text.replace(/[&<>"']/g, m => map[m]);
        }
    }
}
</script>
