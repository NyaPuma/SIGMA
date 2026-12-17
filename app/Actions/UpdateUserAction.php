<?php

namespace App\Actions;

use App\DTOs\UpdateUserData;
use App\Models\User;
use App\Support\PhotoUploadPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final readonly class UpdateUserAction
{
    public function execute(User $user, UpdateUserData $data): User
    {
        return DB::connection('core')->transaction(function () use ($user, $data) {
            $attributes = [
                'name' => $data->name ? trim($data->name) : $user->name,
                'email' => $data->email ? trim(strtolower($data->email)) : $user->email,
                'active' => $data->active ?? $user->active,
            ];

            if ($data->profileId !== null) {
                $attributes['profile_id'] = $data->profileId;
            }

            $user->update($attributes);

            if ($data->avatar !== null) {
                $stored = PhotoUploadPolicy::store($data->avatar, 'avatars');
                if (! empty($user->avatar_path) && Storage::disk($user->avatar_disk ?: 'public')->exists($user->avatar_path)) {
                    Storage::disk($user->avatar_disk ?: 'public')->delete($user->avatar_path);
                }
                $user->update([
                    'avatar_path' => $stored['path'],
                    'avatar_disk' => 'public',
                ]);
            }

            return $user->load('profile');
        });
    }
}
