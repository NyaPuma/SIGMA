<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Events\NotificationCreated;
use App\Jobs\ExportCsvJob;
use App\Models\Notification;
use App\Models\Part;
use App\Services\AnalyticsService;
use App\Services\LowStockAlertService;
use App\Services\NotificationCreatorService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Base\FeatureTestCase;
use Tests\Concerns\CreatesTickets;

/**
 * Every notification writer must announce the persisted row exactly once, on
 * its owner's private channel, and only after the surrounding transaction
 * commits.
 */
final class NotificationBroadcastTest extends FeatureTestCase
{
    use CreatesTickets;

    protected function setUp(): void
    {
        parent::setUp();

        // The suite disables broadcasting; enable the Reverb (Pusher protocol)
        // driver with throwaway credentials so the broadcast path is exercised.
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function notificationFor(int $userId, array $overrides = []): Notification
    {
        return Notification::create(array_merge([
            'user_id' => $userId,
            'title' => 'Fault updated',
            'message' => 'The ticket was updated.',
            'type' => 'ticket_updated',
            'is_read' => false,
            'link' => '/ui/tickets/1',
        ], $overrides));
    }

    public function test_creating_a_notification_broadcasts_its_id_to_its_owner(): void
    {
        Event::fake([NotificationCreated::class]);

        $user = $this->createRegularUser();
        $notification = $this->notificationFor($user->id);

        Event::assertDispatchedTimes(NotificationCreated::class, 1);
        Event::assertDispatched(
            NotificationCreated::class,
            fn (NotificationCreated $event): bool => $event->notificationId === $notification->id
                && $event->userId === $user->id
        );
    }

    public function test_bulk_admin_notifications_broadcast_once_per_admin(): void
    {
        Event::fake([NotificationCreated::class]);

        $adminOne = $this->createAdmin();
        $adminTwo = $this->createAdmin();
        $this->createTechnician();

        app(NotificationCreatorService::class)->createForAdminsMany([
            ['title' => 'New ticket', 'message' => 'A new ticket was created.', 'type' => 'ticket_created', 'link' => '/ui/tickets/5'],
        ]);

        // The bulk insert bypasses model events; the explicit broadcast must still
        // fire exactly once per recipient, never twice.
        Event::assertDispatchedTimes(NotificationCreated::class, 2);
        Event::assertDispatched(NotificationCreated::class, fn (NotificationCreated $e): bool => $e->userId === $adminOne->id);
        Event::assertDispatched(NotificationCreated::class, fn (NotificationCreated $e): bool => $e->userId === $adminTwo->id);
    }

    public function test_export_jobs_broadcast_their_completion_notification(): void
    {
        Storage::fake('local');
        $admin = $this->createAdmin();
        $this->createTicket(['title' => 'CSV Report']);

        // Fake after the ticket: its creation notification is a different concern.
        Event::fake([NotificationCreated::class]);

        (new ExportCsvJob($admin->id))->handle(app(AnalyticsService::class));

        Event::assertDispatchedTimes(NotificationCreated::class, 1);
        Event::assertDispatched(NotificationCreated::class, fn (NotificationCreated $e): bool => $e->userId === $admin->id);
    }

    public function test_low_stock_alerts_broadcast_to_each_admin(): void
    {
        Event::fake([NotificationCreated::class]);

        $admin = $this->createAdmin();
        Part::factory()->create(['current_stock' => 1, 'min_stock' => 5]);

        app(LowStockAlertService::class)->notifyAdminsForLowStock();

        Event::assertDispatched(NotificationCreated::class, fn (NotificationCreated $e): bool => $e->userId === $admin->id);
    }

    public function test_a_rolled_back_transaction_never_broadcasts(): void
    {
        Event::fake([NotificationCreated::class]);

        $user = $this->createRegularUser();

        try {
            DB::connection('maintenance')->transaction(function () use ($user): void {
                $this->notificationFor($user->id);

                throw new RuntimeException('force rollback');
            });
        } catch (RuntimeException) {
            // expected
        }

        Event::assertNotDispatched(NotificationCreated::class);
    }

    public function test_a_committed_transaction_broadcasts_once(): void
    {
        Event::fake([NotificationCreated::class]);

        $user = $this->createRegularUser();

        DB::connection('maintenance')->transaction(function () use ($user): void {
            $this->notificationFor($user->id);
        });

        Event::assertDispatchedTimes(NotificationCreated::class, 1);
    }
}
