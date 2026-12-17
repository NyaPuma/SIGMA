<?php

namespace App\Actions;

use App\DTOs\StoreUserData;
use App\Models\User;
use App\Services\UserService;
use App\Support\PhotoUploadPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final readonly class CreateUserAction
{
    public function __construct(
        private UserService $userService,
    ) {}

    public function execute(StoreUserData $data): User
    {
        return DB::connection('core')->transaction(function () use ($data) {
            $user = User::create([
                'name' => trim($data->name),
                'email' => trim(strtolower($data->email)),
                'password' => Hash::make($data->password),
                'profile_id' => $data->profileId,
                'active' => $data->active,
            ]);

            if ($data->avatar !== null) {
                $stored = PhotoUploadPolicy::store($data->avatar, 'avatars');
                $user->update([
                    'avatar_path' => $stored['path'],
                    'avatar_disk' => 'public',
                ]);
            }

            $this->userService->ensureDefaultProfile($user);

            return $user->load('profile');
        });
    }
}
