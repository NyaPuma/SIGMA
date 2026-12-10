<?php

namespace Tests\Unit\Models;

use App\Models\EquipmentCategory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_category_fillable_attributes(): void
    {
        $category = EquipmentCategory::create(['name' => 'Electronics', 'active' => true]);
        $this->assertEquals('Electronics', $category->name);
        $this->assertTrue($category->active);
    }

    public function test_category_default_active_is_true(): void
    {
        $category = EquipmentCategory::create(['name' => 'Mechanical', 'active' => true]);
        $this->assertTrue($category->active);
    }

    public function test_category_has_equipments_relationship(): void
    {
        $category = EquipmentCategory::create(['name' => 'IT', 'active' => true]);
        $this->assertInstanceOf(HasMany::class, $category->equipments());
    }
}
