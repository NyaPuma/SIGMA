@extends('ui.layout')

@section('page_key', 'analytics')

@section('content')
<x-ui.partials.page-header
    :title="__('common.analytical_center')"
    :subtitle="__('common.operational_monitoring_of_the_fault_management_platform')"
>
    <x-slot:actions>
        <x-ui.analytics.export-actions />
    </x-slot:actions>

    <div class="space-y-8">
        <x-ui.analytics.hero />

        <section>
            <x-ui.analytics.section-heading
                :eyebrow="__('dashboard.operational_indicators')"
                :title="__('common.platform_summary')"
                :description="__('messages.key_indicators_of_system_activity_values_are_automatically_u')"
            >
                <x-slot:aside>
                    <x-ui.analytics.aside-card :label="__('common.update')" :value="__('common.real_time')" class="px-5 py-3" />
                </x-slot:aside>
            </x-ui.analytics.section-heading>

            <div id="kpiPanel" class="grid gap-6 sm:grid-cols-2 xl:grid-cols-4">
                @for ($i = 0; $i < 4; $i++)
                    <article class="overflow-hidden rounded-3xl border border-[var(--border)] bg-[var(--surface)]">
                        <div class="p-6">
                            <div class="h-4 w-28 animate-pulse rounded-full bg-[var(--surface-2)]"></div>
                            <div class="mt-6 h-10 w-24 animate-pulse rounded-xl bg-[var(--surface-2)]"></div>
                            <div class="mt-6 h-3 w-40 animate-pulse rounded-full bg-[var(--surface-2)]"></div>
                            <div class="mt-8 flex items-center justify-between">
                                <div class="h-8 w-20 animate-pulse rounded-full bg-[var(--surface-2)]"></div>
                                <div class="h-8 w-8 animate-pulse rounded-2xl bg-[var(--surface-2)]"></div>
                            </div>
                        </div>
                    </article>
                @endfor
            </div>
        </section>

        <div id="reliabilityPanel" class="mt-8 grid gap-6 sm:grid-cols-2 xl:grid-cols-4"></div>

        <section id="equipmentAvailability" class="mt-8 rounded-3xl border border-(--border) bg-(--surface) p-6" aria-labelledby="equipmentAvailabilityTitle" data-equipment-url-template="{{ route('ui.equipments.show', '__EQUIPMENT_ID__') }}">
            <h2 id="equipmentAvailabilityTitle" class="text-xs font-black uppercase tracking-wider text-(--text)">{{ __('analytics.equipment_availability_title') }}</h2>
            <p class="mt-1 text-xs text-(--text-soft)">{{ __('analytics.equipment_availability_description') }}</p>

            <form id="equipmentAvailabilityForm" class="mt-4 flex flex-wrap items-end gap-4" novalidate>
                <div>
                    <label for="equipmentAvailabilityFrom" class="mb-1 block text-[10px] font-bold uppercase tracking-wider text-(--text-soft)">{{ __('analytics.equipment_availability_from') }}</label>
                    <input id="equipmentAvailabilityFrom" name="from" type="date" required value="{{ today()->subDays(30)->toDateString() }}" aria-describedby="equipmentAvailabilityError" class="rounded-xl border border-(--border) bg-(--surface-2) px-3 py-2 text-xs text-(--text) outline-none focus-visible:ring-2 focus-visible:ring-primary/50 aria-[invalid=true]:border-danger">
                </div>
                <div>
                    <label for="equipmentAvailabilityTo" class="mb-1 block text-[10px] font-bold uppercase tracking-wider text-(--text-soft)">{{ __('analytics.equipment_availability_to') }}</label>
                    <input id="equipmentAvailabilityTo" name="to" type="date" required value="{{ today()->toDateString() }}" aria-describedby="equipmentAvailabilityError" class="rounded-xl border border-(--border) bg-(--surface-2) px-3 py-2 text-xs text-(--text) outline-none focus-visible:ring-2 focus-visible:ring-primary/50 aria-[invalid=true]:border-danger">
                </div>
                <button type="submit" id="equipmentAvailabilitySubmit" class="rounded-xl border border-primary/40 bg-primary/10 px-3 py-2 text-xs font-bold text-(--text) transition hover:bg-primary/20 disabled:opacity-50">{{ __('analytics.equipment_availability_apply') }}</button>
            </form>

            <p id="equipmentAvailabilityFeedback" role="status" class="mt-3 min-h-5 text-sm font-medium text-(--text-soft)"></p>
            <p id="equipmentAvailabilityError" role="alert" class="text-sm font-medium text-danger"></p>

            <div id="equipmentAvailabilityResult" class="mt-4" aria-busy="true">
                <div aria-hidden="true">
                    <div class="grid gap-6 sm:grid-cols-2 xl:grid-cols-4">
                        @for ($i = 0; $i < 4; $i++)
                            <div class="h-28 animate-pulse rounded-3xl bg-(--surface-2)"></div>
                        @endfor
                    </div>
                </div>
            </div>
        </section>

