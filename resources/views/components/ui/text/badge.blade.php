{{--
|--------------------------------------------------------------------------
| Tone Badge Component
|--------------------------------------------------------------------------
| Status/priority/audit badge chip with the palette consolidated in a
| single shared source (this component) so pages never duplicate it.
| • Kinds: 'equipmentStatus', 'ticketStatus', 'priority', 'audit'.
| • Sizes: 'sm' (table rows), 'xs' (dense meta), 'badge' (card headers), 'md' (status bar).
| • 100% free of inline CSS or JS.
|--}}
@props([
    'kind' => null,
    'value' => null,
    'label' => null,
    'size' => 'sm',
])

@php
    // Tone text is mixed toward --text: raw tone colors on 10% tints fail
    // WCAG AA contrast at badge text sizes in the light presets.
    $toneMaps = [
        'equipmentStatus' => [
            'operational' => 'border border-success/25 bg-success/10 text-[color-mix(in_srgb,var(--color-success)_55%,var(--text))]',
            'maintenance' => 'border border-warning/25 bg-warning/10 text-[color-mix(in_srgb,var(--color-warning)_55%,var(--text))]',
            'faulty' => 'border border-danger/25 bg-danger/10 text-[color-mix(in_srgb,var(--color-danger)_55%,var(--text))]',
            'retired' => 'border border-[var(--border)] bg-[var(--surface-2)] text-(--text-muted)',
        ],
        'ticketStatus' => [
            'open' => 'border border-info/25 bg-info/10 text-[color-mix(in_srgb,var(--color-info)_55%,var(--text))]',
            'in_progress' => 'border border-warning/25 bg-warning/10 text-[color-mix(in_srgb,var(--color-warning)_55%,var(--text))]',
            'pending_budget' => 'border border-warning/25 bg-warning/10 text-[color-mix(in_srgb,var(--color-warning)_55%,var(--text))]',
            'closed' => 'border border-success/25 bg-success/10 text-[color-mix(in_srgb,var(--color-success)_55%,var(--text))]',
            'cancelled' => 'border border-danger/25 bg-danger/10 text-[color-mix(in_srgb,var(--color-danger)_55%,var(--text))]',
            'rejected' => 'border border-danger/25 bg-danger/10 text-[color-mix(in_srgb,var(--color-danger)_55%,var(--text))]',
        ],
        'priority' => [
            'low' => 'border border-success/25 bg-success/10 text-[color-mix(in_srgb,var(--color-success)_55%,var(--text))]',
            'medium' => 'border border-warning/25 bg-warning/10 text-[color-mix(in_srgb,var(--color-warning)_55%,var(--text))]',
            'high' => 'border border-warning/25 bg-warning/10 text-[color-mix(in_srgb,var(--color-warning)_55%,var(--text))]',
            'critical' => 'border border-purple-500/30 bg-purple-500/10 text-[color-mix(in_srgb,#9333ea_55%,var(--text))]',
        ],
        'audit' => [
            'created' => 'border border-success/25 bg-success/10 text-[color-mix(in_srgb,var(--color-success)_55%,var(--text))]',
            'updated' => 'border border-warning/25 bg-warning/10 text-[color-mix(in_srgb,var(--color-warning)_55%,var(--text))]',
            'deleted' => 'border border-danger/25 bg-danger/10 text-[color-mix(in_srgb,var(--color-danger)_55%,var(--text))]',
        ],
    ];

    $labelMaps = [
        'audit' => [
            'created' => __('common.creation'),
            'updated' => __('common.change'),
            'deleted' => __('common.deletion'),
        ],
    ];

    $tone = $toneMaps[$kind][$value] ?? 'border border-[var(--border)] bg-[var(--surface-2)] text-[var(--text-soft)]';

    $sizeClasses = match ($size) {
        'xs' => 'rounded-md px-1.5 py-0.5',
        'badge' => 'rounded-lg px-2 py-0.5',
        'md' => 'rounded-xl px-3.5 py-2',
        default => 'rounded-lg px-2.5 py-1',
    };
@endphp

<span {{ $attributes->merge(['class' => trim('inline-flex items-center border text-xs font-bold uppercase tracking-tight ' . $sizeClasses . ' ' . $tone)]) }}>
    {{ $label ?? (isset($labelMaps[$kind][$value]) ? $labelMaps[$kind][$value] : $value) }}
</span>