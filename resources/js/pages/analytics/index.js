/**
 * Analytics Dashboard Manager
 * Main orchestrator for the analytics dashboard
 */

import { fetchAnalytics, showMessage, clearMessage } from './helpers.js';
import { initExportActions } from './export.js';
import { coveragePercent, equipmentRowHtml, metricText, translations as reliabilityTranslations } from './reliability.js';
import { escapeHtml } from '../../utils/escape.js';
import { subscribeToDashboard, startDashboardFallbackPolling } from '../../realtime/dashboard-channel.js';
import { createDebounced } from '../../realtime/realtime-logic.js';
import {
    renderStatusChart,
    renderTrendChart,
    renderCostChart,
    renderEquipmentChart,
    renderSlaChart,
    renderMttrChart,
    renderLeadTimeChart,
    renderUrgencyChart,
    renderRoomChart,
    renderBudgetChart,
    renderSourceChart,
    renderCostByEquipmentChart,
    renderStockMonthlyChart,
    renderLowStockChart,
    renderNotificationsChart,
    renderUsersByRoleChart,
    destroyChart
} from './charts.js';
import { renderKPIs, renderOperationalMetrics } from './kpi.js';
import { initEquipmentAvailability } from './equipment-availability.js';
import { renderActivity, renderSummary } from './activity.js';

class AnalyticsDashboard {
    constructor() {
        this.charts = {
            status: null, trend: null, cost: null, equipment: null,
            sla: null, mttr: null, urgency: null, room: null,
            budget: null, source: null, costByEquipment: null,
            stockMonthly: null, lowStock: null, notifications: null,
            usersByRole: null
        };
        this.refreshTimer = null;
        this.chartsGeneration = 0;
        this.lastData = null;
        this.elements = this.getElements();

        // Expose to the global window only what is needed for external triggers
        window.refreshAnalyticsDashboard = () => this.refresh();

        this.init();
    }

    getElements() {
        return {
            kpiPanel: document.getElementById("kpiPanel"),
            analyticsMessage: document.getElementById("analyticsMessage"),
            statusChart: document.getElementById("statusChart"),
            trendChart: document.getElementById("trendChart"),
            costChart: document.getElementById("costChart"),
            equipmentChart: document.getElementById("equipmentChart"),
            equipmentLegend: document.getElementById("equipmentLegend"),
            equipmentTotal: document.getElementById("equipmentTotal"),
            slaChart: document.getElementById("slaChart"),
            mttrChart: document.getElementById("mttrChart"),
            leadTimeChart: document.getElementById("leadTimeChart"),
            urgencyChart: document.getElementById("urgencyChart"),
            roomChart: document.getElementById("roomChart"),
            budgetChart: document.getElementById("budgetChart"),
            sourceChart: document.getElementById("sourceChart"),
            costByEquipmentChart: document.getElementById("costByEquipmentChart"),
            stockMonthlyChart: document.getElementById("stockMonthlyChart"),
            lowStockChart: document.getElementById("lowStockChart"),
            notificationsChart: document.getElementById("notificationsChart"),
            usersByRoleChart: document.getElementById("usersByRoleChart"),
            activityTimeline: document.getElementById("activityTimeline"),
            topEquipments: document.getElementById("topEquipments"),
            topRooms: document.getElementById("topRooms"),
            topTechnicians: document.getElementById("topTechnicians"),
            metricMttr: document.getElementById("metricMttr"),
            metricWaiting: document.getElementById("metricWaiting"),
            metricSla: document.getElementById("metricSla"),
            metricAvailability: document.getElementById("metricAvailability")
        };
    }

    async init() {
        if (!this.elements.kpiPanel) return;

        await this.refresh();
        this.startAutoRefresh();

        document.addEventListener("visibilitychange", () => {
            document.hidden ? this.stopAutoRefresh() : this.refresh();
        });

        window.addEventListener("beforeunload", () => this.cleanup());
        window.addEventListener("theme-changed", () => this.handleThemeChange());
    }

    async refresh() {
        this.setLoading(true);
        try {
            const data = await fetchAnalytics();
            if (data) {
                this.lastData = data;
                this.updateUI(data);
            } else {
                showMessage(this.elements.analyticsMessage, (window.SGM_ANALYTICS_I18N?.loadError) || 'Error loading analytics data.', "error");
            }
        } finally {
            this.setLoading(false);
        }
    }

    handleThemeChange() {
        if (this.lastData) {
            this.updateUI(this.lastData);
        }
    }

    setLoading(isLoading) {
        if (isLoading) clearMessage(this.elements.analyticsMessage);
    }

