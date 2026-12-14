<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Explicit equipment downtime periods and their append-only event history.
     *
     * Owned by `maintenance` (the downtime is driven by a ticket); the
     * equipment id is a scalar reference to `assets`.
     */
    public function up(): void
    {
        Schema::connection('maintenance')->create('equipment_downtime_periods', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('equipment_id')->index();
            $table->foreignId('ticket_id')->constrained('tickets')->cascadeOnDelete();
            // Actual occurrence times, not the ticket timestamps.
            $table->timestamp('started_at');
            $table->timestamp('restored_at')->nullable();
            $table->unsignedBigInteger('started_by')->nullable();
            $table->unsignedBigInteger('restored_by')->nullable();
            $table->text('start_notes')->nullable();
            $table->text('restore_notes')->nullable();
            // Portable "one active period per equipment": equals the equipment
            // id while active and NULL once restored (NULLs are not unique in
            // either SQLite or MySQL).
            $table->unsignedBigInteger('active_equipment_id')->nullable()->unique();
            $table->timestamps();

            $table->index(['equipment_id', 'started_at']);
            $table->index(['ticket_id', 'started_at']);
        });

        Schema::connection('maintenance')->create('equipment_downtime_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('downtime_period_id')
                ->constrained('equipment_downtime_periods')
                ->cascadeOnDelete();
            // started | restored
            $table->string('event_type', 20);
            // Actual occurrence time and the system recording time.
            $table->timestamp('occurred_at');
            $table->timestamp('recorded_at');
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['downtime_period_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::connection('maintenance')->dropIfExists('equipment_downtime_events');
        Schema::connection('maintenance')->dropIfExists('equipment_downtime_periods');
    }
};
