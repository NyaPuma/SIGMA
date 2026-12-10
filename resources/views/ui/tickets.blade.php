@extends('ui.layout')

@section('page_key', 'tickets')

@section('content')
<x-ui.partials.page-header
    :title="__('tickets.Tickets')"
    :subtitle="__('tickets.search_filter_and_consult_recorded_occurrences')"
>
    <x-slot:actions>
        <x-ui.page-actions.group>
            @auth
                @if(auth()->user()->isAdmin() || auth()->user()->isCommonUser())
                    <x-ui.page-actions.create-link :href="'/ui/tickets/create'" :label="__('tickets.create_ticket')" />
                @endif
            @endauth
        </x-ui.page-actions.group>
    </x-slot:actions>

    <x-ui.listing.filter-panel>
        <x-ui.listing.filter-field for="filter_q" :label="__('common.search_term')" span="sm:col-span-2 lg:col-span-3 xl:col-span-4">
            <input id="filter_q" placeholder="{{ __('tickets.search_ticket_title_and_description') }}"
                class="w-full rounded-xl border border-(--border) bg-(--surface-2) px-3 py-2.5 text-xs text-(--text) placeholder-(--text-soft) outline-none focus:border-primary focus:ring-2 focus:ring-primary/10 transition-all">
        </x-ui.listing.filter-field>

<x-ui.listing.filter-field for="filter_status" :label="__('common.state')">
    <select id="filter_status" class="w-full rounded-xl border border-(--border) bg-(--surface-2) px-3 py-2.5 text-xs text-(--text) outline-none focus:border-primary focus:ring-2 focus:ring-primary/10 transition-all">
        <option value="">{{ __('common.all_2') }}</option>
        <option value="{{ \App\Enums\TicketStatusEnum::Open->value }}">{{ __('common.open') }}</option>
        <option value="{{ \App\Enums\TicketStatusEnum::InProgress->value }}">{{ __('common.ongoing') }}</option>
        <option value="{{ \App\Enums\TicketStatusEnum::Closed->value }}">{{ __('common.closed') }}</option>
        <option value="{{ \App\Enums\TicketStatusEnum::Cancelled->value }}">{{ __('ui.canceled') }}</option>
        <option value="{{ \App\Enums\TicketStatusEnum::PendingBudget->value }}">{{ __('common.pending_budget') }}</option>
        <option value="{{ \App\Enums\TicketStatusEnum::Rejected->value }}">{{ __('common.refused') }}</option>
    </select>
</x-ui.listing.filter-field>

        <x-ui.listing.filter-field for="filter_priority" :label="__('common.priority')">
            <select id="filter_priority" class="w-full rounded-xl border border-(--border) bg-(--surface-2) px-3 py-2.5 text-xs text-(--text) outline-none focus:border-primary focus:ring-2 focus:ring-primary/10 transition-all">
                <option value="">{{ __('common.all') }}</option>
                <option value="baixa">{{ __('tickets.low') }}</option>
                <option value="média">{{ __('common.medium') }}</option>
                <option value="alta">{{ __('tickets.high') }}</option>
                <option value="crítica">{{ __('common.review') }}</option>
            </select>
        </x-ui.listing.filter-field>

        <x-ui.listing.filter-field for="filter_date_from" :label="__('ticket_detail.opening_date_from')">
            <input id="filter_date_from" type="date" class="w-full rounded-xl border border-(--border) bg-(--surface-2) px-3 py-2 text-xs text-(--text) outline-none focus:border-primary focus:ring-2 focus:ring-primary/10 transition-all">
        </x-ui.listing.filter-field>

        <x-ui.listing.filter-field for="filter_date_to" :label="__('common.date_until')">
            <input id="filter_date_to" type="date" class="w-full rounded-xl border border-(--border) bg-(--surface-2) px-3 py-2 text-xs text-(--text) outline-none focus:border-primary focus:ring-2 focus:ring-primary/10 transition-all">
        </x-ui.listing.filter-field>
    </x-ui.listing.filter-panel>

    <x-ui.listing.table-card
        table_id="ticketsTable"
        body_id="ticketsBody"
        :aria_label="__('tickets.ticket_list')"
        :loading_message="__('tickets.loading_ticket_list')"
        :columns="8"
    >
        <x-slot:head>
            <tr>
                <th class="px-5 py-4 font-bold">{{ __('common.ID') }}</th>
                <th class="px-5 py-4 font-bold">{{ __('common.title') }}</th>
                <th class="px-5 py-4 font-bold">{{ __('common.priority') }}</th>
                <th class="px-5 py-4 font-bold">{{ __('common.state') }}</th>
                <th class="px-5 py-4 font-bold">{{ __('equipment.equipment') }}</th>
                <th class="px-5 py-4 font-bold">{{ __('room.room') }}</th>
                <th class="px-5 py-4 font-bold">{{ __('common.technical') }}</th>
                <th class="px-5 py-4 font-bold text-right">{{ __('common.actions') }}</th>
            </tr>
        </x-slot:head>
    </x-ui.listing.table-card>

    <x-ui.listing.pagination>
        <span id="resultsCount"></span>
    </x-ui.listing.pagination>
</x-ui.partials.page-header>
@endsection
