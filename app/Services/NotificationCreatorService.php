<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\UserRoleEnum;
use App\Models\Notification;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class NotificationCreatorService
{
    public function __construct(
        private readonly ?NotificationBroadcaster $broadcaster = null,
    ) {}

    /**
     * Creates a notification targeted to a specific user safely.
     */
    public function createForUser(int $userId, string $title, string $message, string $type, string $link): void
    {
        $payload = [
            'user_id' => $userId,
            'title' => $title,
            'message' => $message,
            'type' => $type,
            'link' => $link,
        ];

        $this->afterCommit(function () use ($payload, $userId): void {
            try {
                Notification::create($payload);
            } catch (Throwable $e) {
                Log::warning('Failed to create notification', [
                    'user_id' => $userId,
                    'error' => $e->getMessage(),
                ]);
            }
        });
    }

    /**
     * Creates a bulk notification for all users with the Administrator profile.
     */
    public function createForAdmins(string $title, string $message, string $type, string $link): void
    {
        $this->createForAdminsMany([
            ['title' => $title, 'message' => $message, 'type' => $type, 'link' => $link],
        ]);
    }

    /**
     * Creates a single bulk notification per payload entry, addressed to every
     * Administrator. Resolves the admin list once and uses a single insert per
     * entry instead of one query per admin.
     *
     * @param  array<int, array{title: string, message: string, type: string, link: string}>  $entries
     * @return int number of notifications created
     */
    public function createForAdminsMany(array $entries): int
    {
        if ($entries === []) {
            return 0;
        }

        try {
            $admins = User::query()
                ->whereHas('profile', fn ($q) => $q->where('name', UserRoleEnum::Admin->value))
                ->pluck('id');
        } catch (Throwable $e) {
            Log::warning('Failed to resolve admin recipients', [
                'error' => $e->getMessage(),
            ]);

            return 0;
        }

        $adminIds = $admins
            ->map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0)
            ->filter(static fn (int $id): bool => $id > 0)
            ->values();

        if ($adminIds->isEmpty()) {
            return 0;
        }

        $now = now();
        $created = 0;

        foreach ($entries as $entry) {
            $rows = [];

            foreach ($adminIds as $adminId) {
                $rows[] = [
                    'user_id' => $adminId,
                    'title' => $entry['title'],
                    'message' => $entry['message'],
                    'type' => $entry['type'],
                    'link' => $entry['link'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            $this->afterCommit(function () use ($rows, &$created): void {
                try {
                    Notification::insert($rows);
                    $created += count($rows);

                    // insert() bypasses model events, so announce the new rows here.
                    $this->broadcastInserted($rows);
                } catch (Throwable $e) {
                    Log::warning('Failed to bulk create notifications', [
                        'error' => $e->getMessage(),
                    ]);
                }
            });
        }

        return $created;
    }

    /**
     * Announces rows written with a bulk insert, which fires no model events.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function broadcastInserted(array $rows): void
    {
        if ($rows === []) {
            return;
        }

        $userIds = array_values(array_unique(array_map(
            static fn (array $row): int => is_numeric($row['user_id']) ? (int) $row['user_id'] : 0,
            $rows,
        )));

        $inserted = Notification::query()
            ->whereIn('user_id', $userIds)
            ->where('created_at', $rows[0]['created_at'])
            ->get(['id', 'user_id']);

        $broadcaster = $this->broadcaster ?? app(NotificationBroadcaster::class);

        foreach ($inserted as $notification) {
            $broadcaster->broadcast($notification->id, $notification->user_id);
        }
    }

    /**
     * Run the write once the surrounding transaction commits.
     *
     * Notifications live on `platform` while the business rows they describe
     * live on other module connections; deferring keeps them from surviving a
     * rolled-back transaction. With no transaction open the callback runs
     * immediately.
     */
    private function afterCommit(Closure $write): void
    {
        DB::connection((new Notification)->getConnectionName())->afterCommit($write);
    }
}
