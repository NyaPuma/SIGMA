<?php

namespace App\Services;

use App\Models\User;

/**
 * Single source of truth for preset themes (14 families × light/dark = 28 themes).
 *
 * The colours live here, in code: a theme is applied by generating CSS variables from
 * the preset (`ThemeController::customCss`), and the only thing persisted per user is
 * the preset id in `users.theme`. Each family has a light/dark pair with the same hue —
 * the light/dark toggle button switches to the equivalent and saves it.
 */
final class ThemePresetService
{
    /**
     * Default theme applied to guests and to users without a saved preference.
     */
    public const DEFAULT_THEME = 'light-orange';

    /**
     * Field name -> CSS token mapping.
     */
    private const TOKENS = [
        'primary' => '--color-primary',
        'text' => '--color-text',
        'text_soft' => '--color-text-soft',
        'surface' => '--color-surface',
        'surface_alt' => '--color-surface-alt',
        'border' => '--color-border',
        'ticket_open' => '--color-ticket-open',
        'ticket_in_progress' => '--color-ticket-in-progress',
        'ticket_resolved' => '--color-ticket-resolved',
        'ticket_urgent' => '--color-ticket-urgent',
    ];

    /**
     * @return array<string, array<string, string>> id do tema -> preset
     */
    public function all(): array
    {
        return [
            'light-orange' => [
                'label' => __('common.industrial_orange'),
                'mode' => 'light',
                'family' => 'orange',
                'primary' => '#ea580c',
                'text' => '#0f172a',
                'text_soft' => '#475569',
                'surface' => '#ffffff',
                'surface_alt' => '#e2e8f0',
                'border' => '#cbd5e1',
                'ticket_open' => '#2563eb',
                'ticket_in_progress' => '#d97706',
                'ticket_resolved' => '#059669',
                'ticket_urgent' => '#dc2626',
            ],
            'dark-orange' => [
                'label' => __('common.night_orange'),
                'mode' => 'dark',
                'family' => 'orange',
                'primary' => '#f97316',
                'text' => '#f8fafc',
                'text_soft' => '#94a3b8',
                'surface' => '#0f172a',
                'surface_alt' => '#1e293b',
                'border' => '#334155',
                'ticket_open' => '#3b82f6',
                'ticket_in_progress' => '#fbbf24',
                'ticket_resolved' => '#34d399',
                'ticket_urgent' => '#f87171',
            ],
            'light-blue' => [
                'label' => __('common.professional_blue'),
                'mode' => 'light',
                'family' => 'blue',
                'primary' => '#1d4ed8',
                'text' => '#0f172a',
                'text_soft' => '#475569',
                'surface' => '#ffffff',
                'surface_alt' => '#e2e8f0',
                'border' => '#cbd5e1',
                'ticket_open' => '#2563eb',
                'ticket_in_progress' => '#d97706',
                'ticket_resolved' => '#059669',
                'ticket_urgent' => '#dc2626',
            ],
            'dark-blue' => [
                'label' => __('common.night_blue'),
                'mode' => 'dark',
                'family' => 'blue',
                'primary' => '#60a5fa',
                'text' => '#f8fafc',
                'text_soft' => '#94a3b8',
                'surface' => '#0f172a',
                'surface_alt' => '#1e293b',
                'border' => '#334155',
                'ticket_open' => '#3b82f6',
                'ticket_in_progress' => '#fbbf24',
                'ticket_resolved' => '#34d399',
                'ticket_urgent' => '#f87171',
            ],
            'light-green' => [
                'label' => __('common.green_health'),
                'mode' => 'light',
                'family' => 'green',
                'primary' => '#047857',
                'text' => '#0f172a',
                'text_soft' => '#475569',
                'surface' => '#ffffff',
                'surface_alt' => '#e2e8f0',
                'border' => '#cbd5e1',
                'ticket_open' => '#2563eb',
                'ticket_in_progress' => '#d97706',
                'ticket_resolved' => '#059669',
                'ticket_urgent' => '#dc2626',
            ],
            'dark-green' => [
                'label' => __('common.night_green'),
                'mode' => 'dark',
                'family' => 'green',
                'primary' => '#34d399',
                'text' => '#f8fafc',
                'text_soft' => '#94a3b8',
                'surface' => '#0f172a',
                'surface_alt' => '#1e293b',
                'border' => '#334155',
                'ticket_open' => '#3b82f6',
                'ticket_in_progress' => '#fbbf24',
                'ticket_resolved' => '#34d399',
                'ticket_urgent' => '#f87171',
            ],
            'light-wine' => [
                'label' => __('common.formal_wine'),
                'mode' => 'light',
                'family' => 'wine',
                'primary' => '#991b1b',
                'text' => '#0f172a',
                'text_soft' => '#475569',
                'surface' => '#ffffff',
                'surface_alt' => '#e2e8f0',
                'border' => '#cbd5e1',
                'ticket_open' => '#2563eb',
                'ticket_in_progress' => '#d97706',
                'ticket_resolved' => '#059669',
                'ticket_urgent' => '#dc2626',
            ],
            'dark-wine' => [
                'label' => __('common.night_wine'),
                'mode' => 'dark',
                'family' => 'wine',
                'primary' => '#f87171',
                'text' => '#f8fafc',
                'text_soft' => '#94a3b8',
                'surface' => '#0f172a',
                'surface_alt' => '#1e293b',
                'border' => '#334155',
                'ticket_open' => '#3b82f6',
                'ticket_in_progress' => '#fbbf24',
                'ticket_resolved' => '#34d399',
                'ticket_urgent' => '#f87171',
            ],
            'light-purple' => [
                'label' => __('equipment.creative_purple'),
                'mode' => 'light',
                'family' => 'purple',
                'primary' => '#6d28d9',
                'text' => '#0f172a',
                'text_soft' => '#475569',
                'surface' => '#ffffff',
                'surface_alt' => '#e2e8f0',
                'border' => '#cbd5e1',
                'ticket_open' => '#2563eb',
                'ticket_in_progress' => '#d97706',
                'ticket_resolved' => '#059669',
                'ticket_urgent' => '#dc2626',
            ],
            'dark-purple' => [
                'label' => __('common.night_purple'),
                'mode' => 'dark',
                'family' => 'purple',
                'primary' => '#a78bfa',
                'text' => '#f8fafc',
                'text_soft' => '#94a3b8',
                'surface' => '#0f172a',
                'surface_alt' => '#1e293b',
                'border' => '#334155',
                'ticket_open' => '#3b82f6',
                'ticket_in_progress' => '#fbbf24',
                'ticket_resolved' => '#34d399',
                'ticket_urgent' => '#f87171',
            ],
            'light-teal' => [
                'label' => __('common.technical_turquoise'),
                'mode' => 'light',
                'family' => 'teal',
                'primary' => '#0f766e',
                'text' => '#0f172a',
                'text_soft' => '#475569',
                'surface' => '#ffffff',
                'surface_alt' => '#e2e8f0',
                'border' => '#cbd5e1',
                'ticket_open' => '#2563eb',
                'ticket_in_progress' => '#d97706',
                'ticket_resolved' => '#059669',
                'ticket_urgent' => '#dc2626',
            ],
            'dark-teal' => [
                'label' => __('common.night_turquoise'),
                'mode' => 'dark',
                'family' => 'teal',
                'primary' => '#2dd4bf',
                'text' => '#f8fafc',
                'text_soft' => '#94a3b8',
                'surface' => '#0f172a',
                'surface_alt' => '#1e293b',
                'border' => '#334155',
                'ticket_open' => '#3b82f6',
                'ticket_in_progress' => '#fbbf24',
                'ticket_resolved' => '#34d399',
                'ticket_urgent' => '#f87171',
            ],
            'light-gold' => [
                'label' => __('common.classic_gold'),
                'mode' => 'light',
                'family' => 'gold',
                'primary' => '#92400e',
                'text' => '#0f172a',
                'text_soft' => '#475569',
                'surface' => '#ffffff',
                'surface_alt' => '#e2e8f0',
                'border' => '#cbd5e1',
                'ticket_open' => '#2563eb',
                'ticket_in_progress' => '#d97706',
                'ticket_resolved' => '#059669',
                'ticket_urgent' => '#dc2626',
            ],
            'dark-gold' => [
                'label' => __('common.night_gold'),
                'mode' => 'dark',
                'family' => 'gold',
                'primary' => '#fbbf24',
                'text' => '#f8fafc',
                'text_soft' => '#94a3b8',
                'surface' => '#0f172a',
                'surface_alt' => '#1e293b',
                'border' => '#334155',
                'ticket_open' => '#3b82f6',
                'ticket_in_progress' => '#fbbf24',
                'ticket_resolved' => '#34d399',
                'ticket_urgent' => '#f87171',
            ],
            'light-graphite' => [
                'label' => __('common.urban_graffiti'),
                'mode' => 'light',
                'family' => 'graphite',
                'primary' => '#334155',
                'text' => '#0f172a',
                'text_soft' => '#475569',
                'surface' => '#ffffff',
                'surface_alt' => '#e2e8f0',
                'border' => '#cbd5e1',
                'ticket_open' => '#2563eb',
                'ticket_in_progress' => '#d97706',
                'ticket_resolved' => '#059669',
                'ticket_urgent' => '#dc2626',
            ],
            'dark-graphite' => [
                'label' => __('common.night_graffiti'),
                'mode' => 'dark',
                'family' => 'graphite',
                'primary' => '#94a3b8',
                'text' => '#f8fafc',
                'text_soft' => '#94a3b8',
                'surface' => '#0f172a',
                'surface_alt' => '#1e293b',
                'border' => '#334155',
                'ticket_open' => '#3b82f6',
                'ticket_in_progress' => '#fbbf24',
                'ticket_resolved' => '#34d399',
                'ticket_urgent' => '#f87171',
            ],
            'light-pink' => [
                'label' => __('common.contemporary_pink'),
                'mode' => 'light',
                'family' => 'pink',
                'primary' => '#be185d',
                'text' => '#0f172a',
                'text_soft' => '#475569',
                'surface' => '#ffffff',
                'surface_alt' => '#e2e8f0',
                'border' => '#cbd5e1',
                'ticket_open' => '#2563eb',
                'ticket_in_progress' => '#d97706',
                'ticket_resolved' => '#059669',
                'ticket_urgent' => '#dc2626',
            ],
            'dark-pink' => [
                'label' => __('common.night_rose'),
                'mode' => 'dark',
                'family' => 'pink',
                'primary' => '#f472b6',
                'text' => '#f8fafc',
                'text_soft' => '#94a3b8',
                'surface' => '#0f172a',
                'surface_alt' => '#1e293b',
                'border' => '#334155',
                'ticket_open' => '#3b82f6',
                'ticket_in_progress' => '#fbbf24',
                'ticket_resolved' => '#34d399',
                'ticket_urgent' => '#f87171',
            ],
            'light-lemon' => [
                'label' => __('common.lemon_energy'),
                'mode' => 'light',
                'family' => 'lemon',
                'primary' => '#a16207',
                'text' => '#0f172a',
                'text_soft' => '#475569',
                'surface' => '#ffffff',
                'surface_alt' => '#e2e8f0',
                'border' => '#cbd5e1',
                'ticket_open' => '#2563eb',
                'ticket_in_progress' => '#d97706',
                'ticket_resolved' => '#059669',
                'ticket_urgent' => '#dc2626',
            ],
            'dark-lemon' => [
                'label' => __('common.night_lemon'),
                'mode' => 'dark',
                'family' => 'lemon',
                'primary' => '#facc15',
                'text' => '#f8fafc',
                'text_soft' => '#94a3b8',
                'surface' => '#0f172a',
                'surface_alt' => '#1e293b',
                'border' => '#334155',
                'ticket_open' => '#3b82f6',
                'ticket_in_progress' => '#fbbf24',
                'ticket_resolved' => '#34d399',
                'ticket_urgent' => '#f87171',
            ],
            'light-indigo' => [
                'label' => __('common.indigo_focus'),
                'mode' => 'light',
                'family' => 'indigo',
                'primary' => '#4338ca',
                'text' => '#0f172a',
                'text_soft' => '#475569',
                'surface' => '#ffffff',
                'surface_alt' => '#e2e8f0',
                'border' => '#cbd5e1',
                'ticket_open' => '#2563eb',
                'ticket_in_progress' => '#d97706',
                'ticket_resolved' => '#059669',
                'ticket_urgent' => '#dc2626',
            ],
            'dark-indigo' => [
                'label' => __('common.night_indigo'),
                'mode' => 'dark',
                'family' => 'indigo',
                'primary' => '#818cf8',
                'text' => '#f8fafc',
                'text_soft' => '#94a3b8',
                'surface' => '#0f172a',
                'surface_alt' => '#1e293b',
                'border' => '#334155',
                'ticket_open' => '#3b82f6',
                'ticket_in_progress' => '#fbbf24',
                'ticket_resolved' => '#34d399',
                'ticket_urgent' => '#f87171',
            ],
            'light-cyan' => [
                'label' => __('common.technical_cyan'),
                'mode' => 'light',
                'family' => 'cyan',
                'primary' => '#0e7490',
                'text' => '#0f172a',
                'text_soft' => '#475569',
                'surface' => '#ffffff',
                'surface_alt' => '#e2e8f0',
                'border' => '#cbd5e1',
                'ticket_open' => '#2563eb',
                'ticket_in_progress' => '#d97706',
                'ticket_resolved' => '#059669',
                'ticket_urgent' => '#dc2626',
            ],
            'dark-cyan' => [
                'label' => __('common.night_cyan'),
                'mode' => 'dark',
                'family' => 'cyan',
                'primary' => '#22d3ee',
                'text' => '#f8fafc',
                'text_soft' => '#94a3b8',
                'surface' => '#0f172a',
                'surface_alt' => '#1e293b',
                'border' => '#334155',
                'ticket_open' => '#3b82f6',
                'ticket_in_progress' => '#fbbf24',
                'ticket_resolved' => '#34d399',
                'ticket_urgent' => '#f87171',
            ],
            'light-fuchsia' => [
                'label' => __('common.vibrant_fuchsia'),
                'mode' => 'light',
                'family' => 'fuchsia',
                'primary' => '#a21caf',
                'text' => '#0f172a',
                'text_soft' => '#475569',
                'surface' => '#ffffff',
                'surface_alt' => '#e2e8f0',
                'border' => '#cbd5e1',
                'ticket_open' => '#2563eb',
                'ticket_in_progress' => '#d97706',
                'ticket_resolved' => '#059669',
                'ticket_urgent' => '#dc2626',
            ],
            'dark-fuchsia' => [
                'label' => __('common.night_fuchsia'),
                'mode' => 'dark',
                'family' => 'fuchsia',
                'primary' => '#e879f9',
                'text' => '#f8fafc',
                'text_soft' => '#94a3b8',
                'surface' => '#0f172a',
                'surface_alt' => '#1e293b',
                'border' => '#334155',
                'ticket_open' => '#3b82f6',
                'ticket_in_progress' => '#fbbf24',
                'ticket_resolved' => '#34d399',
                'ticket_urgent' => '#f87171',
            ],
            'light-brown' => [
                'label' => __('common.classic_brown'),
                'mode' => 'light',
                'family' => 'brown',
                'primary' => '#7c2d12',
                'text' => '#0f172a',
                'text_soft' => '#475569',
                'surface' => '#ffffff',
                'surface_alt' => '#e2e8f0',
                'border' => '#cbd5e1',
                'ticket_open' => '#2563eb',
                'ticket_in_progress' => '#d97706',
                'ticket_resolved' => '#059669',
                'ticket_urgent' => '#dc2626',
            ],
            'dark-brown' => [
                'label' => __('common.night_brown'),
                'mode' => 'dark',
                'family' => 'brown',
                'primary' => '#d6a35a',
                'text' => '#f8fafc',
                'text_soft' => '#94a3b8',
                'surface' => '#0f172a',
                'surface_alt' => '#1e293b',
                'border' => '#334155',
                'ticket_open' => '#3b82f6',
                'ticket_in_progress' => '#fbbf24',
                'ticket_resolved' => '#34d399',
                'ticket_urgent' => '#f87171',
            ],
        ];
    }