    updateUI(data) {
        renderKPIs(this.elements.kpiPanel, data);
        renderOperationalMetrics(this.elements, data);
        renderActivity(this.elements.activityTimeline, data);
        renderSummary(this.elements, data);
        this.renderReliability(data);

        // Charts are heavy synchronous canvas work (~15 instances); deferring
        // them to idle time lets the server-rendered hero/text paint first
        // (LCP render delay) without changing what's ultimately drawn.
        const generation = ++this.chartsGeneration;
        const renderCharts = () => {
            if (generation !== this.chartsGeneration) return;
            this.charts.status = renderStatusChart(this.elements.statusChart, data, this.charts.status);
            this.charts.trend = renderTrendChart(this.elements.trendChart, data, this.charts.trend);
            this.charts.cost = renderCostChart(this.elements.costChart, data, this.charts.cost);
            this.charts.equipment = renderEquipmentChart(
                this.elements.equipmentChart,
                data,
                this.charts.equipment,
                this.elements.equipmentTotal,
                this.elements.equipmentLegend
            );
            this.charts.sla = renderSlaChart(this.elements.slaChart, data, this.charts.sla);
            this.charts.mttr = renderMttrChart(this.elements.mttrChart, data, this.charts.mttr);
            this.charts.leadTime = renderLeadTimeChart(this.elements.leadTimeChart, data, this.charts.leadTime);
            this.charts.urgency = renderUrgencyChart(this.elements.urgencyChart, data, this.charts.urgency);
            this.charts.room = renderRoomChart(this.elements.roomChart, data, this.charts.room);
            this.charts.budget = renderBudgetChart(this.elements.budgetChart, data, this.charts.budget);
            this.charts.source = renderSourceChart(this.elements.sourceChart, data, this.charts.source);
            this.charts.costByEquipment = renderCostByEquipmentChart(this.elements.costByEquipmentChart, data, this.charts.costByEquipment);
            this.charts.stockMonthly = renderStockMonthlyChart(this.elements.stockMonthlyChart, data, this.charts.stockMonthly);
            this.charts.lowStock = renderLowStockChart(this.elements.lowStockChart, data, this.charts.lowStock);
            this.charts.notifications = renderNotificationsChart(this.elements.notificationsChart, data, this.charts.notifications);
            this.charts.usersByRole = renderUsersByRoleChart(this.elements.usersByRoleChart, data, this.charts.usersByRole);
        };

        if (typeof requestIdleCallback !== 'undefined') {
            requestIdleCallback(renderCharts, { timeout: 2000 });
        } else {
            setTimeout(renderCharts, 0);
        }
    }

    renderReliability(data) {
        const panel = document.getElementById('reliabilityPanel');
        const tbody = document.getElementById('equipmentReliabilityBody');
        if (!panel) return;

        const text = reliabilityTranslations();
        const coverage = data.failure_measurement_coverage || {};
        const percent = coveragePercent(coverage.with_usage_snapshot, coverage.corrective_with_equipment);
        const value = (metric, format) => metricText(metric, format, text.unavailable);

        const cards = [
            { title: text.mtbf, value: value(data.mtbf_operating_hours, (v) => `${formatNumber(v)} h`), note: `${data.mtbf_interval_count ?? 0} ${text.intervals}` },
            { title: text.mcbf, value: value(data.mcbf_cycles, (v) => formatNumber(v)), note: `${data.mcbf_interval_count ?? 0} ${text.intervals}` },
            { title: text.coverage, value: percent === null ? text.unavailable : `${percent}%`, note: `${coverage.with_usage_snapshot ?? 0} / ${coverage.corrective_with_equipment ?? 0}` },
        ];

        panel.innerHTML = cards.map((card) => `
            <article class="rounded-3xl border border-(--border) bg-(--surface) p-5">
                <p class="text-xs font-bold uppercase tracking-widest text-(--text-soft)">${escapeHtml(card.title)}</p>
                <h3 class="mt-3 text-2xl font-black text-(--text)">${escapeHtml(String(card.value))}</h3>
                <p class="mt-1 text-xs text-(--text-soft)">${escapeHtml(card.note)}</p>
            </article>
        `).join('');

        if (!tbody) return;

        const rows = Array.isArray(data.equipment_reliability) ? data.equipment_reliability : [];
        tbody.innerHTML = rows.map((row) => equipmentRowHtml(row, text)).join('');
        document.getElementById('equipmentReliabilityEmpty')?.classList.toggle('hidden', rows.length > 0);
    }

    cleanup() {
        this.stopAutoRefresh();
        Object.keys(this.charts).forEach(key => {
            this.charts[key] = destroyChart(this.charts[key]);
        });
    }

    startAutoRefresh() {
        this.stopAutoRefresh();

        // The dashboard event only says "something changed": the page then
        // re-fetches the authorized payload. Polling remains the fallback while
        // the socket is unavailable, and nothing runs while the tab is hidden.
        const refresh = createDebounced(() => {
            if (!document.hidden) this.refresh();
        }, 500);

        this.stopRealtime = subscribeToDashboard({ onUpdate: refresh });
        this.stopFallback = startDashboardFallbackPolling(refresh);
    }

    stopAutoRefresh() {
        if (typeof this.stopRealtime === 'function') this.stopRealtime();
        if (typeof this.stopFallback === 'function') this.stopFallback();
        this.stopRealtime = null;
        this.stopFallback = null;
    }
}

// Initialization
export function init() {
    initExportActions();
    // Independent of the dashboard statistics flow: loads once with the
    // default range and reloads only on explicit submit (never on polling).
    initEquipmentAvailability();
    if (document.getElementById("kpiPanel")) {
        new AnalyticsDashboard();
    }
}
