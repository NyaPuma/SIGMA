<?php

namespace Database\Seeders;

use App\Enums\TicketStatusEnum;
use Database\Seeders\Data\OperationalData;
use Database\Seeders\Data\TicketDataset;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TicketsSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command->error('ABORTED: this seeder must not run in production!');

            return;
        }

        $statusIds = DB::connection('maintenance')->table('ticket_statuses')
            ->whereIn('name', [TicketStatusEnum::Open->value, TicketStatusEnum::InProgress->value, TicketStatusEnum::Closed->value, TicketStatusEnum::PendingBudget->value, TicketStatusEnum::Cancelled->value, TicketStatusEnum::Rejected->value])
            ->pluck('id', 'name')
            ->all();

        if (count($statusIds) < 6) {
            $this->command->error('Missing ticket statuses to seed. Run TicketLookupSeeder first.');

            return;
        }

        $catalogWeights = collect(OperationalData::equipmentCatalog())
            ->mapWithKeys(fn ($item) => [$item['serial'] => $item['weight']])
            ->all();

        $equipmentRows = DB::connection('assets')->table('equipments')
            ->join('equipment_categories', 'equipments.category_id', '=', 'equipment_categories.id')
            ->orderBy('equipments.id')
            ->get(['equipments.id', 'equipment_categories.name as category', 'equipments.serial'])
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'category' => $row->category,
                'weight' => $catalogWeights[$row->serial] ?? 1,
            ])
            ->all();

        $rooms = DB::connection('assets')->table('rooms')
            ->orderBy('id')
            ->get(['id'])
            ->map(fn ($row, $index) => [
                'id' => (int) $row->id,
                'weight' => $index < 40 ? max(40 - $index, 8) : 2,
            ])
            ->all();

        $technicianIds = DB::connection('core')->table('users')
            ->join('user_profiles', 'users.profile_id', '=', 'user_profiles.id')
            ->where('user_profiles.name', 'technician')
            ->whereNull('users.deleted_at')
            ->orderBy('users.id')
            ->pluck('users.id')
            ->all();

        $reporterUserIds = DB::connection('core')->table('users')
            ->join('user_profiles', 'users.profile_id', '=', 'user_profiles.id')
            ->where('user_profiles.name', 'user')
            ->whereNull('users.deleted_at')
            ->orderBy('users.id')
            ->pluck('users.id')
            ->all();

        if (empty($equipmentRows) || empty($rooms) || empty($technicianIds) || empty($reporterUserIds)) {
            $this->command->error('Missing dependencies: run the rooms, equipment and users seeders first.');

            return;
        }

        $dataset = new TicketDataset;
        $rows = $dataset->generate($statusIds, $equipmentRows, $rooms, $technicianIds, $reporterUserIds);

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::connection('maintenance')->table('tickets')->insertOrIgnore($chunk);
        }

        $this->command?->info('Synthetic tickets seeded successfully.');
    }
}
