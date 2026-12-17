<?php

namespace App\Http\Controllers;

use App\Actions\CreateUserAction;
use App\Actions\UpdateUserAction;
use App\DTOs\StoreUserData;
use App\DTOs\UpdateUserData;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserProfileResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Models\UserProfile;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

final class AdminUserController extends Controller
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly CreateUserAction $createUserAction,
        private readonly UpdateUserAction $updateUserAction,
    ) {}

    /**
     * Lists all users with their respective profiles.
     */
    #[OA\Get(
        path: '/admin/users',
        tags: ['Admin'],
        summary: 'List users',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'q', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'role', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Paginated users with their profiles'),
            new OA\Response(response: 403, description: 'Forbidden'),
        ]
    )]
    public function index(Request $request): JsonResponse
    {
        // 1. Authorization via Policy
        $this->authorize('viewAny', User::class);

        // 2. Get filters from request
        $search = $request->query('q');
        $role = $request->query('role');
        $status = $request->query('status');

        $search = is_string($search) ? $search : null;
        $role = is_string($role) ? $role : null;
        $status = is_string($status) ? $status : null;

        // 3. Search for users with eager loading of profile and applied filters
        $perPage = max(1, min(100, (int) ($request->query('per_page') ?? 15)));
        $users = $this->userRepository->getAll(['profile'], $search, $role, $status, $perPage);

        // 4. Standardized paginated response (preserves data/links/meta structure)
        return response()->json([
            'users' => UserResource::collection($users)->response()->getData(true),
        ]);
    }

    /**
     * Registers a new user in the system.
     */
    #[OA\Post(
        path: '/admin/users',
        tags: ['Admin'],
        summary: 'Create user',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'email', 'password', 'profile_id'],
                properties: [
                    new OA\Property(property: 'name', type: 'string'),
                    new OA\Property(property: 'email', type: 'string', format: 'email'),
                    new OA\Property(property: 'password', type: 'string', format: 'password'),
                    new OA\Property(property: 'profile_id', type: 'integer'),
                    new OA\Property(property: 'active', type: 'boolean'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'User created'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function store(StoreUserRequest $request): JsonResponse
    {
        // 1. Authorization via Policy
        $this->authorize('create', User::class);

        // 2. Execute DTO and Action for creation
        $data = StoreUserData::fromRequest($request->validated());
        $newUser = $this->createUserAction->execute($data);

        $newUser->loadMissing('profile');

        return response()->json([
            'message' => __('messages.user_created_successfully'),
            'user' => new UserResource($newUser),
        ], 201);
    }

    /**
     * Updates an existing user's information.
     */
    #[OA\Patch(
        path: '/admin/users/{targetUser}',
        tags: ['Admin'],
        summary: 'Update user',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'targetUser', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'name', type: 'string'),
                    new OA\Property(property: 'email', type: 'string', format: 'email'),
                    new OA\Property(property: 'password', type: 'string', format: 'password'),
                    new OA\Property(property: 'profile_id', type: 'integer'),
                    new OA\Property(property: 'active', type: 'boolean'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'User updated'),
            new OA\Response(response: 404, description: 'User not found'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function update(UpdateUserRequest $request, User $targetUser): JsonResponse
    {
        // 1. Authorization via Policy
        $this->authorize('update', $targetUser);

        // 2. Execute DTO and Action for update
        $data = UpdateUserData::fromRequest($request->validated());
        $updatedUser = $this->updateUserAction->execute($targetUser, $data);

        $updatedUser->loadMissing('profile');

        return response()->json([
            'message' => __('messages.user_updated_successfully'),
            'user' => new UserResource($updatedUser),
        ]);
    }

    /**
     * Deactivates a user account in the system.
     */
    #[OA\Patch(
        path: '/admin/users/{targetUser}/inactive',
        tags: ['Admin'],
        summary: 'Deactivate user',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'targetUser', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'User deactivated'),
            new OA\Response(response: 422, description: 'Cannot deactivate your own account'),
        ]
    )]
    public function inactivate(Request $request, User $targetUser): JsonResponse
    {
        // 1. Authorization via Policy
        $this->authorize('inactivate', $targetUser);

        // 2. Business rule: prevents the administrator from deactivating themselves
        if ($this->authenticatedUser($request)->id === $targetUser->id) {
            return response()->json([
                'message' => __('common.it_is_not_possible_to_inactivate_your_own_account'),
            ], 422);
        }

        // 3. Deactivate user via Repository
        $this->userRepository->inactivate($targetUser);

        $targetUser->loadMissing('profile');

        return response()->json([
            'message' => __('messages.user_successfully_inactivated'),
            'user' => new UserResource($targetUser),
        ]);
    }

    /**
     * Soft-deletes a user account from the system.
     */
    #[OA\Delete(
        path: '/admin/users/{targetUser}',
        tags: ['Admin'],
        summary: 'Delete user',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'targetUser', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'User deleted'),
            new OA\Response(response: 422, description: 'Cannot delete your own account'),
        ]
    )]
    public function destroy(Request $request, User $targetUser): JsonResponse|RedirectResponse
    {
        // 1. Authorization via Policy
        $this->authorize('delete', $targetUser);

        // 2. Business rule: prevents the administrator from deleting themselves
        if ($this->authenticatedUser($request)->id === $targetUser->id) {
            if (! $request->expectsJson()) {
                return redirect()->back()->withErrors([
                    'message' => __('common.it_is_not_possible_to_delete_your_own_account'),
                ]);
            }

            return response()->json([
                'message' => __('common.it_is_not_possible_to_delete_your_own_account'),
            ], 422);
        }

        // 3. Soft delete of user via Repository
        $this->userRepository->delete($targetUser);

        // The user-detail danger-zone form posts here without expecting JSON;
        // send browsers back to the list instead of a raw JSON page.
        if (! $request->expectsJson()) {
            return redirect()->route('ui.users')->with('success', __('messages.user_deleted_successfully'));
        }

        return response()->json([
            'message' => __('messages.user_deleted_successfully'),
        ]);
    }

    /**
     * Lists all available profiles/roles in the system.
     */
    #[OA\Get(
        path: '/admin/profiles',
        tags: ['Admin'],
        summary: 'List profiles',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Profiles with user counts'),
        ]
    )]
    public function profiles(Request $request): JsonResponse
    {
        // 1. Authorization via Policy (or reuse of UserProfile model permission)
        $this->authorize('viewAny', UserProfile::class);

        $profiles = UserProfile::withCount('users')->get();

        return response()->json([
            'profiles' => UserProfileResource::collection($profiles),
        ]);
    }
}
