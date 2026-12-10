@extends('ui.layout')
@section('page_key', 'ticket-create')

@section('content')
<x-ui.partials.page-header
    :title="__('tickets.create_ticket')"
    :subtitle="__('tickets.register_a_new_maintenance_incident_with_technical_context_a')"
>
    {{-- Main Form Container --}}
    <div class="rounded-3xl border border-[var(--border)] bg-[var(--surface)] p-8 shadow-sm">

        <div class="mb-6 border-b border-[var(--border)] pb-4">
            <h2 class="text-sm font-bold text-[var(--text)]">{{ __('common.new_intervention_request') }}</h2>
            <p class="text-xs text-[var(--text-soft)] mt-0.5">{{ __('common.describe_the_situation_objectively_so_that_the_technical_tea') }}</p>
        </div>

        <form id="createTicketForm" class="space-y-6">

            {{-- Request Title --}}
            <div>
                <label for="ticketTitle" class="mb-2 block text-xs font-bold uppercase tracking-[0.2em] text-[var(--text-soft)]">{{ __('common.order_title') }}</label>
                <input type="text" id="ticketTitle" name="title" required class="w-full rounded-2xl border border-[var(--border)] bg-[var(--surface-2)] px-4 py-3 text-xs text-[var(--text)] outline-none focus:border-primary focus:ring-4 focus:ring-primary/15 transition-all" placeholder="{{ __('common.ex_anomalous_noise_in_the_main_engine_of_the_lathe') }}">
            </div>

            {{-- Detailed Description --}}
            <div>
                <label for="ticketDescription" class="mb-2 block text-xs font-bold uppercase tracking-[0.2em] text-[var(--text-soft)]">{{ __('common.detailed_description') }}</label>
                <textarea id="ticketDescription" name="description" rows="4" required class="w-full rounded-2xl border border-[var(--border)] bg-[var(--surface-2)] px-4 py-3 text-xs text-[var(--text)] outline-none focus:border-primary focus:ring-4 focus:ring-primary/15 resize-none transition-all" placeholder="{{ __('ticket_detail.detail_the_problem_that_occurred_noises_leaks_or_unusual_beh') }}"></textarea>
            </div>

            {{-- Urgency / Priority Level (Interactive Cards) --}}
            <div>
                <div class="flex items-center justify-between mb-2">
                    <span id="ticketPriority-label" class="block text-xs font-bold uppercase tracking-[0.2em] text-[var(--text-soft)]">{{ __('common.urgency_priority_level') }}</span>
                    <span class="text-xs text-[var(--text-soft)]">{{ __('common.select_the_real_impact_on_production') }}</span>
                </div>

                <input type="hidden" id="ticketPriority" name="priority" value="medium" required>

                <div class="grid gap-4 md:grid-cols-4" role="radiogroup" aria-labelledby="ticketPriority-label">
                    {{-- Low Card --}}
                    <div role="radio" tabindex="0" aria-checked="false" data-priority="baixa"
                        class="priority-card cursor-pointer rounded-2xl border border-[var(--border)] bg-[var(--surface-2)] p-4 transition-all hover:border-success/50">
                        <div class="flex items-center justify-between mb-2">
                            <div class="flex items-center gap-2">
                                <span class="text-xs font-bold text-success">{{ __('tickets.low') }}</span>
                            </div>
                            <span class="h-2 w-2 rounded-full bg-success"></span>
                        </div>
                        <p class="text-xs leading-relaxed text-[var(--text-soft)]">{{ __('maintenance_plan.light_maintenance_minor_anomaly_without_immediate_risk') }}</p>
                    </div>

                    {{-- Medium Card (Selected by default) --}}
                    <div role="radio" tabindex="0" aria-checked="true" data-priority="medium"
                        class="priority-card cursor-pointer rounded-2xl border-2 border-warning bg-[var(--surface-2)] p-4 transition-all shadow-sm">
                        <div class="flex items-center justify-between mb-2">
                            <div class="flex items-center gap-2">
                                <span class="text-xs font-bold text-warning">{{ __('common.medium') }}</span>
                            </div>
                            <span class="h-2 w-2 rounded-full bg-warning"></span>
                        </div>
                        <p class="text-xs leading-relaxed text-[var(--text-soft)]">{{ __('common.partial_degradation_conditioned_operation') }}</p>
                    </div>

                    {{-- High Card --}}
                    <div role="radio" tabindex="0" aria-checked="false" data-priority="alta"
                        class="priority-card cursor-pointer rounded-2xl border border-[var(--border)] bg-[var(--surface-2)] p-4 transition-all hover:border-danger/50">
                        <div class="flex items-center justify-between mb-2">
                            <div class="flex items-center gap-2">
                                <span class="text-xs font-bold text-danger">{{ __('tickets.high') }}</span>
                            </div>
                            <span class="h-2 w-2 rounded-full bg-danger"></span>
                        </div>
                        <p class="text-xs leading-relaxed text-[var(--text-soft)]">{{ __('common.critical_stop_line_or_machine_inoperative') }}</p>
                    </div>

                    {{-- Critical Card --}}
                    <div role="radio" tabindex="0" aria-checked="false" data-priority="critical"
                        class="priority-card cursor-pointer rounded-2xl border border-[var(--border)] bg-[var(--surface-2)] p-4 transition-all hover:border-purple-600/50">
                        <div class="flex items-center justify-between mb-2">
                            <div class="flex items-center gap-2">
                                <span class="text-xs font-bold text-purple-600">{{ __('common.review') }}</span>
                            </div>
                            <span class="h-2 w-2 rounded-full bg-purple-600"></span>
                        </div>
                        <p class="text-xs leading-relaxed text-[var(--text-soft)]">{{ __('ticket_media.immediate_emergency_risk_of_accident') }}</p>
                    </div>
                </div>
            </div>

            {{-- Equipment (Autocomplete) & Image --}}
            <div class="grid gap-4 lg:grid-cols-2">
                <div>
                    <label class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-[var(--text-soft)]">
                        {{ __('equipment.affected_equipment_asset') }}
                    </label>
                    <div class="relative">
                        <input type="text" id="equipmentSearchInput" autocomplete="off" placeholder="{{ __('equipment.click_to_select_equipment') }}"
                            class="w-full rounded-2xl border border-[var(--border)] bg-[var(--surface-2)] px-4 py-3 text-xs text-[var(--text)] outline-none focus:border-primary focus:ring-4 focus:ring-primary/15 transition-all">
                        <input type="hidden" id="selectedEquipmentId" name="equipment_id" required>
                    </div>
                </div>

                {{-- Upload Image --}}
                <div>
                    <label class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-[var(--text-soft)]">{{ __('ticket_media.insert_image_optional') }}</label>
                    <div class="flex items-center gap-3 w-full rounded-2xl border border-[var(--border)] bg-[var(--surface-2)] px-4 py-3">
                        <label for="ticketImage" class="cursor-pointer rounded-xl bg-[var(--surface)] border border-[var(--border)] px-3 py-1.5 text-xs font-semibold text-[var(--text)] hover:bg-[var(--surface-2)] transition">
                            {{ __('ticket_media.choose_file') }}
                        </label>
                        <input type="file" id="ticketImage" accept="image/*" class="hidden">
                        <span id="fileName" class="text-xs text-[var(--text-soft)] truncate">{{ __('ticket_media.no_files_selected') }}</span>
                    </div>
                </div>
            </div>

            {{-- Feedback Message --}}
            <div id="formMessage" class="min-h-6 text-xs font-medium text-[var(--text-soft)]"></div>

            {{-- Submit Button --}}
            <div class="mt-6 flex flex-wrap items-center gap-3">
                <button type="submit" id="submitBtn" class="inline-flex items-center justify-center rounded-xl px-6 py-3 text-xs font-black uppercase tracking-wider transition hover:opacity-90 disabled:opacity-50 shadow-lg shadow-primary/20 bg-primary text-[var(--on-primary)] cursor-pointer">
                    {{ __('tickets.save_ticket') }}
                </button>
                <a href="/ui/tickets" class="ui-button ui-button--outline inline-flex items-center justify-center rounded-2xl border border-[var(--border)] bg-[var(--surface)] px-5 py-3 text-sm font-semibold text-[var(--text)] transition hover:bg-[var(--surface-2)]">
                    {{ __('ui.cancel') }}
                </a>
            </div>
        </form>
    </div>
</x-ui.partials.page-header>
@endsection