<section class="mt-8 rounded-3xl border border-(--border) bg-(--surface) p-6">
    <h2 class="text-xs font-black uppercase tracking-wider text-(--text)">{{ __('analytics.reliability') }}</h2>
    <p class="mt-1 text-xs text-(--text-soft)">{{ __('analytics.measurement_coverage') }}</p>
    <div class="mt-4 overflow-x-auto">
        <table class="min-w-full text-xs">
            <thead class="text-[10px] uppercase tracking-wider text-(--text-soft)">
                <tr>
                    <th scope="col" class="px-3 py-2 text-start">{{ __('equipment.equipment') }}</th>
                    <th scope="col" class="px-3 py-2 text-start">{{ __('equipment.serial_number') }}</th>
                    <th scope="col" class="px-3 py-2 text-right">{{ __('analytics.failures') }}</th>
                    <th scope="col" class="px-3 py-2 text-right">{{ __('analytics.intervals') }}</th>
                    <th scope="col" class="px-3 py-2 text-right">{{ __('analytics.mtbf') }}</th>
                    <th scope="col" class="px-3 py-2 text-right">{{ __('analytics.measurement_coverage') }}</th>
                    <th scope="col" class="px-3 py-2 text-right">{{ __('common.date') }}</th>
                </tr>
            </thead>
            <tbody id="equipmentReliabilityBody"></tbody>
        </table>
        <p id="equipmentReliabilityEmpty" class="hidden px-3 py-4 text-center text-xs italic text-(--text-soft)">{{ __('ui.no_results') }}</p>
    </div>
</section>

