@extends('ui.layout')

@section('page_key', 'audits')

@section('content')
<x-ui.partials.page-header
    :title="__('messages.system_audit')"
    :subtitle="__('auth.traceability_history_of_actions_and_recording_of_changes_mad')"
>

    {{-- Filter Panel --}}
    <div class="mb-6 rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5 shadow-sm">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="sm:col-span-2 lg:col-span-3">
                <label for="filter_q" class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-[var(--text-soft)]">{{ __('common.general_search') }}</label>
                <input id="filter_q" placeholder="{{ __('auth.search_by_user_element_or_record_id') }}"
                    class="w-full rounded-xl border border-[var(--border)] bg-[var(--surface-2)] px-3 py-2.5 text-xs text-[var(--text)] placeholder-[var(--text-soft)] outline-none focus:border-primary focus:ring-1 focus:ring-primary transition-all">
            </div>

            <div>
                <label for="filter_event" class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-[var(--text-soft)]">{{ __('common.action_event') }}</label>
                <select id="filter_event" class="w-full rounded-xl border border-[var(--border)] bg-[var(--surface-2)] px-3 py-2.5 text-xs text-[var(--text)] outline-none focus:border-primary focus:ring-1 focus:ring-primary transition-all">
                    <option value="">{{ __('common.all_actions') }}</option>
                </select>
            </div>
        </div>

        <div class="mt-4 pt-4 border-t border-[var(--border)] flex flex-col-reverse items-stretch gap-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between sm:gap-2">
            <div class="flex items-center gap-2">
                <button id="btnSearch" class="inline-flex flex-1 sm:flex-none items-center justify-center px-4 py-2 bg-primary text-[var(--on-primary)] text-xs font-bold rounded-xl shadow-sm hover:bg-primary-hover transition-all cursor-pointer min-h-[36px]">
                    {{ __('ui.to_look_for') }}
                </button>
                <button id="btnClear" class="inline-flex flex-1 sm:flex-none items-center justify-center px-4 py-2 text-[var(--text)] border border-[var(--border)] text-xs font-semibold rounded-xl shadow-sm hover:bg-[var(--surface-2)] transition-all cursor-pointer min-h-[36px]">
                    {{ __('common.clear_filters') }}
                </button>
            </div>
            <span id="resultsCount" class="text-xs font-semibold text-[var(--text-soft)]"></span>
        </div>
    </div>

    {{-- Records Table --}}
    <div class="ui-listing-table w-full overflow-hidden bg-[var(--surface)] border border-[var(--border)] rounded-2xl shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full divide-y divide-[var(--border)] text-left text-sm">
                <thead class="bg-[var(--surface-2)] text-[var(--text-soft)] uppercase tracking-wider font-bold text-xs">
                    <tr>
                        <th class="px-5 py-4 font-bold">{{ __('common.log_id') }}</th>
                        <th class="px-5 py-4 font-bold">{{ __('common.user_operator') }}</th>
                        <th class="px-5 py-4 font-bold">{{ __('common.affected_element') }}</th>
                        <th class="px-5 py-4 font-bold">{{ __('common.reference') }}</th>
                        <th class="px-5 py-4 font-bold">{{ __('common.action_type') }}</th>
                        <th class="px-5 py-4 font-bold">{{ __('ui.previous_state') }}</th>
                        <th class="px-5 py-4 font-bold">{{ __('common.new_state') }}</th>
                        <th class="px-5 py-4 font-bold">{{ __('common.date_and_time') }}</th>
                    </tr>
                </thead>
                <tbody id="auditsTableBody" class="divide-y divide-[var(--border)] text-[var(--text)]">
                    <tr>
                        <td colspan="8" class="px-5 py-12 text-center text-xs text-[var(--text-soft)]">
                            <div class="flex items-center justify-center gap-2">
                                <span class="w-2 h-2 rounded-full bg-primary animate-pulse"></span>
                                {{ __('ui.loading_history') }}
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    {{-- Pagination --}}
    <div id="pagination" class="ui-listing-pagination mt-5 flex items-center justify-between text-xs text-[var(--text-soft)] px-1"></div>
</x-ui.partials.page-header>

@endsection

