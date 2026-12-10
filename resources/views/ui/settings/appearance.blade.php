@extends('ui.layout')

@section('page_key', 'definicoes-aparencia')

@section('content')
<x-ui.partials.page-header
    :title="__('dashboard.dashboard_appearance')"
    :subtitle="__('messages.choose_a_predefined_theme_your_preference_is_saved_per_user_')"
    badge="{{ __('common.appearance') }}"
/>

<form id="themeAppearanceForm" action="{{ route('ui.settings.appearance.update') }}" method="POST" class="space-y-6" novalidate>
    @csrf
    <input type="hidden" name="theme" value="{{ $activeTheme['id'] }}">

    <section class="theme-settings__panel" aria-labelledby="presets-title">
        <div class="theme-settings__presets-heading">
            <h2 id="presets-title">{{ __('ui.pre_defined_themes') }}</h2>
            <p>{{ __('dashboard.each_family_has_a_light_dark_pair_with_the_same_hue_the_pane') }}</p>
        </div>

        <div class="theme-settings__presets">
            @foreach (['light' => __('common.light_mode'), 'dark' => __('common.dark_mode')] as $mode => $modeLabel)
                <div class="theme-settings__presets-group" data-mode="{{ $mode }}">
                    <h3 class="theme-settings__presets-group-title">{{ $modeLabel }}</h3>
                    <div class="theme-settings__presets-grid">
                        @foreach ($presets as $id => $preset)
                            @if (($preset['mode'] ?? 'light') !== $mode)
                                @continue
                            @endif
                            <button
                                type="button"
                                class="theme-preset-card{{ $activeTheme['id'] === $id ? ' is-active' : '' }}"
                                data-preset="{{ $id }}"
                                aria-pressed="{{ $activeTheme['id'] === $id ? 'true' : 'false' }}"
                                aria-label="{{ $preset['label'] }}"
                            >
                                <span class="theme-preset-card__swatches">
                                    <span style="--swatch: {{ $preset['primary'] }}"></span>
                                    <span style="--swatch: {{ $preset['surface'] }}"></span>
                                    <span style="--swatch: {{ $preset['text'] }}"></span>
                                    <span style="--swatch: {{ $preset['text_soft'] }}"></span>
                                </span>
                                <span class="theme-preset-card__name">{{ $preset['label'] }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>

        <div class="theme-settings__actions theme-settings__actions--divider">
            <div>
                @if (session('status'))
                    <p class="text-sm font-semibold text-[var(--color-success)]">{{ session('status') }}</p>
                @endif
                <p id="themeMessage" aria-live="polite" class="theme-settings__notice">{{ __('common.choices_are_saved_automatically_the_theme_is_applied_across_') }}</p>
            </div>
            <p id="themeSaveStatus" class="theme-settings__save-status" aria-live="polite" role="status"></p>
        </div>
    </section>
</form>

<section class="theme-settings__preview" aria-label="{{ __('ui.theme_preview') }}">
    <div class="theme-settings__preview-heading">
        <h2>{{ __('common.real_time_preview') }}</h2>
        <p>{{ __('dashboard.see_how_theme_colors_appear_on_real_dashboard_components') }}</p>
    </div>

    <div class="theme-settings__preview-list">
        <section class="theme-settings__preview-card">
            <div class="theme-settings__preview-card-header">
                <div>
                    <p class="theme-settings__preview-label">{{ __('common.component') }}</p>
                    <span class="theme-settings__preview-title">{{ __('common.buttons_and_actions') }}</span>
                </div>
                <span class="theme-badge theme-badge--active">{{ __('common.primary') }}</span>
            </div>
            <div class="theme-settings__preview-actions">
                <button class="ui-button ui-button--primary" type="button">{{ __('ui.save') }}</button>
                <button class="ui-button ui-button--outline" type="button">{{ __('ui.cancel') }}</button>
                <button class="ui-button ui-button--danger" type="button">{{ __('ui.delete') }}</button>
            </div>
        </section>

        <section class="theme-settings__preview-card theme-settings__preview-card--status">
            <div class="theme-settings__preview-card-header">
                <div>
                    <p class="theme-settings__preview-label">{{ __('common.states') }}</p>
                    <span class="theme-settings__preview-title">{{ __('tickets.ticket_status') }}</span>
                </div>
                <span class="theme-badge theme-badge--urgent">{{ __('common.priority') }}</span>
            </div>
            <div class="theme-settings__status-badges">
                <span class="badge badge--open">{{ __('tickets.open') }}</span>
                <span class="badge badge--in-progress">{{ __('tickets.in_progress') }}</span>
                <span class="badge badge--resolved">{{ __('tickets.resolved') }}</span>
                <span class="badge badge--urgent">{{ __('tickets.urgent') }}</span>
            </div>
        </section>

        <section class="theme-settings__preview-card theme-settings__preview-card--status">
            <div class="theme-settings__preview-card-header">
                <div>
                    <p class="theme-settings__preview-label">{{ __('common.typography') }}</p>
                    <span class="theme-settings__preview-title">{{ __('common.text_hierarchy') }}</span>
                </div>
                <span class="theme-badge theme-badge--active">{{ __('common.readable') }}</span>
            </div>
            <div class="theme-settings__preview-typography">
                <span class="theme-settings__typography-title">{{ __('common.section_title') }}</span>
                <p class="theme-settings__typography-body">{{ __('dashboard.this_is_the_main_text_of_the_panel_designed_for_comfortable_') }}</p>
                <p class="theme-settings__typography-muted">{{ __('common.secondary_text_or_auxiliary_notes_with_accessible_contrast') }}</p>
            </div>
        </section>

        <section class="theme-settings__preview-card theme-settings__preview-card--status">
            <div class="theme-settings__preview-card-header">
                <div>
                    <p class="theme-settings__preview-label">{{ __('common.surfaces') }}</p>
                    <span class="theme-settings__preview-title">{{ __('common.card_and_borders') }}</span>
                </div>
                <span class="theme-badge theme-badge--active">{{ __('common.contrast') }}</span>
            </div>
            <div class="theme-settings__preview-surface">
                <span class="theme-settings__preview-surface-accent" aria-hidden="true"></span>
                <p class="theme-settings__status-title">{{ __('common.cardboard_with_alternative_surface') }}</p>
                <p class="theme-settings__status-copy">{{ __('common.surfaces_and_edges_structure_the_visual_hierarchy_without_de') }}</p>
            </div>
        </section>
    </div>
</section>
@endsection
