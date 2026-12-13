<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Immutable failure-time meter snapshots of corrective tickets.
     *
     * Owned by `maintenance`: the ticket FK is intra-module; equipment and
     * reading ids are scalar references to `assets`.
     */
    public function up(): void
    {
        Schema::connection('maintenance')->create('ticket_meter_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')
                ->constrained('tickets')
                ->cascadeOnDelete();
            $table->unsignedBigInteger('equipment_id');
            $table->string('meter_type', 20);
            $table->decimal('raw_value', 14, 2);
            $table->decimal('cumulative_value', 14, 2);
            $table->unsignedInteger('meter_generation')->default(1);
            $table->unsignedBigInteger('meter_reading_id')->nullable();
            $table->timestamp('meter_reading_recorded_at')->nullable();
            $table->timestamp('captured_at');
            $table->timestamps();

            // One failure-time observation per ticket and meter type.
            $table->unique(['ticket_id', 'meter_type']);
            // Chronological reconstruction per equipment.
            $table->index(['equipment_id', 'meter_type', 'id']);
        });
    }

    public function down(): void
    {
        Schema::connection('maintenance')->dropIfExists('ticket_meter_snapshots');
    }
};
