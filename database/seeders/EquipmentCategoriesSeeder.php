<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class EquipmentCategoriesSeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['name' => 'Robotics'],
            ['name' => 'Automation'],
            ['name' => 'Infrastructure'],
            ['name' => 'Logistics'],
        ];

        foreach ($categories as $category) {
            DB::connection('assets')->table('equipment_categories')->updateOrInsert(
                ['name' => $category['name']],
                ['name' => $category['name'], 'active' => true, 'created_at' => now(), 'updated_at' => now()]
            );
        }

        $targetCount = 30;
        $currentCount = DB::connection('assets')->table('equipment_categories')->count();

        for ($i = 1; $i <= $targetCount - $currentCount; $i++) {
            $index = $i + $currentCount;
            $name = sprintf('Category %03d', $index);

            DB::connection('assets')->table('equipment_categories')->updateOrInsert(
                ['name' => $name],
                ['name' => $name, 'active' => true, 'created_at' => now(), 'updated_at' => now()]
            );
        }
    }
}
