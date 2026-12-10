<?php

declare(strict_types=1);

namespace Tests\Unit\Database;

use App\Models\Audit;
use App\Models\Notification;
use App\Models\Ticket;
use App\Models\User;
use App\Services\NotificationCreatorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

final class CrossModuleWriteTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_row_is_discarded_when_the_business_transaction_rolls_back(): void
    {
        $before = Audit::query()->count();

        try {
            DB::connection('maintenance')->transaction(function (): void {
                Ticket::factory()->create();

                throw new RuntimeException('force rollback');
            });
        } catch (RuntimeException) {
            // expected
        }

        $this->assertSame($before, Audit::query()->count());
    }

    public function test_audit_row_is_written_once_when_the_business_transaction_commits(): void
    {
        $before = Audit::query()->count();

        DB::connection('maintenance')->transaction(function (): void {
            Ticket::factory()->create();
        });

        $this->assertSame($before + 1, Audit::query()->count());
    }

    public function test_notification_is_discarded_when_the_business_transaction_rolls_back(): void
    {
        $user = User::factory()->create();

        try {
            DB::connection('maintenance')->transaction(function () use ($user): void {
                app(NotificationCreatorService::class)->createForUser(
                    $user->id,
                    'Rolled back',
                    'This notification must not survive the rollback.',
                    'system',
                    '/tickets',
                );

                throw new RuntimeException('force rollback');
            });
        } catch (RuntimeException) {
            // expected
        }

        $this->assertSame(0, Notification::query()->where('user_id', $user->id)->count());
    }
}
