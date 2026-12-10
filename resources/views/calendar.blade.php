@extends('ui.layout')

@section('page_key', 'calendar')

@section('content')
    <x-ui.partials.page-header
        :title="__('common.operational_calendar')"
        :subtitle="__('tickets.view_technical_interventions_preventative_maintenance_schedu')"
    >
        <x-slot:actions>
            <div class="flex flex-wrap items-center gap-3 w-full sm:w-auto">
                <a href="/ui" class="w-full sm:w-auto inline-flex items-center justify-center px-4.5 py-2.5 bg-[var(--surface)] text-sm font-semibold text-[var(--text)] border border-[var(--border)] rounded-xl shadow-sm hover:bg-[var(--surface-2)] transition-all min-h-[44px]">
                    <svg class="w-4 h-4 mr-2 text-[var(--text-soft)]" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18"></path>
                    </svg>
                    {{ __('dashboard.Dashboard') }}
                </a>
                @auth
                    @if(auth()->user()->isAdmin())
                        <button data-action="schedule" class="w-full sm:w-auto inline-flex items-center justify-center px-5 py-2.5 bg-primary hover:bg-primary-hover text-sm font-bold text-(--on-primary) rounded-xl shadow-md transition-all min-h-[44px] cursor-pointer">
                            + {{ __('maintenance_plan.schedule_preventive') }}
                        </button>
                    @endif
                @endauth
            </div>
        </x-slot:actions>
        <div class="space-y-12 lg:space-y-16 animate-[fadeIn_0.2s_ease-out]">

            {{-- Operational Summary panel (above the calendar) --}}
            <div class="space-y-8">

                <div class="bg-[var(--surface)] border border-[var(--border)] rounded-3xl p-8 shadow-sm"
                    aria-labelledby="summary-title">
                    <div class="flex flex-col lg:flex-row lg:items-end lg:justify-between gap-6">
                        <div>
                            <span
                                class="inline-flex items-center gap-2 rounded-full border border-primary/20 bg-primary/10 px-4 py-1.5 text-xs font-semibold uppercase tracking-[0.14em] text-primary">
                                <span class="h-2 w-2 rounded-full bg-primary" aria-hidden="true"></span>
                                {{ __('common.smart_agenda') }}
                            </span>
                            <h2 id="summary-title" class="mt-4 text-lg font-bold text-[var(--text)]">
                                {{ __('common.operational_summary') }}
                            </h2>
                            <p class="text-xs text-[var(--text-soft)] mt-1.5">{{ __('dashboard.current_schedule_metrics') }}</p>
                        </div>
                        <div class="flex items-center gap-3">
                            <span class="relative flex h-2.5 w-2.5" aria-hidden="true">
                                <span
                                    class="animate-ping absolute inline-flex h-full w-full rounded-full bg-primary opacity-75"></span>
                                <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-primary"></span>
                            </span>
                            <p class="text-sm font-semibold text-[var(--text)]">
                                {{ __('common.active_sync') }}
                            </p>
                        </div>
                    </div>

                    <hr class="border-[var(--border)] my-6" aria-hidden="true">

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6 lg:gap-8">
                        <div class="p-6 bg-[var(--surface-2)] border border-[var(--border)] rounded-2xl">
                            <p class="text-[var(--text-soft)] text-xs font-semibold uppercase tracking-wider">
                                {{ __('common.total_events') }}
                            </p>
                            <div class="text-4xl font-black text-[var(--text)] mt-2" id="eventsTotal" aria-live="polite">
                                --
                            </div>
                        </div>

                        <div class="p-6 bg-[var(--surface-2)] border border-[var(--border)] rounded-2xl">
                            <p class="text-[var(--text-soft)] text-xs font-semibold uppercase tracking-wider">
                                {{ __('common.this_month') }}
                            </p>
                            <div class="text-4xl font-black text-[var(--text)] mt-2" id="monthTotal" aria-live="polite">
                                --
                            </div>
                        </div>

                        <div class="p-6 border border-[var(--border)] rounded-2xl bg-[var(--surface-2)]">
                            <p class="text-[var(--text-soft)] text-xs font-semibold uppercase tracking-wider">
                                {{ __('common.next_intervention') }}
                            </p>
                            <div class="flex items-center gap-3 mt-3">
                                <span class="relative flex h-2.5 w-2.5" aria-hidden="true">
                                    <span
                                        class="animate-ping absolute inline-flex h-full w-full rounded-full bg-primary opacity-75"></span>
                                    <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-primary"></span>
                                </span>
                                <p class="text-sm font-semibold text-[var(--text)]">
                                    {{ __('common.active_sync') }}
                                </p>
                            </div>
                            @if(auth()->user()->isAdmin() || auth()->user()->isTechnician())
                                <p class="text-xs text-[var(--text-soft)] mt-3">
                                    {{ __('common.drag_an_event_to_reschedule') }}
                                </p>
                            @endif
                        </div>
                    </div>
                </div>

                {{-- Calendar instance container --}}
                <div class="bg-[var(--surface)] border border-[var(--border)] rounded-3xl p-8 lg:p-10 shadow-sm">
                    <div id="calendar"
                         data-locale="{{ app()->getLocale() }}"
                         data-reschedule-prefix="{{ url('/calendar/events') }}"
                         data-btn-today="{{ __('common.today') }}"
                         data-btn-month="{{ __('common.month') }}"
                         data-btn-week="{{ __('common.week') }}"
                         data-btn-day="{{ __('common.day') }}"></div>

                    <div class="flex flex-wrap items-center gap-3 mt-6 pt-6 border-t border-[var(--border)]">
                        <span class="inline-flex items-center gap-2 rounded-full border border-primary/20 bg-primary/10 px-4 py-1.5 text-xs font-semibold text-primary">
                            <span class="flex h-4 w-4 items-center justify-center shrink-0"><svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z"/></svg></span>
                            {{ __('maintenance_plan.preventive_maintenance') }}
                        </span>
                        <span class="inline-flex items-center gap-2 rounded-full border border-info/20 bg-info/10 px-4 py-1.5 text-xs font-semibold text-info">
                            <span class="flex h-4 w-4 items-center justify-center shrink-0"><svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M11.42 15.17L17.25 21A2.652 2.652 0 0021 17.25l-5.877-5.877M11.42 15.17l2.496-3.03c.317-.384.74-.626 1.208-.766M11.42 15.17l-4.655 5.653a2.548 2.548 0 11-3.586-3.586l6.837-5.63m5.108-.233c.55-.164 1.163-.188 1.743-.14a4.5 4.5 0 004.486-6.336l-3.276 3.277a3.004 3.004 0 01-2.25-2.25l3.276-3.276a4.5 4.5 0 00-6.336 4.486c.091 1.076-.071 2.264-.904 2.95l-.102.085m-1.745 1.437L5.909 7.5H4.5L2.25 3.75l1.5-1.5L7.5 4.5v1.409l4.26 4.26m-1.745 1.437l1.745-1.437m6.615 8.206L15.75 15.75M4.867 19.125h.008v.008h-.008v-.008z"/></svg></span>
                            {{ __('common.intervention') }}
                        </span>
                        @if(auth()->user()->isAdmin() || auth()->user()->isTechnician())
                            <span class="inline-flex items-center gap-2 rounded-full border border-[var(--border)] bg-[var(--surface-2)] px-4 py-1.5 text-xs font-semibold text-[var(--text-soft)]">
                                <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.042 21.672L13.684 16.6m0 0l-2.51 2.225.569-9.47 5.227 7.917-3.286-.672zm-7.518-.267A8.25 8.25 0 1120.25 10.5M8.084 20.405A5.25 5.25 0 019.75 15.75"/></svg>
                                {{ __('common.drag_to_reschedule') }}
                            </span>
                        @endif
                    </div>
                </div>

            </div>
        </div>
    </x-ui.partials.page-header>

    {{-- MODAL DE DETALHES DE EVENTO --}}
    <div id="eventModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4 bg-black/60 backdrop-blur-sm"
        role="dialog" aria-modal="true" aria-labelledby="modalTitle">
        <div class="relative w-full max-w-md bg-[var(--surface)] border border-[var(--border)] rounded-3xl p-8 shadow-2xl animate-[fadeIn_0.15s_ease-out]"
            id="modalContent">
            <h2 id="modalTitle" class="text-lg font-bold text-[var(--text)] mb-2">{{ __('common.event_details') }}</h2>

            <div class="space-y-4 my-6">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-[var(--text-soft)]">{{ __('common.start') }}</p>
                    <p id="modalStart" class="text-sm font-medium text-[var(--text)]"></p>
                </div>
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-[var(--text-soft)]">{{ __('common.end') }}</p>
                    <p id="modalEnd" class="text-sm font-medium text-[var(--text)]"></p>
                </div>
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-[var(--text-soft)]">{{ __('equipment.equipment_technician') }}</p>
                    <p id="modalTechnician" class="text-sm font-medium text-[var(--text)]"></p>
                </div>
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-[var(--text-soft)]">{{ __('common.description') }}</p>
                    <p id="modalDescription" class="text-sm font-medium text-[var(--text)] whitespace-pre-line"></p>
                </div>
            </div>

            <div class="flex justify-end gap-3 mt-8">
                <a id="modalTicketLink" href="#"
                    class="hidden px-5 py-2.5 bg-primary hover:bg-primary-hover text-sm font-bold text-(--on-primary) rounded-xl transition-all cursor-pointer min-h-[44px]">
                    {{ __('tickets.open_ticket') }}
                </a>
                <button data-action="close-modal" id="closeModalBtn"
                    class="px-5 py-2.5 bg-[var(--surface-2)] hover:bg-[var(--border)] text-sm font-bold text-[var(--text)] border border-[var(--border)] rounded-xl transition-all cursor-pointer min-h-[44px]">
                    {{ __('ui.to_close') }}
                </button>
            </div>
        </div>
    </div>

    {{-- PREVENTIVE MAINTENANCE SCHEDULING MODAL --}}
    <div id="scheduleModal" data-schedule-url="{{ route('calendar.maintenance') }}" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4 bg-black/60 backdrop-blur-sm"
        role="dialog" aria-modal="true" aria-labelledby="scheduleModalTitle">
        <div class="relative w-full max-w-lg bg-[var(--surface)] border border-[var(--border)] rounded-3xl p-8 shadow-2xl animate-[fadeIn_0.15s_ease-out]">
            <div class="flex items-center justify-between pb-4 border-b border-[var(--border)]">
                <div>
                    <h2 id="scheduleModalTitle" class="flex items-center gap-2 text-lg font-bold text-[var(--text)]">
                        <svg class="h-5 w-5 shrink-0 text-[var(--text-soft)]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z"/></svg>
                        {{ __('maintenance_plan.schedule_preventative_maintenance') }}
                    </h2>
                    <p class="text-xs text-[var(--text-soft)] mt-0.5">{{ __('equipment.create_routine_proactive_scheduling_for_technicians') }}</p>
                </div>
                <button data-action="close-schedule" class="text-[var(--text-soft)] hover:text-[var(--text)] p-1 rounded-lg">✕</button>
            </div>

            <form id="preventiveForm" class="space-y-4 my-6">
                <div>
                    <label for="sched_title" class="mb-1 block text-xs font-bold uppercase tracking-wider text-[var(--text-soft)]">{{ __('common.intervention_title') }} *</label>
                    <input id="sched_title" type="text" required placeholder="{{ __('common.ex_quarterly_cleaning_of_filters') }}"
                        class="w-full rounded-xl border border-[var(--border)] bg-[var(--surface-2)] px-3 py-2.5 text-xs text-[var(--text)] outline-none focus:border-primary focus:ring-2 focus:ring-primary/10 transition-all">
                </div>

                <div>
                    <label for="sched_equipment_search" class="mb-1 block text-xs font-bold uppercase tracking-wider text-[var(--text-soft)]">{{ __('equipment.equipment') }} *</label>
                    <div class="relative">
                        <input id="sched_equipment_search" type="text" autocomplete="off" role="combobox"
                            aria-expanded="false" aria-controls="equipmentSuggestionsList"
                            aria-label="{{ __('equipment.search_for_equipment') }}"
                            placeholder="{{ __('common.write_to_search') }}"
                            class="w-full rounded-xl border border-[var(--border)] bg-[var(--surface-2)] px-3 py-2.5 text-xs text-[var(--text)] outline-none focus:border-primary focus:ring-2 focus:ring-primary/10 transition-all">
                        <input type="hidden" id="sched_equipment_id" name="equipment_id">
                        <div id="equipmentSuggestions" class="hidden equipment-search__dropdown" role="listbox" aria-label="{{ __('equipment.equipment_suggestions') }}">
                            <ul id="equipmentSuggestionsList" class="equipment-search__list"></ul>
                        </div>
                    </div>
                    <p id="equipmentSearchEmpty" class="hidden mt-1 text-xs font-semibold text-[var(--text-soft)]">
                        {{ __('equipment.select_a_device_from_the_list_of_suggestions') }}
                    </p>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label for="sched_date" class="mb-1 block text-xs font-bold uppercase tracking-wider text-[var(--text-soft)]">{{ __('common.date_and_time') }} *</label>
                        <input id="sched_date" type="datetime-local" required
                            class="w-full rounded-xl border border-[var(--border)] bg-[var(--surface-2)] px-3 py-2.5 text-xs text-[var(--text)] outline-none focus:border-primary focus:ring-2 focus:ring-primary/10 transition-all">
                    </div>
                    <div>
                        <label for="sched_technician_id" class="mb-1 block text-xs font-bold uppercase tracking-wider text-[var(--text-soft)]">{{ __('common.technician_optional') }}</label>
                        <select id="sched_technician_id"
                            data-placeholder-auto="{{ __('common.automatic_assignment') }}"
                            class="w-full rounded-xl border border-[var(--border)] bg-[var(--surface-2)] px-3 py-2.5 text-xs text-[var(--text)] outline-none focus:border-primary focus:ring-2 focus:ring-primary/10 transition-all">
                            <option value="">{{ __('common.automatic_assignment') }}</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label for="sched_description" class="mb-1 block text-xs font-bold uppercase tracking-wider text-[var(--text-soft)]">{{ __('common.assignment_notes') }}</label>
                    <textarea id="sched_description" rows="3" placeholder="{{ __('common.specific_instructions_for_the_technician') }}"
                        class="w-full rounded-xl border border-[var(--border)] bg-[var(--surface-2)] px-3 py-2 text-xs text-[var(--text)] outline-none focus:border-primary focus:ring-2 focus:ring-primary/10 transition-all"></textarea>
                </div>

                <div id="schedFeedback"
                     data-err-message="{{ __('messages.error_scheduling_preventive_maintenance') }}"
                     class="hidden text-xs font-bold text-danger p-2 rounded-lg bg-danger/10"></div>

                <div class="flex justify-end gap-3 pt-4 border-t border-[var(--border)]">
                    <button type="button" data-action="close-schedule"
                        class="px-5 py-2.5 bg-[var(--surface-2)] hover:bg-[var(--border)] text-xs font-bold text-[var(--text)] border border-[var(--border)] rounded-xl transition-all cursor-pointer min-h-[40px]">
                        {{ __('ui.cancel') }}
                    </button>
                    <button type="submit" id="btnSubmitSched"
                        data-label-scheduling="{{ __('common.scheduling') }}"
                        data-label-confirm="{{ __('ui.confirm_appointment') }}"
                        class="px-5 py-2.5 bg-primary hover:bg-primary-hover text-xs font-bold text-(--on-primary) rounded-xl shadow-md transition-all cursor-pointer min-h-[40px]">
                        {{ __('ui.confirm_appointment') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
@endsection

