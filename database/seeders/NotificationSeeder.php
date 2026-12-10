<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class NotificationSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command->error('ABORTED: this seeder must not run in production!');

            return;
        }

        if (DB::connection('platform')->table('notifications')->exists()) {
            $this->command?->info('Notifications were already seeded.');

            return;
        }

        $userIds = DB::connection('core')->table('users')->whereNull('deleted_at')->pluck('id')->all();

        if (empty($userIds)) {
            $this->command->error('No users to associate with notifications.');

            return;
        }

        $templates = [
            'ticket_created' => ['title' => 'New ticket registered', 'message' => 'A new intervention request was registered and is awaiting triage.'],
            'ticket_updated' => ['title' => 'Ticket updated', 'message' => 'The maintenance team updated a ticket status.'],
            'ticket_assigned' => ['title' => 'Intervention assigned', 'message' => 'A new intervention was assigned to you for resolution.'],
            'ticket_closed' => ['title' => 'Ticket closed', 'message' => 'The intervention was completed and the ticket closed successfully.'],
            'comment_added' => ['title' => 'New comment', 'message' => 'A comment was added to a ticket you are responsible for.'],
            'attachment_added' => ['title' => 'New attachment', 'message' => 'Supporting photos were added to the fault record.'],
            'budget_requested' => ['title' => 'Budget request', 'message' => 'The intervention requires a budget before proceeding.'],
            'budget_approved' => ['title' => 'Budget approved', 'message' => 'The requested budget was approved by management.'],
            'budget_rejected' => ['title' => 'Budget rejected', 'message' => 'The requested budget was rejected by management.'],
            'budget_submitted' => ['title' => 'Budget submitted', 'message' => 'The budget was submitted for approval.'],
            'priority_override' => ['title' => 'Priority changed', 'message' => 'The ticket priority was changed manually.'],
            'low_stock' => ['title' => 'Low stock', 'message' => 'A part reached the minimum stock level.'],
            'system' => ['title' => 'System notice', 'message' => 'An automatic event relevant to operations occurred.'],
        ];

        $typeWeights = [
            'ticket_created' => 30,
            'ticket_assigned' => 22,
            'ticket_closed' => 18,
            'ticket_updated' => 10,
            'comment_added' => 6,
            'attachment_added' => 4,
            'budget_requested' => 3,
            'budget_approved' => 2,
            'budget_rejected' => 1,
            'budget_submitted' => 1,
            'priority_override' => 1,
            'low_stock' => 1,
            'system' => 1,
        ];

        $types = array_keys($typeWeights);
        $typeTotal = array_sum($typeWeights);
        $now = Carbon::now('UTC');

        $rows = [];

        for ($i = 1; $i <= 60; $i++) {
            $type = $this->weightedPick($types, array_values($typeWeights), $typeTotal);
            $template = $templates[$type];

            $createdAt = $now->copy()
                ->subDays(random_int(0, 180))
                ->subMinutes(random_int(0, 1439));

            $isRead = $createdAt->lt($now->copy()->subDays(1)) || random_int(1, 100) <= 15;

            $priority = match ($type) {
                'budget_approved', 'budget_rejected' => 'high',
                'priority_override', 'budget_requested' => 'critical',
                'low_stock' => 'high',
                default => 'normal',
            };

            $rows[] = [
                'user_id' => $userIds[random_int(0, count($userIds) - 1)],
                'title' => $template['title'],
                'message' => $template['message'],
                'type' => $type,
                'priority' => $priority,
                'is_read' => $isRead,
                'read_at' => $isRead ? $createdAt->copy()->addHours(random_int(1, 12)) : null,
                'data' => json_encode(['seed' => true, 'ticket_id' => $i]),
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ];
        }

        foreach (array_chunk($rows, 100) as $chunk) {
            DB::connection('platform')->table('notifications')->insert($chunk);
        }

        $this->command?->info('Notifications seeded successfully.');
    }

    /**
     * @param  array<int, string>  $items
     * @param  array<int, int>  $weights
     */
    private function weightedPick(array $items, array $weights, int $total): string
    {
        $roll = random_int(1, $total);
        $running = 0;

        foreach ($items as $index => $item) {
            $running += $weights[$index];
            if ($roll <= $running) {
                return $item;
            }
        }

        return $items[array_key_last($items)];
    }
}
