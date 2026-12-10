@extends('ui.layout')

@section('page_key', 'stock-parts')

@section('content')
<x-ui.partials.page-header
    :title="__('stock.parts')"
    :subtitle="__('stock.parts_catalog_stock_control_and_location')"
>
    <x-slot:actions>
        <x-ui.page-actions.group>
            <x-ui.page-actions.back-button :href="route('ui.stock.dashboard')" :label="__('stock.back_to_stock')" />
            <x-ui.page-actions.export-link :href="route('stock.reports.low-stock.csv')" :label="__('stock.csv_stock_low')" />
            <x-ui.page-actions.export-link :href="route('stock.reports.inventory.csv')" :label="__('stock.csv_inventory')" />
            @if($user && $user->isAdmin())
                <x-ui.page-actions.create-link :href="route('ui.stock.parts.create')" :label="__('stock.new_part')" />
            @endif
        </x-ui.page-actions.group>
    </x-slot:actions>

    <x-ui.listing.filter-panel>
        <x-ui.listing.filter-field for="filter_q" :label="__('common.search_term')" span="sm:col-span-2 lg:col-span-3 xl:col-span-4">
            <input id="filter_q" placeholder="{{ __('common.search_by_name_sku_brand_or_reference') }}"
                class="w-full rounded-xl border border-(--border) bg-(--surface-2) px-3 py-2.5 text-xs text-(--text) placeholder-(--text-soft) outline-none focus:border-primary focus:ring-1 focus:ring-primary transition-all">
        </x-ui.listing.filter-field>

        <x-ui.listing.filter-field for="filter_status" :label="__('stock.stock_status')">
            <select id="filter_status" class="w-full rounded-xl border border-(--border) bg-(--surface-2) px-3 py-2.5 text-xs text-(--text) outline-none focus:border-primary focus:ring-1 focus:ring-primary transition-all">
                <option value="">{{ __('common.all_2') }}</option>
                <option value="low">{{ __('stock.low_stock_2') }}</option>
                <option value="out">{{ __('common.out_of_stock') }}</option>
            </select>
        </x-ui.listing.filter-field>

        <x-ui.listing.filter-field for="filter_category" :label="__('common.category')">
            <select id="filter_category" class="w-full rounded-xl border border-(--border) bg-(--surface-2) px-3 py-2.5 text-xs text-(--text) outline-none focus:border-primary focus:ring-1 focus:ring-primary transition-all">
                <option value="">{{ __('common.all') }}</option>
                @foreach($categories as $category)
                    <option value="{{ $category->id }}">{{ $category->name }}</option>
                @endforeach
            </select>
        </x-ui.listing.filter-field>
    </x-ui.listing.filter-panel>

    <x-ui.listing.table-card
        table_id="partsTable"
        body_id="partsTableBody"
        :aria_label="__('stock.parts_list')"
        :loading_message="__('stock.loading_parts')"
        :columns="7"
    >
        <x-slot:head>
            <tr>
                <th class="px-5 py-4 font-bold">{{ __('common.SKU') }}</th>
                <th class="px-5 py-4 font-bold">{{ __('stock.part') }}</th>
                <th class="px-5 py-4 font-bold">{{ __('stock.Stock') }}</th>
                <th class="px-5 py-4 font-bold">{{ __('common.price') }}</th>
                <th class="px-5 py-4 font-bold">{{ __('common.location') }}</th>
                <th class="px-5 py-4 font-bold">{{ __('common.state') }}</th>
                <th class="px-5 py-4 font-bold text-right">{{ __('common.actions') }}</th>
            </tr>
        </x-slot:head>
    </x-ui.listing.table-card>

    <x-ui.listing.pagination />
</x-ui.partials.page-header>
@endsection
