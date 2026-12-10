@php
    // ui.layout expects $user to conditionally render the sidebar menu (e.g., only admin sees the Swagger item).
    // The docs route is public, so the user can be null outside of a session.
    $user = auth()->user() ?? (object) ['profile' => null];

    $swaggerTranslations = [
        'Authorize' => __('common.authorize'),
        'Explore' => __('common.explore'),
        'Filter by tag' => __('ui.filter_by_tag'),
        'Show/Hide' => __('common.show_hide'),
        'List Operations' => __('common.list_operations'),
        'Expand Operations' => __('common.expand_operations'),
        'Collapse Operations' => __('common.collapse_operations'),
        'Try it out' => __('common.try'),
        'Execute' => __('common.to_execute'),
        'Clear' => __('common.to_clean'),
        'Cancel' => __('ui.cancel'),
        'Servers' => __('common.servers'),
        'Server' => __('common.server'),
        'Responses' => __('common.answers'),
        'Response' => __('common.response'),
        'Request body' => __('common.order_body'),
        'Request URL' => __('common.order_url'),
        'Response headers' => __('common.response_headers'),
        'Response body' => __('common.response_body'),
        'Curl' => __('common.cURL'),
        'Copy' => __('common.copy'),
        'Download' => __('ui.download'),
        'Loading...' => __('ui.loading'),
        'No operations defined in spec!' => __('common.there_are_no_operations_defined_in_the_specification'),
        'Schemas' => __('common.Schemas'),
        'Models' => __('common.models'),
        'Parameters' => __('common.parameters'),
        'Parameter' => __('common.parameter'),
        'Example Value' => __('common.example_value'),
        'Copy to clipboard' => __('common.copy_to_clipboard'),
    ];
@endphp

@extends('ui.layout')

@section('title', $documentationTitle)

@section('page_key', 'docs')

@push('styles')
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700" rel="stylesheet" />

    {{-- 1) CSS base oficial do Swagger UI --}}
    <link rel="stylesheet" type="text/css" href="{{ l5_swagger_asset($documentation, 'swagger-ui.css') }}">

    <link rel="icon" type="image/png" href="{{ l5_swagger_asset($documentation, 'favicon-32x32.png') }}" sizes="32x32" />
    <link rel="icon" type="image/png" href="{{ l5_swagger_asset($documentation, 'favicon-16x16.png') }}" sizes="16x16" />

    {{-- Bundle de estilos customizados do Swagger - carregado no FINAL para sobrepor estilos nativos --}}
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/swagger/swagger-theme.css'])
    @endif
@endpush

