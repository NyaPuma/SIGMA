<x-ui.auth.shell
    data-page="auth"
    :title="__('common.fault_management')"
    :description="__('dashboard.access_the_operation_panel_with_a_professional_simple_and_au')"
    :highlights="[
        ['title' => __('common.direct_access'), 'description' => __('dashboard.use_your_credentials_to_log_in_to_the_main_panel')],
        ['title' => __('auth.protected_session'), 'description' => __('auth.authentication_is_processed_securely_and_immediately')],
    ]"
>
    <div class="mb-8">
        <p class="text-sm font-semibold uppercase tracking-[0.24em] text-[var(--text-soft)]">{{ __('auth.sign_in') }}</p>
        <h2 class="mt-3 text-3xl font-black tracking-tight text-[var(--text)]">{{ __('messages.welcome_back') }}</h2>
        <p class="mt-3 text-sm leading-7 text-[var(--text-soft)]">{{ __('auth.enter_your_email_and_password_to_continue') }}</p>
    </div>

    <x-ui.auth.message id="msg" class="mb-6" />

    <form id="loginForm" class="space-y-5">
        <div>
            <label for="loginEmail" class="mb-2 block text-xs font-bold uppercase tracking-[0.2em] text-[var(--text-soft)]">{{ __('common.e_mail') }}</label>
            <input id="loginEmail" name="email" type="email" autocomplete="email" required placeholder="{{ __('common.eg_joao_empresa_pt') }}" title="{{ __('common.this_field_is_required') }}"
                class="w-full rounded-2xl border border-[var(--border)] bg-[var(--surface-2)] px-4 py-3.5 text-sm text-[var(--text)] outline-none transition focus:border-primary focus:ring-4 focus:ring-primary/15">
        </div>

        <div>
            <label for="loginPassword" class="mb-2 block text-xs font-bold uppercase tracking-[0.2em] text-[var(--text-soft)]">{{ __('auth.password_2') }}</label>
            <div class="relative">
                <input id="loginPassword" name="password" type="password" autocomplete="current-password" required placeholder="••••••••" title="{{ __('common.this_field_is_required') }}"
                    class="w-full rounded-2xl border border-[var(--border)] bg-[var(--surface-2)] px-4 py-3.5 pe-12 text-sm text-[var(--text)] outline-none transition focus:border-primary focus:ring-4 focus:ring-primary/15">
                <button type="button" id="togglePassword" class="absolute end-3 top-1/2 -translate-y-1/2 text-sm font-semibold text-primary transition hover:opacity-70">{{ __('common.show') }}</button>
            </div>
        </div>

        <button type="submit" class="ui-button ui-button--primary group inline-flex w-full items-center justify-center gap-2 rounded-2xl px-4 py-3.5 text-sm font-bold shadow-lg shadow-primary/20 transition hover:-translate-y-0.5 hover:shadow-xl hover:shadow-primary/30">
            {{ __('messages.login_to_the_system') }}
                <svg class="h-4 w-4 transition ltr:group-hover:translate-x-1 rtl:group-hover:-translate-x-1" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
            </svg>
        </button>
    </form>
</x-ui.auth.shell>
