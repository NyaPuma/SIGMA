@extends('ui.layout')

@section('page_key', 'rooms')

@section('content')
<x-ui.partials.page-header
    :title="__('room.rooms')"
    :subtitle="__('equipment.consult_and_organize_the_rooms_and_associated_equipment')"
>
    <x-slot:actions>
        <x-ui.page-actions.group>
            @if($user && $user->isAdmin())
                <x-ui.page-actions.create-link :href="route('ui.rooms.create')" :label="__('room.new_room')" />
            @endif
        </x-ui.page-actions.group>
    </x-slot:actions>

    <x-ui.listing.filter-panel>
        <x-ui.listing.filter-field for="filter_q" :label="__('common.search_term')">
            <input id="filter_q" type="text" placeholder="{{ __('room.search_by_room_name_or_code') }}"
                class="w-full rounded-xl border border-(--border) bg-(--surface-2) px-4 py-2.5 text-xs text-(--text) placeholder-(--text-soft) outline-none focus:border-primary focus:ring-1 focus:ring-primary transition-all">
        </x-ui.listing.filter-field>

        <x-ui.listing.filter-field for="filter_location" :label="__('common.location')">
            <input id="filter_location" type="text" placeholder="{{ __('ui.filter_by_location') }}"
                class="w-full rounded-xl border border-(--border) bg-(--surface-2) px-4 py-2.5 text-xs text-(--text) placeholder-(--text-soft) outline-none focus:border-primary focus:ring-1 focus:ring-primary transition-all">
        </x-ui.listing.filter-field>
    </x-ui.listing.filter-panel>

    <x-ui.listing.table-card
        table_id="roomsTable"
        body_id="roomsTableBody"
        :aria_label="__('room.list_of_rooms')"
        :loading_message="__('ui.loading_room_list')"
        :columns="4"
    >
        <x-slot:head>
            <tr>
                <th class="px-5 py-3.5 font-bold">{{ __('room.room_name') }}</th>
                <th class="px-5 py-3.5 font-bold">{{ __('common.location') }}</th>
                <th class="px-5 py-3.5 font-bold">{{ __('equipment.equipment_2') }}</th>
                <th class="px-5 py-3.5 font-bold text-right">{{ __('common.actions') }}</th>
            </tr>
        </x-slot:head>
    </x-ui.listing.table-card>

    <x-ui.listing.pagination>
        <span id="resultsCount"></span>
    </x-ui.listing.pagination>
</x-ui.partials.page-header>
@endsection
