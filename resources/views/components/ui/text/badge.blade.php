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
    $toneMaps = [
        'equipmentStatus' => [
            'operational' => 'border border-success/25 bg-success/10 text-success',
            'maintenance' => 'border border-warning/25 bg-warning/10 text-warning',
            'faulty' => 'border border-danger/25 bg-danger/10 text-danger',
            'retired' => 'border border-[var(--border)] bg-[var(--surface-2)] text-(--text-muted)',
        ],
        'ticketStatus' => [
            'open' => 'border border-info/25 bg-info/10 text-info',
            'in_progress' => 'border border-warning/25 bg-warning/10 text-warning',
            'pending_budget' => 'border border-warning/25 bg-warning/10 text-warning',
            'closed' => 'border border-success/25 bg-success/10 text-success',
            'cancelled' => 'border border-danger/25 bg-danger/10 text-danger',
            'rejected' => 'border border-danger/25 bg-danger/10 text-danger',
        ],
        'priority' => [
            'low' => 'border border-success/25 bg-success/10 text-success',
            'medium' => 'border border-warning/25 bg-warning/10 text-warning',
            'high' => 'border border-warning/25 bg-warning/10 text-warning',
            'critical' => 'border border-purple-500/30 bg-purple-500/10 text-purple-500',
        ],
        'audit' => [
            'created' => 'border border-success/25 bg-success/10 text-success',
            'updated' => 'border border-warning/25 bg-warning/10 text-warning',
            'deleted' => 'border border-danger/25 bg-danger/10 text-danger',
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