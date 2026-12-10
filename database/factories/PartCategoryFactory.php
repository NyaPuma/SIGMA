<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\PartCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PartCategory>
 */
class PartCategoryFactory extends Factory
{
    protected $model = PartCategory::class;

    public function definition(): array
    {
        return [
            'name' => $this->faker->unique()->randomElement([
                'Bearings',
                'Belts and Pulleys',
                'Electrical Components',
                'Hydraulic Components',
                'Pneumatic Components',
                'Fasteners',
                'Seals',
                'Lubricants',
                'Filters',
                'Sensors',
            ]),
            'active' => true,
        ];
    }
}
