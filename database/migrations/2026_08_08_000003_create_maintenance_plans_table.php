<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
        |--------------------------------------------------------------------------
        | Preventive Maintenance Plans
        |--------------------------------------------------------------------------
        */

        Schema::connection('maintenance')->create('maintenance_plans', function (Blueprint $table) {
            $table->id();

            /*
            |--------------------------------------------------------------------------
            | Relationships
            |--------------------------------------------------------------------------
            */

            // Cross-module reference to assets.equipments: indexed, not constrained.
            $table->foreignId('equipment_id')
                ->index();

            /*
            |--------------------------------------------------------------------------
            | Plan
            |--------------------------------------------------------------------------
            */

            $table->string('name', 150);

            $table->enum('interval_type', [
                'days',
                'usage_hours',
                'cycles',
            ])->default('days');

            $table->integer('interval_value');

            $table->text('description')
                ->nullable();

            $table->boolean('active')
                ->default(true);

            $table->timestamps();

            $table->softDeletes();

            /*
            |--------------------------------------------------------------------------
            | Indexes
            |--------------------------------------------------------------------------
            */

            $table->index([
                'equipment_id',
                'active',
            ]);

            $table->index([
                'active',
                'deleted_at',
            ]);
        });

        /*
        |--------------------------------------------------------------------------
        | Plan ↔ Part Pivot
        |--------------------------------------------------------------------------
        */

        Schema::connection('maintenance')->create('maintenance_plan_part', function (Blueprint $table) {
            $table->id();

            $table->foreignId('maintenance_plan_id')
                ->constrained('maintenance_plans')
                ->cascadeOnDelete();

            // Cross-module reference to inventory.parts: indexed, not constrained.
            $table->foreignId('part_id')
                ->index();

            $table->integer('expected_quantity')
                ->default(1);

            $table->timestamps();

            $table->unique([
                'maintenance_plan_id',
                'part_id',
            ]);
        });
    }

    public function down(): void
    {
        Schema::connection('maintenance')->dropIfExists('maintenance_plan_part');
        Schema::connection('maintenance')->dropIfExists('maintenance_plans');
    }
};
