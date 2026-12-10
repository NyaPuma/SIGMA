@extends('ui.layout')

@section('page_key', 'equipments')

@section('content')
<x-ui.partials.page-header
    :title="__('equipment.equipment_2')"
    :subtitle="__('equipment.centralized_inventory_of_equipment_locations_and_operational')"
>
    <x-slot:actions>
        <x-ui.page-actions.group>
            @if($user && $user->isAdmin())
                <x-ui.page-actions.create-link :href="route('ui.equipments.create')" :label="__('equipment.new_equipment')" />
            @endif
        </x-ui.page-actions.group>
    </x-slot:actions>

    <x-ui.listing.filter-panel>
        <x-ui.listing.filter-field for="filter_q" :label="__('common.search_term')" span="sm:col-span-2 lg:col-span-3 xl:col-span-4">
            <input id="filter_q" placeholder="{{ __('common.search_by_name_category_or_code') }}"
                class="w-full rounded-xl border border-(--border) bg-(--surface-2) px-3 py-2.5 text-xs text-(--text) placeholder-(--text-soft) outline-none focus:border-primary focus:ring-1 focus:ring-primary transition-all">
        </x-ui.listing.filter-field>

        <x-ui.listing.filter-field for="filter_status" :label="__('common.operational_status')">
            <select id="filter_status" class="w-full rounded-xl border border-(--border) bg-(--surface-2) px-3 py-2.5 text-xs text-(--text) outline-none focus:border-primary focus:ring-1 focus:ring-primary transition-all">
                <option value="">{{ __('common.all_2') }}</option>
                <option value="operacional">{{ __('equipment.operational_2') }}</option>
                <option value="manutenção">{{ __('equipment.under_maintenance') }}</option>
                <option value="avariado">{{ __('equipment.broken_down') }}</option>
                <option value="abatido">{{ __('equipment.written_off') }}</option>
            </select>
        </x-ui.listing.filter-field>
    </x-ui.listing.filter-panel>

    <x-ui.listing.table-card
        table_id="equipmentTable"
        body_id="equipmentTableBody"
        :aria_label="__('equipment.equipment_list')"
        :loading_message="__('equipment.loading_equipment_inventory')"
        :columns="5"
    >
        <x-slot:head>
            <tr>
                <th class="px-5 py-4 font-bold">{{ __('common.code_serial_no') }}</th>
                <th class="px-5 py-4 font-bold">{{ __('equipment.equipment') }}</th>
                <th class="px-5 py-4 font-bold">{{ __('room.room_location') }}</th>
                <th class="px-5 py-4 font-bold">{{ __('common.state') }}</th>
                <th class="px-5 py-4 font-bold text-right">{{ __('common.actions') }}</th>
            </tr>
        </x-slot:head>
    </x-ui.listing.table-card>

    <x-ui.listing.pagination />
</x-ui.partials.page-header>
@endsection
