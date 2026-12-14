<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Equipment operating calendars: reusable, versioned weekly schedules with
     * dated exceptions and effective-dated equipment assignments.
     *
     * Owned by `assets` (equipment is an asset concern); the downtime tables in
     * `maintenance` stay untouched and no cross-database foreign key is created.
     */
    public function up(): void
    {
        Schema::connection('assets')->create('operating_calendars', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->text('description')->nullable();
            // IANA identifier, validated server-side (never hardcoded UTC).
            $table->string('timezone', 64);
            $table->boolean('active')->default(true);
            $table->unsignedInteger('current_revision')->default(1);
            // Scalar references to core users.
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::connection('assets')->create('operating_calendar_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('operating_calendar_id')
                ->constrained('operating_calendars')
                ->cascadeOnDelete();
            $table->unsignedInteger('revision');
            $table->string('timezone', 64);
            // The revision applies from this local date onwards; history is immutable.
            $table->date('effective_from');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            // Explicit short names: MySQL caps identifiers at 64 characters.
            $table->unique(['operating_calendar_id', 'revision'], 'ocr_revision_unique');
            $table->unique(['operating_calendar_id', 'effective_from'], 'ocr_effective_unique');
        });

        Schema::connection('assets')->create('operating_calendar_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('revision_id')
                ->constrained('operating_calendar_revisions')
                ->cascadeOnDelete();
            // ISO-8601 weekday: 1 = Monday ... 7 = Sunday.
            $table->unsignedTinyInteger('weekday');
            // Local wall-clock times; end <= start means the shift crosses midnight.
            $table->time('start_time');
            $table->time('end_time');
            $table->timestamps();

            $table->index(['revision_id', 'weekday']);
        });

        Schema::connection('assets')->create('operating_calendar_exceptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('revision_id')
                ->constrained('operating_calendar_revisions')
                ->cascadeOnDelete();
            $table->date('date');
            // Closed dates override the weekly pattern with no operating time.
            $table->boolean('is_closed')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['revision_id', 'date']);
        });

        Schema::connection('assets')->create('operating_calendar_exception_intervals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exception_id')
                ->constrained('operating_calendar_exceptions')
                ->cascadeOnDelete();
            $table->time('start_time');
            $table->time('end_time');
            $table->timestamps();
        });

        Schema::connection('assets')->create('equipment_operating_calendar_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipment_id');
            $table->foreign('equipment_id', 'eq_ocal_equipment_foreign')->references('id')->on('equipments')->cascadeOnDelete();
            $table->foreignId('operating_calendar_id');
            $table->foreign('operating_calendar_id', 'eq_ocal_calendar_foreign')->references('id')->on('operating_calendars');
            // Effective-dated: the previous assignment ends the day before.
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->timestamps();

            $table->unique(['equipment_id', 'effective_from'], 'eq_ocal_assign_unique');
            $table->index(['equipment_id', 'effective_from', 'effective_to'], 'eq_ocal_assign_index');
        });
    }

    public function down(): void
    {
        Schema::connection('assets')->dropIfExists('equipment_operating_calendar_assignments');
        Schema::connection('assets')->dropIfExists('operating_calendar_exception_intervals');
        Schema::connection('assets')->dropIfExists('operating_calendar_exceptions');
        Schema::connection('assets')->dropIfExists('operating_calendar_shifts');
        Schema::connection('assets')->dropIfExists('operating_calendar_revisions');
        Schema::connection('assets')->dropIfExists('operating_calendars');
    }
};