<section class="grid gap-8 2xl:grid-cols-[1.2fr_0.8fr]">
            <x-ui.analytics.chart-card
                :eyebrow="__('common.performance')"
                :title="__('tickets.tickets_by_state')"
                :description="__('tickets.current_distribution_of_maintenance_incidents_recorded_on_th')"
                canvas_id="statusChart"
                height_class="h-[420px]"
            >
                <x-slot:aside>
                    <x-ui.analytics.aside-card :label="__('common.update')" :value="__('common.in_real_time')" />
                </x-slot:aside>
            </x-ui.analytics.chart-card>

            <x-ui.analytics.equipment-distribution-card />
        </section>

        <section class="grid gap-8 xl:grid-cols-2">
            <x-ui.analytics.chart-card
                :eyebrow="__('common.evolution')"
                :title="__('tickets.tickets_in_recent_months')"
                :description="__('tickets.comparison_between_open_ongoing_and_closed_tickets')"
                canvas_id="trendChart"
            />

            <x-ui.analytics.chart-card
                :eyebrow="__('common.costs')"
                :title="__('common.monthly_cost')"
                :description="__('common.accumulated_expenses_per_completed_intervention')"
                canvas_id="costChart"
            />
        </section>

        <section class="grid gap-8 xl:grid-cols-2">
            <x-ui.analytics.chart-card
                :eyebrow="__('common.SLA')"
                :title="__('common.monthly_sla')"
                :description="__('common.percentage_of_interventions_completed_within_the_expected_ti')"
                canvas_id="slaChart"
            />

            <x-ui.analytics.chart-card
                :eyebrow="__('common.MTTR')"
                :title="__('common.MTTR')"
                :description="__('common.MTTR')"
                canvas_id="mttrChart"
            />

            <x-ui.analytics.chart-card
                :eyebrow="__('analytics.resolution_lead_time')"
                :title="__('common.average_resolution_time')"
                :description="__('tickets.evolution_of_the_average_time_in_minutes_to_resolve_each_inc')"
                canvas_id="leadTimeChart"
            />
        </section>

        <section class="grid gap-8 2xl:grid-cols-2">
            <x-ui.analytics.chart-card
                :eyebrow="__('common.distribution')"
                :title="__('tickets.tickets_per_room')"
                :description="__('tickets.rooms_with_the_highest_number_of_recorded_incidents')"
                canvas_id="roomChart"
                height_class="h-[360px]"
            />

            <x-ui.analytics.chart-card
                :eyebrow="__('common.costs')"
                :title="__('equipment.cost_per_equipment')"
                :description="__('equipment.accumulated_cost_of_interventions_attributed_to_each_piece_o')"
                canvas_id="costByEquipmentChart"
                height_class="h-[360px]"
            />
        </section>

        <section class="grid gap-8 sm:grid-cols-2 xl:grid-cols-4">
            <x-ui.analytics.chart-card
                :eyebrow="__('common.priority')"
                :title="__('common.urgency')"
                :description="__('tickets.occurrences_marked_as_urgent')"
                canvas_id="urgencyChart"
                height_class="h-[300px]"
            />

            <x-ui.analytics.chart-card
                :eyebrow="__('common.budget')"
                :title="__('common.state_of_the_budget')"
                :description="__('common.distribution_of_budget_decisions')"
                canvas_id="budgetChart"
                height_class="h-[300px]"
            />

            <x-ui.analytics.chart-card
                :eyebrow="__('common.source')"
                :title="__('tickets.origin_of_tickets')"
                :description="__('tickets.channel_through_which_occurrences_were_recorded')"
                canvas_id="sourceChart"
                height_class="h-[300px]"
            />

            <x-ui.analytics.chart-card
                :eyebrow="__('common.notifications')"
                :title="__('common.notifications_by_type')"
                :description="__('messages.distribution_of_alerts_generated_by_the_system')"
                canvas_id="notificationsChart"
                height_class="h-[300px]"
            />
        </section>

        <section class="grid gap-8 2xl:grid-cols-2">
            <x-ui.analytics.chart-card
                :eyebrow="__('stock.Stock')"
                :title="__('stock.stock_movements')"
                :description="__('stock.inflows_and_outflows_of_parts_in_recent_months')"
                canvas_id="stockMonthlyChart"
            />

            <x-ui.analytics.chart-card
                :eyebrow="__('stock.Stock')"
                :title="__('stock.parts_with_low_stock')"
                :description="__('stock.parts_whose_current_stock_is_at_or_below_the_minimum_limit')"
                canvas_id="lowStockChart"
                height_class="h-[360px]"
            />
        </section>

        <section>
            <x-ui.analytics.chart-card
                :eyebrow="__('common.team')"
                :title="__('common.users_by_profile')"
                :description="__('equipment.distribution_of_active_users_by_access_profile')"
                canvas_id="usersByRoleChart"
                height_class="h-[320px]"
            />
        </section>

        <section>
            <x-ui.analytics.section-heading
                :eyebrow="__('messages.system_state')"
                :title="__('dashboard.operational_indicators')"
                :description="__('common.average_resolution_time_sla_availability_and_lead_time_to_as')"
            />

            <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-4">
                <x-ui.analytics.metric-card :eyebrow="__('common.MTTR')" value_id="metricMttr" :description="__('tickets.average_time_needed_to_resolve_an_incident')" icon_bg_class="bg-success/10">
                    <svg class="h-7 w-7 text-success" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3" /><circle cx="12" cy="12" r="9" /></svg>
                </x-ui.analytics.metric-card>
                <x-ui.analytics.metric-card :eyebrow="__('common.wait')" value_id="metricWaiting" :description="__('common.average_time_until_a_technician_takes_over_the_intervention')" icon_bg_class="bg-info/10">
                    <svg class="h-7 w-7 text-info" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6l4 2" /></svg>
                </x-ui.analytics.metric-card>
                <x-ui.analytics.metric-card :eyebrow="__('common.availability')" value_id="metricAvailability" default_value="99.9%" :description="__('common.estimated_platform_availability')" icon_bg_class="bg-purple-500/10">
                    <svg class="h-7 w-7 text-purple-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                </x-ui.analytics.metric-card>
                <x-ui.analytics.metric-card :eyebrow="__('common.SLA')" value_id="metricSla" :description="__('common.percentage_of_interventions_within_the_expected_time')" icon_bg_class="bg-warning/10">
                    <svg class="h-7 w-7 text-warning" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4" /></svg>
                </x-ui.analytics.metric-card>
            </div>
        </section>

        <section>
            <x-ui.analytics.section-heading
                :eyebrow="__('common.history')"
                :title="__('dashboard.recent_activity')"
                :description="__('dashboard.latest_actions_recorded_on_the_platform_to_quickly_track_ope')"
            >
                <x-slot:aside>
                    <x-ui.analytics.aside-pill :label="__('common.last_24_hours')" />
                </x-slot:aside>
            </x-ui.analytics.section-heading>

            <x-ui.analytics.activity-timeline-card />
        </section>

        <section>
            <x-ui.analytics.section-heading
                :eyebrow="__('analytics_data.statistics')"
                :title="__('common.operational_summary')"
                :description="__('equipment.quickly_consult_the_most_affected_equipment_the_most_recurri')"
            />

            <div class="grid gap-8 xl:grid-cols-3">
                <x-ui.analytics.list-card :title="__('equipment.equipment_with_the_most_breakdowns')" :description="__('equipment.ranking_of_the_most_frequently_used_equipment')" container_id="topEquipments" />
                <x-ui.analytics.list-card :title="__('room.most_affected_rooms')" :description="__('tickets.places_with_the_highest_number_of_occurrences')" container_id="topRooms" />
                <x-ui.analytics.list-card :title="__('equipment.most_active_technicians')" :description="__('common.employees_with_the_highest_number_of_interventions')" container_id="topTechnicians" />
            </div>
        </section>

        <div id="analyticsMessage" class="hidden rounded-2xl border border-[var(--border)] px-5 py-4 text-sm font-medium text-(--text-muted)"></div>
    </div>
</x-ui.partials.page-header>
@endsection