@section('content')
    {{-- Toolbar de Controlo --}}
    <div id="swagger-toolbar" class="flex flex-col sm:flex-row items-center justify-between gap-4 p-4 rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
        <div class="relative w-full sm:w-96">
            <svg class="absolute left-3.5 top-1/2 -translate-y-1/2 w-4 h-4 text-[var(--text-soft)] pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="11" cy="11" r="7" />
                <path d="M20 20L17 17" />
            </svg>
        <input id="swaggerSearch" type="text" placeholder="{{ __('ui.search_endpoint') }}" class="w-full pl-10 pr-4 py-2 text-xs rounded-xl border border-[var(--border)] bg-[var(--surface-2)] text-[var(--text)] outline-none focus:border-primary transition-all" aria-label="{{ __('ui.search_endpoint') }}">
        </div>

        <div class="flex items-center gap-2 w-full sm:w-auto justify-end">
            <button id="expandAll" type="button" class="px-3 py-2 text-xs font-semibold rounded-xl border border-[var(--border)] bg-[var(--surface-2)] hover:bg-[var(--border)] text-[var(--text)] transition cursor-pointer">
                {{ __('common.expand_all') }}
            </button>
            <button id="collapseAll" type="button" class="px-3 py-2 text-xs font-semibold rounded-xl border border-[var(--border)] bg-[var(--surface-2)] hover:bg-[var(--border)] text-[var(--text)] transition cursor-pointer">
                {{ __('common.collect_all') }}
            </button>
        </div>
    </div>

    {{-- Contentor Principal do Swagger UI --}}
    <div
        id="swagger-ui"
        class="rounded-3xl border border-[var(--border)] bg-[var(--surface)] p-6 shadow-sm"
        data-url="{{ $urlsToDocs[$documentationTitle] ?? (is_array($urlsToDocs) ? reset($urlsToDocs) : '') }}"
        data-csrf="{{ csrf_token() }}"
        data-urls="{{ json_encode(collect($urlsToDocs)->map(fn($url, $title) => ['url' => $url, 'name' => $title])->values()) }}"
        data-primary-name="{{ $documentationTitle }}"
        data-operations-sorter="{{ isset($operationsSorter) ? $operationsSorter : '' }}"
        data-config-url="{{ isset($configUrl) ? $configUrl : '' }}"
        data-validator-url="{{ isset($validatorUrl) ? $validatorUrl : '' }}"
        data-oauth2-redirect-url="{{ route('l5-swagger.' . $documentation . '.oauth2_callback', [], $useAbsolutePath) }}"
        data-doc-expansion="{{ config('l5-swagger.defaults.ui.display.doc_expansion', 'none') }}"
        data-filter="{{ config('l5-swagger.defaults.ui.display.filter') ? 'true' : 'false' }}"
        data-persist-authorization="{{ config('l5-swagger.defaults.ui.authorization.persist_authorization') ? 'true' : 'false' }}"
        data-has-oauth2-init="{{ in_array('oauth2', array_column(config('l5-swagger.defaults.securityDefinitions.securitySchemes'), 'type')) ? 'true' : 'false' }}"
        data-use-pkce="{{ (bool) config('l5-swagger.defaults.ui.authorization.oauth2.use_pkce_with_authorization_code_grant') ? 'true' : 'false' }}"
    ></div>

    <button id="scrollTop" class="fixed bottom-6 right-6 h-10 w-10 rounded-xl bg-primary text-(--on-primary) font-bold shadow-lg flex items-center justify-center hover:bg-primary-hover transition cursor-pointer" aria-label="{{ __('common.back_to_top') }}">
        ↑
    </button>
@endsection

@push('scripts')
    <script>
        window.SGM_SWAGGER_I18N = @json($swaggerTranslations);
    </script>
    <script src="{{ l5_swagger_asset($documentation, 'swagger-ui-bundle.js') }}"></script>
    <script src="{{ l5_swagger_asset($documentation, 'swagger-ui-standalone-preset.js') }}"></script>

    {{-- Native L5-Swagger initialization --}}
    <script>
        window.onload = function() {
            const url = "{!! $urlsToDocs[$documentationTitle] ?? (is_array($urlsToDocs) ? reset($urlsToDocs) : '') !!}";
            const urls = @json(collect($urlsToDocs)->map(fn($url, $title) => ['url' => $url, 'name' => $title])->values());
            const primaryName = "{!! $documentationTitle !!}";

            const ui = SwaggerUIBundle({
                url: url,
                urls: urls.length > 0 ? urls : undefined,
                "urls.primaryName": primaryName,
                dom_id: '#swagger-ui',
                deepLinking: true,
                presets: [
                    SwaggerUIBundle.presets.apis,
                    SwaggerUIStandalonePreset
                ],
                plugins: [
                    SwaggerUIBundle.plugins.DownloadUrl
                ],
                layout: "StandaloneLayout",
                docExpansion: "{!! config('l5-swagger.defaults.ui.display.doc_expansion', 'none') !!}",
                filter: {!! config('l5-swagger.defaults.ui.display.filter') ? 'true' : 'false' !!},
                persistAuthorization: {!! config('l5-swagger.defaults.ui.authorization.persist_authorization') ? 'true' : 'false' !!},
                requestInterceptor: function(request) {
                    request.headers['X-CSRF-TOKEN'] = "{!! csrf_token() !!}";
                    return request;
                }
            });

            window.ui = ui;

            setTimeout(() => {
                document.querySelectorAll('.operation-filter-input').forEach(el => {
                    if (!el.getAttribute('aria-label')) {
                        el.setAttribute('aria-label', el.placeholder || 'Filtrar por etiqueta');
                    }
                });
                document.querySelectorAll('noscript').forEach(el => el.setAttribute('aria-hidden', 'true'));
                document.querySelectorAll('.responses-inner table').forEach(t => t.setAttribute('role', 'presentation'));
            }, 2500);
        };
    </script>
@endpush
