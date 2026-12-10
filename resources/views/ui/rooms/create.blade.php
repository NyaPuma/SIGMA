@extends('ui.layout')

@section('page_key', 'rooms-create')

@section('content')
<nav aria-label="{{ __('common.Breadcrumb') }}" class="mb-4">
    <ol class="flex flex-wrap items-center gap-1.5 text-sm">
        <li>
            <a href="{{ route('ui.index') }}" class="font-medium text-[var(--text-soft)] transition-colors hover:text-[var(--text)]">
                {{ __('dashboard.panel') }}
            </a>
        </li>
        <li aria-hidden="true" class="select-none text-[var(--text-soft)]">/</li>
        <li>
            <a href="{{ route('ui.rooms') }}" class="font-medium text-[var(--text-soft)] transition-colors hover:text-[var(--text)]">
                {{ __('room.rooms') }}
            </a>
        </li>
        <li aria-hidden="true" class="select-none text-[var(--text-soft)]">/</li>
        <li aria-current="page" class="font-semibold text-[var(--text)]">
            {{ __('ui.create_room') }}
        </li>
    </ol>
</nav>

<x-ui.partials.page-header
    :title="__('ui.create_room')"
    :subtitle="__('room.register_a_new_room_and_its_location_in_the_building')"
    :badge="__('room.room')"
