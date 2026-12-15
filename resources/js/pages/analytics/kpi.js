/**
 * Analytics KPI Renderer
 * Renders KPI cards for the analytics dashboard
 */

import { formatNumber, formatPercent } from '../../utils/locale.js';
import { formatMinutes as formatMinutesWith } from '../../utils/duration.js';

function getTranslations() {
    const configured = window.SGM_ANALYTICS_I18N || {};
    const body = document.body?.dataset || {};
    const value = (key, fallback) => configured[key] || body[`analytics${key.charAt(0).toUpperCase()}${key.slice(1)}`] || fallback;

    return {
        resolution: value('resolution', 'Average Resolution Time'),
        waiting: value('waiting', 'Average Waiting Time'),
        open: value('open', 'Open Tickets'),
        resolved: value('resolved', 'Resolved Tickets'),
        mttr: value('mttr', 'MTTR'),
        assignment: value('assignment', 'Time to assignment'),
        active: value('active', 'Active incidents'),
        completed: value('completed', 'Completed interventions'),
        minutes: value('minutes', 'min'),
        hours: value('hours', 'h'),
        days: value('days', 'd'),
        unavailable: value('unavailable', 'Unavailable'),
        mtbf: value('mtbf', 'MTBF'),
        mcbf: value('mcbf', 'MCBF'),
        leadTime: value('leadTime', 'Resolution lead time'),
        intervals: value('intervals', 'Valid intervals'),
        samples: value('samples', 'Samples'),
    };
}

function formatMinutes(minutes) {
    return formatMinutesWith(minutes, getTranslations());
}

const KPI_ICON = (path) => `<svg class="h-7 w-7 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="${path}"/></svg>`;

export function renderKPIs(element, data) {
    if (!element) return;

    const translations = getTranslations();
    const cards = [
        { title: translations.mttr || 'MTTR', value: data.mttr_minutes === null || data.mttr_minutes === undefined ? translations.unavailable : formatMinutes(data.mttr_minutes), icon: KPI_ICON('M11.42 15.17L17.25 21A2.652 2.652 0 0021 17.25l-5.877-5.877M11.42 15.17l2.496-3.03c.317-.384.74-.626 1.208-.766M11.42 15.17l-4.655 5.653a2.548 2.548 0 11-3.586-3.586l6.837-5.63m5.108-.233c.55-.164 1.163-.188 1.743-.14a4.5 4.5 0 004.486-6.336l-3.276 3.277a3.004 3.004 0 01-2.25-2.25l3.276-3.276a4.5 4.5 0 00-6.336 4.486c.091 1.076-.071 2.264-.904 2.95l-.102.085m-1.745 1.437L5.909 7.5H4.5L2.25 3.75l1.5-1.5L7.5 4.5v1.409l4.26 4.26m-1.745 1.437l1.745-1.437m6.615 8.206L15.75 15.75M4.867 19.125h.008v.008h-.008v-.008z'), color: "indigo", subtitle: `${data.mttr_sample_count ?? 0} ${translations.samples}` },
        { title: translations.leadTime || 'Resolution lead time', value: data.average_resolution_minutes === null || data.average_resolution_minutes === undefined ? translations.unavailable : formatMinutes(data.average_resolution_minutes), icon: KPI_ICON('M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z'), color: "blue", subtitle: translations.resolution || 'Average Resolution Time' },
        { title: translations.mtbf || 'MTBF', value: data.mtbf_operating_hours === null || data.mtbf_operating_hours === undefined ? translations.unavailable : `${formatNumber(data.mtbf_operating_hours)} h`, icon: KPI_ICON('M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z'), color: "amber", subtitle: `${data.mtbf_interval_count ?? 0} ${translations.intervals}` },
        { title: translations.mcbf || 'MCBF', value: data.mcbf_cycles === null || data.mcbf_cycles === undefined ? translations.unavailable : formatNumber(data.mcbf_cycles), icon: KPI_ICON('M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99'), color: "emerald", subtitle: `${data.mcbf_interval_count ?? 0} ${translations.intervals}` },
        { title: translations.waiting || 'Average Waiting Time', value: formatMinutes(data.average_waiting_minutes), icon: KPI_ICON('M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z'), color: "blue", subtitle: translations.assignment || "Time to assignment" },
        { title: translations.open || 'Open Tickets', value: formatNumber(data.open_tickets || 0), icon: KPI_ICON('M2.25 12.75V12A2.25 2.25 0 014.5 9.75h15A2.25 2.25 0 0121.75 12v.75m-8.69-6.44l-2.12-2.12a1.5 1.5 0 00-1.061-.44H4.5A2.25 2.25 0 002.25 6v12a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18V9a2.25 2.25 0 00-2.25-2.25h-5.379a1.5 1.5 0 01-1.06-.44z'), color: "amber", subtitle: translations.active || "Active incidents" },
        { title: translations.resolved || 'Resolved Tickets', value: formatNumber(data.closed_tickets || 0), icon: KPI_ICON('M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z'), color: "emerald", subtitle: translations.completed || "Completed interventions" }
    ];

    element.innerHTML = cards.map(card => {
        let colorClasses = '';
        if (card.color === 'indigo') {
            colorClasses = 'bg-primary/10 text-primary border-primary/20';
        } else if (card.color === 'blue') {
            colorClasses = 'bg-info/10 text-info border-info/20';
        } else if (card.color === 'amber') {
            colorClasses = 'bg-warning/10 text-warning border-warning/20';
        } else {
            colorClasses = 'bg-success/10 text-success border-success/20';
        }

        return `
            <article class="group overflow-hidden rounded-3xl border border-(--border) bg-(--surface) transition-all duration-350 hover:-translate-y-1 hover:shadow-xl p-6">
                <div class="flex items-start justify-between">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-widest text-(--text-soft)">${card.title}</p>
                        <h3 class="mt-5 text-4xl font-black tracking-tight text-(--text)">${card.value}</h3>
                    </div>
                    <div class="flex h-14 w-14 items-center justify-center rounded-2xl ${colorClasses.split(' ').slice(0,2).join(' ')}">
                        ${card.icon}
                    </div>
                </div>
                <div class="mt-8">
                    <span class="rounded-full px-3 py-1.5 text-xs font-bold ${colorClasses.replace(/text-(primary|info|warning|success)/, 'text-(--text)')}">
                        ${card.subtitle}
                    </span>
                </div>
            </article>
        `;
    }).join("");
}

export function renderOperationalMetrics(elements, data) {
    if (elements.metricMttr) {
        elements.metricMttr.textContent = data.mttr_minutes === null || data.mttr_minutes === undefined
            ? getTranslations().unavailable
            : formatMinutes(data.mttr_minutes);
    }
    if (elements.metricWaiting) {
        elements.metricWaiting.textContent = formatMinutes(data.average_waiting_minutes);
    }
    if (elements.metricSla) {
        // null means nothing was closed in the period: there is no rate to show,
        // and 0 % would be as wrong as the 100 % this used to report.
        elements.metricSla.textContent = typeof data.sla_success === 'number'
            ? formatPercent(data.sla_success)
            : '—';
    }
    if (elements.metricAvailability) {
        elements.metricAvailability.textContent = formatPercent(data.system_availability);
    }
}
