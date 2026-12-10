<?php

namespace Database\Seeders;

use Database\Seeders\Data\OperationalData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RoomsSeeder extends Seeder
{
    public function run(): void
    {
        $rooms = [
            ['name' => 'Assembly Line A', 'code' => 'AL-A', 'building' => 'Industrial Pavilion 1', 'floor' => 'Floor 0', 'location' => 'Industrial Pavilion 1'],
            ['name' => 'R&D Laboratory', 'code' => 'LAB-RD', 'building' => 'Central Building', 'floor' => 'Floor 2', 'location' => 'Central Building - Floor 2'],
            ['name' => 'Logistics Warehouse', 'code' => 'WH-SOUTH', 'building' => 'South Pavilion', 'floor' => 'Floor 0', 'location' => 'South Pavilion'],
        ];

        foreach ($rooms as $room) {
            DB::connection('assets')->table('rooms')->updateOrInsert(
                ['name' => $room['name']],
                [
                    'name' => $room['name'],
                    'code' => $room['code'],
                    'building' => $room['building'],
                    'floor' => $room['floor'],
                    'location' => $room['location'],
                    'capacity' => 10,
                    'active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }

        $catalogCount = DB::connection('assets')->table('rooms')->where('code', 'like', 'ROOM-C%')->count();

        foreach (OperationalData::rooms() as $room) {
            if (DB::connection('assets')->table('rooms')->where('name', $room['name'])->exists()) {
                continue;
            }

            $catalogCount++;

            DB::connection('assets')->table('rooms')->insert([
                'name' => $room['name'],
                'code' => sprintf('ROOM-C%02d', $catalogCount),
                'building' => $room['building'],
                'floor' => $room['floor'],
                'location' => $room['building'].' · '.$room['floor'],
                'capacity' => 15,
                'active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $targetCount = 45;
        $currentCount = DB::connection('assets')->table('rooms')->count();
        $buildings = ['Industrial Pavilion 1', 'Industrial Pavilion 2', 'North Pavilion', 'South Pavilion', 'Central Building'];
        $zones = ['North Zone', 'South Zone', 'Central Zone', 'East Zone'];

        for ($i = 1; $i <= $targetCount - $currentCount; $i++) {
            $index = $i + $currentCount;
            $building = $buildings[$index % count($buildings)];
            $zone = $zones[$index % count($zones)];
            $name = sprintf('%s · Sector %03d', $zone, $index);
            $code = sprintf('ROOM-%03d', $index);

            DB::connection('assets')->table('rooms')->updateOrInsert(
                ['name' => $name],
                [
                    'name' => $name,
                    'code' => $code,
                    'building' => $building,
                    'floor' => 'Floor 0',
                    'location' => $building.' · '.$zone.' · Sector '.$index,
                    'capacity' => 20,
                    'active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }

        // Ensure realistic distribution: ~85% active, ~15% inactive
        $totalRooms = DB::connection('assets')->table('rooms')->count();
        $inactiveCount = (int) floor($totalRooms * 0.15);

        $activeRooms = DB::connection('assets')->table('rooms')->where('active', true)->pluck('id')->shuffle()->take($inactiveCount);

        DB::connection('assets')->table('rooms')->whereIn('id', $activeRooms)->update(['active' => false]);
    }
}
