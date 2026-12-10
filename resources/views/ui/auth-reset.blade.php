@php($resetToken = $token)

<x-ui.auth.shell
    data-page="auth-reset"
    :title="__('auth.password_recovery')"
    :description="__('auth.enter_your_email_and_new_password_the_recovery_token_has_bee')"
    :highlights="[
        ['title' => __('common.secure_token'), 'description' => __('common.the_token_expires_in_60_minutes_for_security')],
    ]"
>
    <x-ui.auth.form-header
        :eyebrow="__('auth.new_password_3')"
        :title="__('auth.reset_password_2')"
        :description="__('auth.choose_a_strong_password_with_at_least_8_characters')"
    />

    <x-ui.auth.message id="msg" class="mb-6" />

    <form id="resetForm" class="space-y-5">
        <input type="hidden" name="token" value="{{ $resetToken }}">

        <x-ui.auth.text-field
            id="resetEmail"
            name="email"
            :label="__('common.e_mail')"
            type="email"
            autocomplete="email"
            :required="true"
            placeholder="utilizador@empresa.pt"
        />

        <x-ui.auth.password-field
            id="resetPassword"
            name="password"
            :label="__('auth.new_password')"
            autocomplete="new-password"
            :required="true"
        />

        <x-ui.auth.password-field
            id="resetPasswordConfirmation"
            name="password_confirmation"
            :label="__('auth.confirm_password')"
            autocomplete="new-password"
            :required="true"
        />

        <x-ui.auth.submit-button :label="__('auth.reset_password_3')" />

        <a href="{{ route('ui.login') }}" class="block text-center text-sm font-semibold text-primary transition hover:opacity-70">
            {{ __('auth.back_to_login') }}
        </a>
    </form>
</x-ui.auth.shell>
