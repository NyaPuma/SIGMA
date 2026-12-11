{{-- Browser realtime configuration. Public values only: never the Reverb secret. --}}
@php
    $realtimeUser = request()->user() ?? auth('api')->user();
@endphp
@if ($realtimeUser && config('realtime.enabled'))
    <script>
        window.SGM_REVERB = {
            key: @json(config('realtime.key')),
            host: @json(config('realtime.host')),
            port: @json(config('realtime.port')),
            scheme: @json(config('realtime.scheme')),
            userId: @json($realtimeUser->id),
            authEndpoint: @json(url('/broadcasting/auth')),
            fallbackIntervalMs: @json(config('realtime.fallback_interval_ms')),
        };
    </script>
@endif
