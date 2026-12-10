{{--
|--------------------------------------------------------------------------
| Dashboard Hero Component
|--------------------------------------------------------------------------
|
| Top highlight section with visual effects, introduction and operational status.
| • 100% free of inline CSS or JS.
| • CSS variable syntax corrected and safe for Tailwind.
| • Highly parameterizable via props for maximum reusability.
|
--}}

@props([
    'badge' => __('dashboard.analytical_dashboard'),
    'title' => __('common.platform_monitoring_center'),
    'description' => __('tickets.view_operational_performance_in_real_time_monitor_maintenanc'),
    'statusTitle' => __('common.operational'),
    'statusDescription' => __('common.all_services_are_available'),
    'statusLabel' => __('common.Online'),
])

<section {{ $attributes->class(['relative overflow-hidden rounded-3xl border border-[var(--border)] bg-[var(--surface)]']) }}>
    {{-- Background Visual Effects (Glow) --}}
    <div class="pointer-events-none absolute inset-0" aria-hidden="true">
        <div class="absolute -right-24 -top-24 h-72 w-72 rounded-full bg-primary/10 blur-[120px]"></div>
        <div class="absolute -left-20 bottom-0 h-56 w-56 rounded-full bg-info/5 blur-[90px]"></div>
    </div>

    <div class="relative p-8 lg:p-10">
        <div class="grid gap-10 xl:grid-cols-[1.5fr_0.5fr]">
            {{-- Main Information --}}
            <div>
                <x-ui.text.pill tone="primary" size="sm" class="gap-2 px-4 py-2">
                    <span class="h-2.5 w-2.5 animate-pulse rounded-full bg-primary" aria-hidden="true"></span>
                    {{ $badge }}
                </x-ui.text.pill>

                <h1 class="mt-6 text-4xl font-black tracking-tight text-[var(--text)]">
                    {{ $title }}
                </h1>

                <p class="mt-5 max-w-3xl text-base leading-8 text-[var(--text-soft)]">
                    {{ $description }}
                </p>
            </div>

            {{-- Operational Status Card --}}
            <div class="flex flex-col justify-between rounded-3xl border border-[var(--border)] bg-[var(--surface-2)] p-7">
                <div>
                    <x-ui.text.eyebrow as="p">{{ __('common.state') }}</x-ui.text.eyebrow>
                    <h2 class="mt-4 text-3xl font-black text-[var(--text)]">{{ $statusTitle }}</h2>
                    <p class="mt-2 text-sm text-[var(--text-soft)]">{{ $statusDescription }}</p>
                </div>

                <div class="mt-10 inline-flex items-center gap-3">
                    <span class="h-3 w-3 animate-pulse rounded-full bg-success" aria-hidden="true"></span>
                    <span class="font-semibold text-success">{{ $statusLabel }}</span>
                </div>
            </div>
        </div>
    </div>
</section>
