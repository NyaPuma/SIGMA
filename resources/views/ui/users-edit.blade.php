@extends('ui.layout')

@section('page_key', 'users-edit')

@php
    // Local avatar only: the CSP allows img-src 'self' data:, so a remote
    // placeholder service would never load.
    $avatarUrl = null;
    try {
        $avatarDisk = $targetUser->avatar_disk ?: 'public';
        $hasAvatar = ! empty($targetUser->avatar_path)
            && \Illuminate\Support\Facades\Storage::disk($avatarDisk)->exists($targetUser->avatar_path);
        $avatarUrl = $hasAvatar ? \Illuminate\Support\Facades\Storage::url($targetUser->avatar_path) : null;
    } catch (\Throwable $e) {
        $avatarUrl = null;
    }
@endphp

@section('content')
<x-ui.partials.page-header
    :title="__('ui.edit_user')"
    :subtitle="__('ticket_media.update_user_profile_credentials_photo_and_access_permissions')"
>
    <div class="rounded-3xl border border-[var(--border)] bg-[var(--surface)] p-6 shadow-sm">
        <form id="editUserForm" class="space-y-6" enctype="multipart/form-data" data-user-mode="edit" data-user-id="{{ $targetUser->id }}" data-profile-id="{{ $targetUser->profile_id }}">
            
            {{-- Avatar / Profile Picture Visual Section --}}
            <div class="flex flex-col sm:flex-row items-center gap-6 p-4 bg-[var(--surface-2)] rounded-2xl border border-[var(--border)]">
                <div class="relative w-24 h-24 rounded-2xl overflow-hidden border-2 border-primary/30 shadow-md bg-[var(--surface)] flex-shrink-0 flex items-center justify-center">
                    @if($avatarUrl)
                        <img id="avatarPreview"
                             src="{{ $avatarUrl }}"
                             alt="{{ __('ticket_media.user_photo') }}"
                             class="w-full h-full object-cover">
                    @else
                        <span class="text-2xl font-bold text-primary" aria-hidden="true">{{ mb_strtoupper(mb_substr($targetUser->name, 0, 1)) }}</span>
                    @endif
                </div>

                <div class="space-y-2 text-center sm:text-left">
                    <h2 class="text-sm font-bold text-[var(--text)]">{{ __('ticket_media.user_photo') }}</h2>
                    <p class="text-xs text-[var(--text-soft)]">{{ __('ticket_media.upload_an_image_png_jpg_or_webp_up_to_2mb') }}</p>
                    
                    <div class="flex flex-wrap items-center justify-center sm:justify-start gap-3 pt-1">
                        <label for="avatarInput" class="cursor-pointer px-4 py-2 bg-primary/10 hover:bg-primary/20 text-primary font-bold text-xs rounded-xl border border-primary/30 transition shadow-sm inline-flex items-center gap-1.5">
                            &#128247; {{ __('ticket_media.choose_photography') }}
                        </label>
                        <input type="file" id="avatarInput" name="avatar" accept="image/*" class="hidden">
                        <span id="avatarFileName" class="text-xs text-[var(--text-soft)] truncate max-w-[180px]">{{ __('ticket_media.no_files_selected') }}</span>
                    </div>
                </div>
            </div>

            <div class="grid gap-6 lg:grid-cols-2">
                <div>
                    <label for="userName" class="mb-2 block text-xs font-bold uppercase tracking-[0.2em] text-[var(--text-soft)]">{{ __('common.full_name') }}</label>
                    <input type="text" id="userName" name="name" required value="{{ $targetUser->name }}" class="w-full rounded-2xl border border-[var(--border)] bg-[var(--surface-2)] px-4 py-3 text-sm text-[var(--text)] outline-none focus:border-primary focus:ring-4 focus:ring-primary/15" placeholder="{{ __('common.ex_joao_silva') }}">
                </div>
                <div>
                    <label for="userEmail" class="mb-2 block text-xs font-bold uppercase tracking-[0.2em] text-[var(--text-soft)]">{{ __('common.email_address') }}</label>
                    <input type="email" id="userEmail" name="email" required value="{{ $targetUser->email }}" class="w-full rounded-2xl border border-[var(--border)] bg-[var(--surface-2)] px-4 py-3 text-sm text-[var(--text)] outline-none focus:border-primary focus:ring-4 focus:ring-primary/15" placeholder="{{ __('common.eg_joao_empresa_pt') }}">
                </div>
                <div>
                    <label for="userPassword" class="mb-2 block text-xs font-bold uppercase tracking-[0.2em] text-[var(--text-soft)]">{{ __('auth.new_password_leave_blank_to_keep') }}</label>
                    <input type="password" id="userPassword" name="password" class="w-full rounded-2xl border border-[var(--border)] bg-[var(--surface-2)] px-4 py-3 text-sm text-[var(--text)] outline-none focus:border-primary focus:ring-4 focus:ring-primary/15" placeholder="••••••••">
                </div>
                <div>
                    <label for="userProfileId" class="mb-2 block text-xs font-bold uppercase tracking-[0.2em] text-[var(--text-soft)]">{{ __('common.access_profile') }}</label>
                    <select id="userProfileId" name="profile_id" required disabled class="w-full rounded-2xl border border-[var(--border)] bg-[var(--surface-2)] px-4 py-3 text-sm text-[var(--text)] outline-none focus:border-primary focus:ring-4 focus:ring-primary/15 disabled:opacity-60 disabled:cursor-not-allowed">
                        <option value="">{{ __('ui.loading_profiles') }}</option>
                    </select>
                </div>
                <div>
                    <label for="userActive" class="mb-2 block text-xs font-bold uppercase tracking-[0.2em] text-[var(--text-soft)]">{{ __('common.account_status') }}</label>
                    <div class="flex items-center gap-3 mt-2">
                        <input type="checkbox" id="userActive" name="active" value="1" {{ $targetUser->active ? 'checked' : '' }} class="h-4 w-4 rounded border-[var(--border)] text-primary focus:ring-primary">
                        <span class="text-sm font-semibold text-[var(--text)]">{{ __('auth.active_account_allows_login') }}</span>
                    </div>
                </div>
            </div>

            <div id="formMessage" class="min-h-6 text-sm font-medium text-[var(--text-soft)]"></div>

            <div class="mt-6 flex flex-wrap gap-3">
                <button type="submit" id="submitBtn" class="ui-button ui-button--primary inline-flex items-center justify-center rounded-2xl px-5 py-3 text-sm font-semibold transition hover:opacity-90 disabled:opacity-50 disabled:cursor-not-allowed">{{ __('ui.save_changes') }}</button>
                <a href="{{ route('ui.users') }}" class="ui-button ui-button--outline inline-flex items-center justify-center rounded-2xl border border-[var(--border)] bg-[var(--surface)] px-5 py-3 text-sm font-semibold text-[var(--text)] transition hover:bg-[var(--surface-2)]">
                    {{ __('ui.cancel') }}
                </a>
            </div>
        </form>
    </div>
</x-ui.partials.page-header>
@endsection

