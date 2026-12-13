<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Meter generations and audited reset/replacement events.
     *
     * Cumulative usage = generation offset + raw meter value, so replacing a
     * physical meter never resets the equipment's logical usage.
     */
    public function up(): void
    {
        Schema::connection('assets')->table('equipment_meter_readings', function (Blueprint $table) {
            $table->unsignedInteger('meter_generation')->default(1)->after('meter_type');
            $table->decimal('cumulative_value', 14, 2)->nullable()->after('value');
            $table->index(['equipment_id', 'meter_type', 'meter_generation', 'id'], 'equipment_meter_readings_generation_index');
        });

        // Existing readings are generation 1: cumulative = raw.
        DB::connection('assets')->table('equipment_meter_readings')
            ->whereNull('cumulative_value')
            ->update(['cumulative_value' => DB::raw('value')]);

        // Occurrence traceability across generations (maintenance connection).
        Schema::connection('maintenance')->table('maintenance_plan_meter_occurrences', function (Blueprint $table) {
            $table->decimal('triggered_cumulative_value', 14, 2)->nullable()->after('triggered_value');
            $table->unsignedInteger('meter_generation')->nullable()->after('triggered_cumulative_value');
        });

        Schema::connection('assets')->create('equipment_meter_resets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipment_id')
                ->constrained('equipments')
                ->cascadeOnDelete();
            $table->string('meter_type', 20);
            $table->unsignedInteger('previous_generation');
            $table->unsignedInteger('new_generation');
            $table->unsignedBigInteger('previous_reading_id')->nullable();
            $table->decimal('previous_raw_value', 14, 2);
            $table->decimal('previous_cumulative_value', 14, 2);
            $table->decimal('new_baseline_value', 14, 2);
            $table->decimal('new_offset', 14, 2);
            $table->string('reason', 30);
            // Scalar reference to a core user: no cross-database foreign key.
            $table->unsignedBigInteger('recorded_by')->nullable()->index();
            $table->timestamp('recorded_at');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['equipment_id', 'meter_type', 'id'], 'equipment_meter_resets_history_index');
        });
    }

    public function down(): void
    {
        Schema::connection('assets')->dropIfExists('equipment_meter_resets');

        Schema::connection('maintenance')->table('maintenance_plan_meter_occurrences', function (Blueprint $table) {
            $table->dropColumn(['triggered_cumulative_value', 'meter_generation']);
        });

        Schema::connection('assets')->table('equipment_meter_readings', function (Blueprint $table) {
            $table->dropIndex('equipment_meter_readings_generation_index');
            $table->dropColumn(['meter_generation', 'cumulative_value']);
        });
    }
};
