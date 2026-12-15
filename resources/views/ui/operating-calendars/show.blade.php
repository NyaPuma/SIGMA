@extends('ui.layout')

@section('page_key', 'operating-calendar-detail')

@section('content')
@php
    $weekdays = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
    $formatter = new \IntlDateFormatter(app()->getLocale(), \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, 'UTC', \IntlDateFormatter::GREGORIAN, 'EEEE');
    $monday = today()->startOfWeek(\Carbon\CarbonInterface::MONDAY);
@endphp

<x-ui.partials.page-header :title="$calendar->name" :subtitle="$calendar->description ?? ''" :badge="$calendar->timezone" data-calendar-heading>
    <x-slot:actions>
        <x-ui.page-actions.group>
            <x-ui.page-actions.back-button :href="route('ui.operating-calendars.index')" :label="__('operating_calendar.title')" />
            @if($canManage)
                <x-ui.page-actions.create-link :href="route('ui.operating-calendars.revisions.create', $calendar)" :label="__('operating_calendar.new_revision')" />
            @endif
        </x-ui.page-actions.group>
    </x-slot:actions>

    <div id="operatingCalendarDetail"
         class="space-y-6"
         data-calendar-id="{{ $calendar->id }}"
         data-url-active="{{ route('admin.operating-calendars.active', $calendar) }}"
         data-url-metadata="{{ route('admin.operating-calendars.update', $calendar) }}"
         data-url-equipments="{{ url('/equipments') }}/__ID__/operating-calendar"
         data-active="{{ $calendar->active ? '1' : '0' }}"
         data-can-manage="{{ $canManage ? '1' : '0' }}">

        {{-- Activation --}}
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-(--border) bg-(--surface) p-4 shadow-sm">
            <div>
                <p class="text-[10px] font-bold uppercase tracking-wider text-(--text-soft)">{{ __('common.active') }}</p>
                <p class="mt-1 text-sm font-bold text-(--text)" id="calendarActiveLabel">{{ $calendar->active ? __('common.active') : __('common.inactive') }}</p>
            </div>
            @if($canManage)
                <button type="button" id="btnToggleCalendarActive"
                        data-msg-deactivate-confirm="{{ __('operating_calendar.deactivate_confirm') }}"
                        class="rounded-xl border border-(--border) px-3 py-2 text-xs font-bold text-(--text) transition hover:bg-(--surface-2)">
                    {{ $calendar->active ? __('common.inactive') : __('common.active') }}
                </button>
                <p id="calendarActiveFeedback" class="w-full text-xs font-medium text-danger" role="status" aria-live="polite"></p>
            @endif
        </div>

        {{-- Metadata: editable; the operating pattern stays in immutable revisions --}}
        @if($canManage)
            <div id="calendarMetadataSection" class="rounded-2xl border border-(--border) bg-(--surface) p-4 shadow-sm">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-[10px] font-bold uppercase tracking-wider text-(--text-soft)">{{ __('operating_calendar.calendar') }}</p>
                        <p id="calendarMetadataName" class="mt-1 truncate text-sm font-bold text-(--text)">{{ $calendar->name }}</p>
                        <p id="calendarMetadataDescription" class="mt-1 text-xs text-(--text-soft)">{{ $calendar->description ?: '—' }}</p>
                    </div>
                    <button type="button" id="btnEditCalendarMetadata"
                            aria-expanded="false" aria-controls="calendarMetadataForm"
                            class="rounded-xl border border-(--border) px-3 py-2 text-xs font-bold text-(--text) transition hover:bg-(--surface-2)">
                        {{ __('operating_calendar.edit_details') }}
                    </button>
                </div>

                <form id="calendarMetadataForm" class="mt-4 hidden space-y-3" novalidate
                      data-msg-required="{{ __('common.this_field_is_required') }}"
                      data-msg-saving="{{ __('ui.saving') }}"
                      data-msg-saved="{{ __('ui.saved_success') }}"
                      data-msg-error="{{ __('ui.save_error') }}">
                    <div>
                        <label for="calendarMetadataNameInput" class="mb-1 block text-[10px] font-bold uppercase tracking-wider text-(--text-soft)">{{ __('common.name') }}</label>
                        <input id="calendarMetadataNameInput" name="name" type="text" required maxlength="120"
                               value="{{ $calendar->name }}" aria-describedby="calendarMetadataNameError"
                               class="w-full rounded-xl border border-(--border) bg-(--surface-2) px-3 py-2 text-xs text-(--text) outline-none focus:border-primary">
                        <p id="calendarMetadataNameError" class="mt-1 hidden text-xs font-medium text-danger" role="alert"></p>
                    </div>
                    <div>
                        <label for="calendarMetadataDescriptionInput" class="mb-1 block text-[10px] font-bold uppercase tracking-wider text-(--text-soft)">{{ __('common.description') }}</label>
                        <textarea id="calendarMetadataDescriptionInput" name="description" rows="3" maxlength="1000"
                                  aria-describedby="calendarMetadataDescriptionError"
                                  class="w-full rounded-xl border border-(--border) bg-(--surface-2) px-3 py-2 text-xs text-(--text) outline-none focus:border-primary">{{ $calendar->description }}</textarea>
                        <p id="calendarMetadataDescriptionError" class="mt-1 hidden text-xs font-medium text-danger" role="alert"></p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="submit" id="calendarMetadataSubmit"
                                class="rounded-xl bg-primary px-4 py-2 text-xs font-black uppercase tracking-wider text-[var(--on-primary)] transition hover:opacity-90 disabled:opacity-50">
                            {{ __('ui.save_changes') }}
                        </button>
                        <button type="button" id="calendarMetadataCancel"
                                class="rounded-xl border border-(--border) px-4 py-2 text-xs font-bold text-(--text) transition hover:bg-(--surface-2)">
                            {{ __('ui.cancel_edit') }}
                        </button>
                    </div>
                </form>
                <p id="calendarMetadataFeedback" class="mt-2 text-xs font-medium" role="status" aria-live="polite"></p>
            </div>
        @endif

        {{-- Revisions --}}
        <div class="rounded-2xl border border-(--border) bg-(--surface) p-4 shadow-sm">
            <h2 class="mb-3 text-[10px] font-black uppercase tracking-wider text-(--text-soft)">{{ __('common.history') }} ({{ $calendar->revisions->count() }})</h2>
            <div class="space-y-3">
                @foreach($calendar->revisions->sortByDesc('revision') as $revision)
                    <div class="rounded-xl border {{ $currentRevision?->id === $revision->id ? 'border-primary/40 bg-primary/5' : 'border-(--border) bg-(--surface-2)' }} p-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-bold text-(--text)">#{{ $revision->revision }}</span>
                            <span class="font-mono text-[10px] text-(--text-soft)">{{ $revision->effective_from->toDateString() }} · {{ $revision->timezone }}</span>
                        </div>
                        <ul class="mt-2 grid gap-1 text-[10px] md:grid-cols-2">
                            @foreach($weekdays as $day => $label)
                                @php($shifts = $revision->shifts->where('weekday', $day))
                                <li class="flex justify-between gap-2">
                                    <span class="text-(--text-soft)">{{ ucfirst((string) $formatter->format($monday->copy()->addDays($day - 1)->timestamp)) }}</span>
                                    <span class="font-mono text-(--text)">{{ $shifts->isEmpty() ? '—' : $shifts->map(fn ($s) => substr((string) $s->start_time, 0, 5).'-'.substr((string) $s->end_time, 0, 5))->implode(', ') }}</span>
                                </li>
                            @endforeach
                        </ul>
                        @if($revision->exceptions->isNotEmpty())
                            <details class="mt-2">
                                <summary class="cursor-pointer text-[10px] font-bold uppercase text-(--text-soft)">{{ __('operating_calendar.exceptions') }} ({{ $revision->exceptions->count() }})</summary>
                                <ul class="mt-1 space-y-0.5 text-[10px]">
                                    @foreach($revision->exceptions as $exception)
                                        <li class="flex justify-between gap-2">
                                            <span class="font-mono">{{ $exception->date->toDateString() }}</span>
                                            <span class="text-(--text-soft)">
                                                {{ $exception->is_closed ? __('common.inactive') : $exception->intervals->map(fn ($i) => substr((string) $i->start_time, 0, 5).'-'.substr((string) $i->end_time, 0, 5))->implode(', ') }}
                                                @if($exception->notes) · {{ $exception->notes }} @endif
                                            </span>
                                        </li>
                                    @endforeach
                                </ul>
                            </details>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Equipment assignments --}}
        <div class="rounded-2xl border border-(--border) bg-(--surface) p-4 shadow-sm">
            <h2 class="mb-3 text-[10px] font-black uppercase tracking-wider text-(--text-soft)">{{ __('operating_calendar.assign_calendar') }}</h2>

            <div class="overflow-x-auto">
                <table class="min-w-full text-xs">
                    <thead class="text-[10px] uppercase tracking-wider text-(--text-soft)">
                        <tr class="border-b border-(--border)">
                            <th scope="col" class="px-2 py-2 text-left">{{ __('equipment.equipment') }}</th>
                            <th scope="col" class="px-2 py-2 text-left">{{ __('common.date') }}</th>
                            <th scope="col" class="px-2 py-2 text-left">{{ __('common.active') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-(--border)/60">
                        @forelse($calendar->assignments->sortByDesc('effective_from') as $assignment)
                            @php($state = \App\Http\Controllers\OperatingCalendarUiController::assignmentState($assignment))
                            <tr>
                                <td class="px-2 py-2 font-semibold text-(--text)">
                                    <a class="hover:underline" href="/ui/equipments/{{ $assignment->equipment_id }}">
                                        {{ $equipmentNames[$assignment->equipment_id] ?? '#'.$assignment->equipment_id }}
                                    </a>
                                </td>
                                <td class="px-2 py-2 font-mono text-(--text-soft)">{{ $assignment->effective_from->toDateString() }} &rarr; {{ $assignment->effective_to?->toDateString() ?? '∞' }}</td>
                                <td class="px-2 py-2">
                                    <span class="rounded px-1.5 py-0.5 text-[10px] font-bold uppercase {{ $state === 'current' ? 'bg-success/10 text-success' : ($state === 'future' ? 'bg-info/10 text-info' : 'bg-(--surface-2) text-(--text-soft)') }}">{{ $state }}</span>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="px-2 py-6 text-center italic text-(--text-soft)">{{ __('ui.no_results') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($canManage)
                <form id="assignCalendarForm" class="mt-4 grid gap-2 md:grid-cols-3" novalidate
                      data-msg-required="{{ __('common.this_field_is_required') }}"
                      data-msg-saving="{{ __('ui.saving') }}">
                    <div>
                        <label for="assignEquipmentSearch" class="mb-1 block text-[10px] font-bold uppercase tracking-wider text-(--text-soft)">{{ __('equipment.equipment') }}</label>
                        <input id="assignEquipmentSearch" type="text" readonly autocomplete="off" aria-haspopup="dialog" aria-required="true"
                               placeholder="{{ __('equipment.click_to_select_equipment') }}"
                               class="w-full cursor-pointer rounded-xl border border-(--border) bg-(--surface-2) px-3 py-2 text-xs text-(--text) outline-none">
                        <input id="assignEquipmentId" name="equipment_id" type="hidden">
                        <p id="assignEquipmentMeta" class="mt-1 hidden truncate font-mono text-[10px] text-(--text-soft)"></p>
                    </div>
                    <div>
                        <label for="assignEffectiveFrom" class="mb-1 block text-[10px] font-bold uppercase tracking-wider text-(--text-soft)">{{ __('common.date') }}</label>
                        <input id="assignEffectiveFrom" name="effective_from" type="date" value="{{ today()->toDateString() }}" required class="w-full rounded-xl border border-(--border) bg-(--surface-2) px-3 py-2 text-xs text-(--text) outline-none">
                    </div>
                    <div class="flex items-end gap-2">
                        <button type="submit" id="assignCalendarSubmit" class="rounded-xl bg-primary px-4 py-2 text-xs font-black uppercase tracking-wider text-[var(--on-primary)] transition hover:opacity-90 disabled:opacity-50">{{ __('common.register') }}</button>
                        <p id="assignCalendarFeedback" class="text-xs font-medium" role="status" aria-live="polite"></p>
                    </div>
                </form>
            @endif
        </div>
    </div>
</x-ui.partials.page-header>
@endsection
