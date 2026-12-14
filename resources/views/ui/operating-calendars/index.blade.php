@extends('ui.layout')

@section('content')
<x-ui.partials.page-header :title="__('operating_calendar.title')">
    <x-slot:actions>
        <x-ui.page-actions.group>
            <x-ui.page-actions.back-button href="/ui" :label="__('dashboard.return_to_dashboard')" />
            @if($canManage)
                <x-ui.page-actions.create-link :href="route('ui.operating-calendars.create')" :label="__('operating_calendar.new_calendar')" />
            @endif
        </x-ui.page-actions.group>
    </x-slot:actions>

    <form method="GET" action="{{ route('ui.operating-calendars.index') }}" class="mb-4 flex flex-wrap items-end gap-2">
        <label class="sr-only" for="calendarSearch">{{ __('operating_calendar.search') }}</label>
        <input id="calendarSearch" type="search" name="q" value="{{ $search }}" placeholder="{{ __('operating_calendar.search') }}"
            class="w-full max-w-xs rounded-xl border border-(--border) bg-(--surface-2) px-3 py-2 text-xs text-(--text) outline-none focus:border-primary">
        <label class="sr-only" for="calendarActive">{{ __('common.active') }}</label>
        <select id="calendarActive" name="active" class="rounded-xl border border-(--border) bg-(--surface-2) px-3 py-2 text-xs text-(--text) outline-none focus:border-primary">
            <option value="">{{ __('common.all_2') }}</option>
            <option value="1" @selected($activeFilter === '1')>{{ __('common.active') }}</option>
            <option value="0" @selected($activeFilter === '0')>{{ __('common.inactive') }}</option>
        </select>
        <button type="submit" class="rounded-xl border border-(--border) bg-(--surface) px-3 py-2 text-xs font-bold text-(--text) transition hover:bg-(--surface-2)">{{ __('operating_calendar.search') }}</button>
        <a href="{{ route('ui.operating-calendars.index') }}" class="rounded-xl border border-(--border) px-3 py-2 text-xs font-bold text-(--text-soft) transition hover:text-(--text)">{{ __('operating_calendar.clear') }}</a>
    </form>

    <div class="overflow-x-auto rounded-2xl border border-(--border) bg-(--surface) shadow-sm">
        <table class="min-w-full text-xs" aria-label="{{ __('operating_calendar.title') }}">
            <thead class="text-[10px] uppercase tracking-wider text-(--text-soft)">
                <tr class="border-b border-(--border)">
                    <th scope="col" class="px-4 py-3 text-left">{{ __('common.name') }}</th>
                    <th scope="col" class="px-4 py-3 text-left">{{ __('common.time_zone') }}</th>
                    <th scope="col" class="px-4 py-3 text-left">{{ __('common.active') }}</th>
                    <th scope="col" class="px-4 py-3 text-left">#</th>
                    <th scope="col" class="px-4 py-3 text-right">{{ __('common.actions') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-(--border)/60">
                @forelse($calendars as $calendar)
                    <tr class="hover:bg-(--surface-2)/50">
                        <td class="px-4 py-3">
                            <div class="font-semibold text-(--text)">{{ $calendar->name }}</div>
                            @if($calendar->description)
                                <div class="mt-0.5 text-[10px] text-(--text-soft)">{{ $calendar->description }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 font-mono text-(--text-soft)">{{ $calendar->timezone }}</td>
                        <td class="px-4 py-3">
                            <span class="rounded-lg px-2 py-0.5 text-[10px] font-bold uppercase {{ $calendar->active ? 'bg-success/10 text-success' : 'bg-(--surface-2) text-(--text-soft)' }}">
                                {{ $calendar->active ? __('common.active') : __('common.inactive') }}
                            </span>
                        </td>
                        <td class="px-4 py-3 font-mono text-(--text-soft)">{{ $calendar->revisions_count }}</td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('ui.operating-calendars.show', $calendar) }}" class="rounded-lg border border-(--border) bg-(--surface) px-3 py-1.5 text-xs font-semibold text-(--text) transition hover:bg-(--surface-2)">{{ __('maintenance_plan.edit') }}</a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-8 text-center italic text-(--text-soft)">{{ __('ui.no_results') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $calendars->links() }}</div>
</x-ui.partials.page-header>
@endsection