    /** @return array<string, mixed>|null */
    public function find(string $id): ?array
    {
        $preset = $this->all()[$id] ?? null;

        if ($preset === null) {
            return null;
        }

        $preset['id'] = $id;

        return $preset;
    }

    /**
     * Family pair with opposite mode (light <-> dark).
     */
    /** @return array<string, mixed>|null */
    public function paired(string $id): ?array
    {
        $preset = $this->find($id);

        if ($preset === null) {
            return null;
        }

        foreach ($this->all() as $candidateId => $candidate) {
            if ($candidate['family'] === $preset['family'] && $candidate['mode'] !== $preset['mode']) {
                return $this->find($candidateId);
            }
        }

        return null;
    }

    /**
     * Preset color values mapped to CSS tokens.
     *
     * @return array<string, string>
     */
    public function valuesFor(string $id): array
    {
        $preset = $this->find($id);

        if ($preset === null) {
            return [];
        }

        $values = [];

        foreach (self::TOKENS as $field => $token) {
            $values[$token] = is_string($preset[$field] ?? null) ? (string) $preset[$field] : '';
        }

        return $values;
    }

    /**
     * Resolves the effective theme id for a given user preference.
     *
     * Guests and users without a saved (or invalid) preference always fall
     * back to the default preset (Laranja Industrial).
     */
    public function effectiveThemeId(?string $preference = null): string
    {
        if ($preference !== null && $this->find($preference) !== null) {
            return $preference;
        }

        return self::DEFAULT_THEME;
    }

    /**
     * Active preset for the active user (per-user) or the default for guests.
     *
     * @param  string|null  $preference  the user's stored `users.theme` value
     * @return array<string, string>
     */
    public function active(?string $preference = null): array
    {
        $result = $this->find($this->effectiveThemeId($preference))
            ?? $this->find(self::DEFAULT_THEME)
            ?? [];

        /** @var array<string, string> $result */
        return $result;
    }

    /**
     * Light/dark mode of the active theme.
     */
    public function mode(?string $preference = null): string
    {
        $active = $this->active($preference);

        return ($active['mode'] ?? 'light') === 'dark' ? 'dark' : 'light';
    }

    /**
     * Persists a preset as the user's personal theme.
     *
     * @return array<string, string> the applied preset
     */
    public function applyForUser(User $user, string $id): array
    {
        $preset = $this->find($id);

        if ($preset === null) {
            throw new \InvalidArgumentException("Tema desconhecido: {$id}");
        }

        $user->theme = $id;
        $user->save();

        /** @var array<string, string> $preset */
        return $preset;
    }
}
