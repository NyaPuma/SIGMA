<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cumulative equipment meter readings (operating hours / cycles).
     *
     * Owned by the assets connection: equipment and its measurements are one
     * asset-management concern. `recorded_by` is a scalar reference to a core
     * user - no cross-database foreign key.
     */
    public function up(): void
    {
        Schema::connection('assets')->create('equipment_meter_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipment_id')
                ->constrained('equipments')
                ->cascadeOnDelete();
            $table->string('meter_type', 20);
            // Wide enough for millions of operating hours / cycles with two decimals.
            $table->decimal('value', 14, 2);
            $table->timestamp('recorded_at');
            $table->unsignedBigInteger('recorded_by')->nullable()->index();
            $table->text('notes')->nullable();
            $table->timestamps();

            // Latest reading per equipment and meter type.
            $table->index(['equipment_id', 'meter_type', 'id'], 'equipment_meter_readings_latest_index');
            // Chronological history and range queries.
            $table->index(['equipment_id', 'meter_type', 'recorded_at'], 'equipment_meter_readings_history_index');
        });
    }

    public function down(): void
    {
        Schema::connection('assets')->dropIfExists('equipment_meter_readings');
    }
};
