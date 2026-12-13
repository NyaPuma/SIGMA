<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Usage-based preventive scheduling: a persisted next due meter value per
     * plan and an immutable occurrence per generated threshold.
     */
    public function up(): void
    {
        Schema::connection('maintenance')->table('maintenance_plans', function (Blueprint $table) {
            // Same precision as equipment_meter_readings.value (assets).
            $table->decimal('next_due_value', 14, 2)->nullable()->after('next_due_date');
            $table->index(['active', 'interval_type'], 'maintenance_plans_scheduling_index');
        });

        Schema::connection('maintenance')->create('maintenance_plan_meter_occurrences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('maintenance_plan_id')
                ->constrained('maintenance_plans')
                ->cascadeOnDelete();
            $table->string('meter_type', 20);
            $table->decimal('due_value', 14, 2);
            $table->decimal('triggered_value', 14, 2);
            // Scalar reference to a reading in the assets database.
            $table->unsignedBigInteger('triggering_reading_id')->nullable()->index();
            $table->foreignId('ticket_id')
                ->nullable()
                ->constrained('tickets')
                ->nullOnDelete();
            $table->timestamp('generated_at');
            $table->timestamps();

            // One occurrence per plan and threshold, even with concurrent workers.
            $table->unique(['maintenance_plan_id', 'due_value'], 'maintenance_plan_meter_occurrences_unique');
            $table->index(['meter_type', 'due_value']);
        });
    }

    public function down(): void
    {
        Schema::connection('maintenance')->dropIfExists('maintenance_plan_meter_occurrences');

        Schema::connection('maintenance')->table('maintenance_plans', function (Blueprint $table) {
            $table->dropIndex('maintenance_plans_scheduling_index');
            $table->dropColumn('next_due_value');
        });
    }
};
