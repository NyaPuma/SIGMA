{{--
|-------------------------------------------------------------------------- |
Profile Information Form Card Component
|-------------------------------------------------------------------------- |
| Card with the personal information form (name and email).
| • Standardized with official Design System CSS variables.
| • Header with user icon for quick identification.
| • 100% free of inline CSS or JS.
| --}}
@props([
    'user',
])

<x-ui.form.card
    :title="__('common.personal_information')"
    :description="__('common.update_your_personal_data')"
    icon='<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>'
>
    <form
        id="profileForm"
        class="space-y-4"
        novalidate
        data-validation-message="{{ __('common.enter_a_name_to_continue') }}"
        data-saving-message="{{ __('ui.saving_changes') }}"
        data-success-message="{{ __('messages.profile_updated_successfully') }}"
        data-error-message="{{ __('ui.unable_to_update_profile') }}"
    >
        <x-ui.auth.text-field
            id="profileName"
            name="name"
            :label="__('common.full_name')"
            type="text"
            :value="$user->name"
            :required="true"
            :placeholder="__('common.ex_joao_silva')"
            class="py-3"
        />

        <x-ui.form.field :id="'profileEmail'" :label="__('common.e_mail')">
            <x-ui.form.input
                id="profileEmail"
                name="email"
                type="email"
                :value="$user->email"
                readonly
                class="py-3 cursor-not-allowed opacity-80"
            />
        </x-ui.form.field>
        <p class="text-xs text-[var(--text-soft)]">{{ __('validation.the_email_is_managed_by_the_administration_and_cannot_be_cha') }}</p>

        <x-ui.form.message id="profileMessage" />

        <div class="pt-2">
            <x-ui.buttons.submit id="submitBtn" variant="primary" size="md" weight="semibold" class="rounded-2xl disabled:cursor-not-allowed disabled:opacity-50">
                {{ __('ui.save_changes_2') }}
            </x-ui.buttons.submit>
        </div>
    </form>
</x-ui.form.card>
