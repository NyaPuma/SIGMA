<?php

namespace Database\Seeders;

use Database\Seeders\Data\OperationalData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class EquipmentsSeeder extends Seeder
{
    public function run(): void
    {
        $roomIds = DB::connection('assets')->table('rooms')->pluck('id')->all();
        $categories = DB::connection('assets')->table('equipment_categories')->pluck('id', 'name')->all();

        if (empty($roomIds) || empty($categories)) {
            return;
        }

        $equipment = [
            ['name' => 'KUKA KR210 Robotic Arm', 'serial' => 'KUKA-KR210-2026', 'brand' => 'KUKA', 'model' => 'KR210 R2700', 'category' => 'Robotics'],
            ['name' => 'Hydraulic Press 50T', 'serial' => 'PRES-HYD-50T-99', 'brand' => 'Mitsubishi', 'model' => 'PH-50T', 'category' => 'Automation'],
            ['name' => 'Dell PowerEdge Central Server', 'serial' => 'DELL-PE-R750-SRV', 'brand' => 'Dell', 'model' => 'PowerEdge R750', 'category' => 'Infrastructure'],
            ['name' => 'Toyota Electric Forklift', 'serial' => 'TOY-ELEC-404', 'brand' => 'Toyota', 'model' => '8FBE', 'category' => 'Logistics'],
        ];

        foreach ($equipment as $item) {
            DB::connection('assets')->table('equipments')->updateOrInsert(
                ['serial' => $item['serial']],
                [
                    'name' => $item['name'],
                    'serial' => $item['serial'],
                    'brand' => $item['brand'],
                    'model' => $item['model'],
                    'room_id' => $roomIds[0] ?? 1,
                    'category_id' => $categories[$item['category']] ?? 1,
                    'status' => 'operational',
                    'active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }

        foreach (OperationalData::equipmentCatalog() as $item) {
            DB::connection('assets')->table('equipments')->updateOrInsert(
                ['serial' => $item['serial']],
                [
                    'name' => $item['name'],
                    'serial' => $item['serial'],
                    'brand' => $item['brand'],
                    'model' => $item['model'],
                    'room_id' => $roomIds[array_rand($roomIds)] ?? 1,
                    'category_id' => $categories[$item['category']] ?? 1,
                    'status' => 'operational',
                    'active' => true,
                    'notes' => $item['description'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }

        $targetCount = 40;
        $currentCount = DB::connection('assets')->table('equipments')->count();
        $categoriesIds = array_values($categories);

        for ($i = 1; $i <= $targetCount - $currentCount; $i++) {
            $index = $i + $currentCount;
            $serial = sprintf('EQ-%03d-%04d', $index, random_int(1000, 9999));
            $roomId = $roomIds[array_rand($roomIds)] ?? 1;
            $categoryId = $categoriesIds[array_rand($categoriesIds)] ?? 1;

            DB::connection('assets')->table('equipments')->updateOrInsert(
                ['serial' => $serial],
                [
                    'name' => sprintf('Operational Equipment %03d', $index),
                    'serial' => $serial,
                    'room_id' => $roomId,
                    'category_id' => $categoryId,
                    'status' => 'operational',
                    'active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }

        // Ensure realistic distribution: ~80% operational, ~10% maintenance, ~5% faulty, ~5% retired
        $totalEquipments = DB::connection('assets')->table('equipments')->count();

        $operationalCount = (int) floor($totalEquipments * 0.80);
        $maintenanceCount = (int) floor($totalEquipments * 0.10);
        $brokenCount = (int) floor($totalEquipments * 0.05);
        $withdrawnCount = $totalEquipments - $operationalCount - $maintenanceCount - $brokenCount;

        // Get all equipment IDs
        $equipmentIds = DB::connection('assets')->table('equipments')->pluck('id')->shuffle()->all();

        // Mark 80% as operational
        DB::connection('assets')->table('equipments')->whereIn('id', array_slice($equipmentIds, 0, $operationalCount))
            ->update(['status' => 'operational']);

        // Mark 10% as maintenance
        DB::connection('assets')->table('equipments')->whereIn('id', array_slice($equipmentIds, $operationalCount, $maintenanceCount))
            ->update(['status' => 'maintenance']);

        // Mark 5% as broken
        DB::connection('assets')->table('equipments')->whereIn('id', array_slice($equipmentIds, $operationalCount + $maintenanceCount, $brokenCount))
            ->update(['status' => 'faulty']);

        // Mark remaining as withdrawn
        DB::connection('assets')->table('equipments')->whereIn('id', array_slice($equipmentIds, $operationalCount + $maintenanceCount + $brokenCount))
            ->update(['status' => 'retired']);
    }
}