>
    <x-slot:actions>
        <x-ui.page-actions.group>
            <x-ui.page-actions.back-button href="{{ route('ui.rooms') }}" :label="__('room.rooms')" />
        </x-ui.page-actions.group>
    </x-slot:actions>

    <div class="grid gap-6 xl:grid-cols-2 items-start">
        <div class="space-y-6">
            <form id="roomForm" class="space-y-6" novalidate data-room-form-mode="create">

                {{-- Room information --}}
                <x-ui.form.card
                    :title="__('room.room_information')"
                    icon='<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 21h16.5M4.5 3h15M5.25 3v18m13.5-18v18M9 6.75h1.5m-1.5 3h1.5m-1.5 3h1.5m3-6H15m-1.5 3H15m-1.5 3H15M9 21v-3.375c0-.621.504-1.125 1.125-1.125h3.75c.621 0 1.125.504 1.125 1.125V21"/></svg>'
                >
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-ui.form.field :id="'roomName'" :label="__('room.room_name')" :required="true">
                            <x-ui.form.input
                                id="roomName"
                                name="name"
                                type="text"
                                :value="old('name')"
                                :placeholder="__('room.ex_training_room_a')"
                                class="py-3"
                            />
                        </x-ui.form.field>

                        <x-ui.form.field :id="'roomCode'" :label="__('room.room_code')">
                            <x-ui.form.input
                                id="roomCode"
                                name="code"
                                type="text"
                                :value="old('code')"
                                :placeholder="__('common.ex_sal_a01')"
                                class="py-3"
                            />
                            <p class="mt-1.5 text-xs text-[var(--text-soft)]">{{ __('common.if_you_leave_it_empty_it_will_be_generated_automatically') }}</p>
                        </x-ui.form.field>

                        <div class="sm:col-span-2">
                            <x-ui.form.field :id="'roomDescription'" :label="__('common.description')">
                                <textarea id="roomDescription" name="description" rows="3" placeholder="{{ __('ui.available_resources_expected_use') }}" class="w-full resize-none rounded-2xl border border-[var(--border)] bg-[var(--surface-2)] px-4 py-3 text-sm text-[var(--text)] outline-none transition focus:border-primary focus:ring-4 focus:ring-primary/15">{{ old('description') }}</textarea>
                            </x-ui.form.field>
                        </div>
                    </div>
                </x-ui.form.card>

                {{-- Location & Capacity --}}
                <x-ui.form.card
                    :title="__('common.location_capacity')"
                    icon='<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 11-6 0 3 3 0 016 0zM19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z"/></svg>'
                >
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-ui.form.field :id="'roomBuilding'" :label="__('room.building')">
                            <x-ui.form.input
                                id="roomBuilding"
                                name="building"
                                type="text"
                                :value="old('building')"
                                :placeholder="__('room.ex_main_building')"
                                class="py-3"
                            />
                        </x-ui.form.field>

                        <x-ui.form.field :id="'roomFloor'" :label="__('common.floor')">
                            <x-ui.form.input
                                id="roomFloor"
                                name="floor"
                                type="text"
                                :value="old('floor')"
                                :placeholder="__('common.ex_2')"
                                class="py-3"
                            />
                        </x-ui.form.field>

                        <x-ui.form.field :id="'roomLocation'" :label="__('common.location')">
                            <x-ui.form.input
                                id="roomLocation"
                                name="location"
                                type="text"
                                :value="old('location')"
                                :placeholder="__('common.ex_north_wing')"
                                class="py-3"
                            />
                        </x-ui.form.field>

                        <x-ui.form.field :id="'roomCapacity'" :label="__('common.capacity_seats')">
                            <x-ui.form.input
                                id="roomCapacity"
                                name="capacity"
                                type="number"
                                min="0"
                                step="1"
                                :value="old('capacity')"
                                :placeholder="__('common.ex_25')"
                                class="py-3"
                            />
                        </x-ui.form.field>
                    </div>
                </x-ui.form.card>

                {{-- Disponibilidade & Notas --}}
                <x-ui.form.card
                    :title="__('common.availability_notes')"
                    icon='<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>'
                >
                    <div class="space-y-4">
                        <div class="flex items-center gap-3">
                            <input type="checkbox" id="roomActive" name="active" value="1" checked class="h-4 w-4 rounded border-[var(--border)] text-primary focus:ring-primary">
                            <div>
                                <label for="roomActive" class="text-sm font-semibold text-[var(--text)]">{{ __('common.availability') }}</label>
                                <p class="text-xs text-[var(--text-soft)]">{{ __('room.room_available_for_use') }}</p>
                            </div>
                        </div>

                        <x-ui.form.field :id="'roomNotes'" :label="__('common.internal_notes')">
                            <textarea id="roomNotes" name="notes" rows="3" placeholder="{{ __('maintenance_plan.only_visible_to_the_maintenance_team') }}" class="w-full resize-none rounded-2xl border border-[var(--border)] bg-[var(--surface-2)] px-4 py-3 text-sm text-[var(--text)] outline-none transition focus:border-primary focus:ring-4 focus:ring-primary/15">{{ old('notes') }}</textarea>
                        </x-ui.form.field>
                    </div>

                    <x-ui.form.message id="formMessage" />

                    <div class="pt-2 flex flex-wrap gap-3">
                        <x-ui.buttons.submit id="submitBtn" variant="primary" size="md" weight="semibold" class="rounded-2xl disabled:cursor-not-allowed disabled:opacity-50">
                            {{ __('ui.save_room') }}
                        </x-ui.buttons.submit>
                        <a href="{{ route('ui.rooms') }}" class="ui-button ui-button--outline inline-flex items-center justify-center rounded-2xl border border-[var(--border)] bg-[var(--surface)] px-5 py-3 text-sm font-semibold text-[var(--text)] transition hover:bg-[var(--surface-2)]">
                            {{ __('ui.cancel') }}
                        </a>
                    </div>
                </x-ui.form.card>
            </form>
        </div>

        <div class="space-y-6">
            {{-- Useful information --}}
            <x-ui.form.card
                :title="__('common.useful_information')"
                icon='<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z"/></svg>'
            >
                <ul class="space-y-3">
                    <li class="flex items-start gap-3">
                        <svg class="mt-0.5 h-4 w-4 shrink-0 text-success" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                        <p class="text-xs leading-5 text-[var(--text-soft)]">{{ __('common.if_you_leave_it_empty_it_will_be_generated_automatically') }}</p>
                    </li>
                    <li class="flex items-start gap-3">
                        <svg class="mt-0.5 h-4 w-4 shrink-0 text-success" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                        <p class="text-xs leading-5 text-[var(--text-soft)]">{{ __('common.capacity_is_used_to_calculate_occupancy_and_the_user_limit') }}</p>
                    </li>
                    <li class="flex items-start gap-3">
                        <svg class="mt-0.5 h-4 w-4 shrink-0 text-success" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                        <p class="text-xs leading-5 text-[var(--text-soft)]">{{ __('maintenance_plan.only_visible_to_the_maintenance_team') }}</p>
                    </li>
                </ul>
            </x-ui.form.card>
        </div>
    </div>
</x-ui.partials.page-header>
@endsection