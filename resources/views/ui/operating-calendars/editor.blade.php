@extends('ui.layout')

@section('page_key', 'operating-calendar-editor')

@section('content')
@php
    $shiftsByDay = $revision?->shifts->groupBy('weekday') ?? collect();
    $editorTitle = $calendar ? __('operating_calendar.new_revision') : __('operating_calendar.new_calendar');
@endphp

<x-ui.partials.page-header :title="$editorTitle" :subtitle="$calendar?->name ?? ''">
    <x-slot:actions>
        <x-ui.page-actions.group>
            <x-ui.page-actions.back-button :href="$calendar ? route('ui.operating-calendars.show', $calendar) : route('ui.operating-calendars.index')" :label="__('operating_calendar.title')" />
        </x-ui.page-actions.group>
    </x-slot:actions>

    <form id="operatingCalendarEditorForm"
          class="space-y-6"
          novalidate
          data-mode="{{ $calendar ? 'revision' : 'create' }}"
          data-calendar-id="{{ $calendar?->id }}"
          data-url-submit="{{ $calendar ? route('admin.operating-calendars.revisions.store', $calendar) : route('admin.operating-calendars.store') }}"
          data-url-redirect="{{ $calendar ? route('ui.operating-calendars.show', $calendar) : route('ui.operating-calendars.index') }}"
          data-timezone="{{ $revision?->timezone ?? 'UTC' }}">

        @unless($calendar)
            <div class="grid gap-4 rounded-2xl border border-(--border) bg-(--surface) p-5 shadow-sm md:grid-cols-2">
                <div>
                    <label for="ocName" class="mb-1 block text-[10px] font-bold uppercase tracking-wider text-(--text-soft)">{{ __('common.name') }} *</label>
                    <input id="ocName" name="name" type="text" maxlength="120" required class="w-full rounded-xl border border-(--border) bg-(--surface-2) px-3 py-2 text-xs text-(--text) outline-none focus:border-primary">
                </div>
                <div>
                    <label for="ocDescription" class="mb-1 block text-[10px] font-bold uppercase tracking-wider text-(--text-soft)">{{ __('common.description') }}</label>
                    <input id="ocDescription" name="description" type="text" maxlength="1000" class="w-full rounded-xl border border-(--border) bg-(--surface-2) px-3 py-2 text-xs text-(--text) outline-none focus:border-primary">
                </div>
            </div>
        @endunless

        <div class="grid gap-4 rounded-2xl border border-(--border) bg-(--surface) p-5 shadow-sm md:grid-cols-2">
            <div>
                <label for="ocTimezone" class="mb-1 block text-[10px] font-bold uppercase tracking-wider text-(--text-soft)">{{ __('common.time_zone') }} *</label>
                <select id="ocTimezone" name="timezone" required class="w-full rounded-xl border border-(--border) bg-(--surface-2) px-3 py-2 text-xs text-(--text) outline-none focus:border-primary"></select>
            </div>
            <div>
                <label for="ocEffectiveFrom" class="mb-1 block text-[10px] font-bold uppercase tracking-wider text-(--text-soft)">{{ __('common.date') }} *</label>
                <input id="ocEffectiveFrom" name="effective_from" type="date" value="{{ today()->toDateString() }}" required class="w-full rounded-xl border border-(--border) bg-(--surface-2) px-3 py-2 text-xs text-(--text) outline-none focus:border-primary">
            </div>
        </div>

        <div class="rounded-2xl border border-(--border) bg-(--surface) p-5 shadow-sm">
            <h2 class="mb-3 text-[10px] font-black uppercase tracking-wider text-(--text-soft)">{{ __('operating_calendar.weekly_schedule') }}</h2>
            <div id="ocWeeklyEditor" class="space-y-2"></div>
        </div>

        <div class="rounded-2xl border border-(--border) bg-(--surface) p-5 shadow-sm">
            <div class="mb-3 flex items-center justify-between">
                <h2 class="text-[10px] font-black uppercase tracking-wider text-(--text-soft)">{{ __('operating_calendar.exceptions') }}</h2>
                <button type="button" id="ocAddException" class="rounded-lg border border-(--border) px-3 py-1.5 text-xs font-bold text-(--text) transition hover:bg-(--surface-2)">+</button>
            </div>
            <div id="ocExceptionsEditor" class="space-y-2"></div>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <button type="submit" id="ocSubmit" class="rounded-xl bg-primary px-5 py-2.5 text-xs font-black uppercase tracking-wider text-[var(--on-primary)] transition hover:opacity-90 disabled:opacity-50">{{ __('common.register') }}</button>
            <p id="ocFeedback" class="text-xs font-medium" role="status" aria-live="polite"></p>
        </div>
    </form>

    {{-- Existing shifts for the prefill; removed from the DOM by the editor module. --}}
    <script type="application/json" id="ocInitialData">@json($initialData)</script>
</x-ui.partials.page-header>
@endsection
