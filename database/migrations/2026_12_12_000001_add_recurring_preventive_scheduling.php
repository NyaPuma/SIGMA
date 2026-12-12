<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Recurring preventive scheduling: a stored next due date, a generation
     * stamp and one immutable occurrence row per generated ticket.
     */
    public function up(): void
    {
        Schema::connection('maintenance')->table('maintenance_plans', function (Blueprint $table) {
            $table->date('next_due_date')->nullable()->after('active')->index();
            $table->timestamp('last_generated_at')->nullable()->after('next_due_date');
        });

        Schema::connection('maintenance')->create('maintenance_plan_occurrences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('maintenance_plan_id')
                ->constrained('maintenance_plans')
                ->cascadeOnDelete();
            // The due date the occurrence was generated for - never "today",
            // so a late run does not drift the schedule.
            $table->date('due_date');
            $table->foreignId('ticket_id')
                ->nullable()
                ->constrained('tickets')
                ->nullOnDelete();
            $table->timestamp('generated_at');
            $table->timestamps();

            // The database is the final idempotency guarantee: one occurrence
            // per plan and due date even with concurrent workers.
            $table->unique(['maintenance_plan_id', 'due_date']);
            $table->index('due_date');
        });

        // Backfill: day-based plans get their next due date from creation time.
        // usage_hours / cycles stay unscheduled (no usage meter exists).
        DB::connection('maintenance')
            ->table('maintenance_plans')
            ->where('interval_type', 'days')
            ->whereNull('next_due_date')
            ->orderBy('id')
            ->chunkById(100, function ($plans): void {
                foreach ($plans as $plan) {
                    $createdAt = $plan->created_at ? Carbon::parse((string) $plan->created_at) : now();
                    $interval = is_numeric($plan->interval_value) ? (int) $plan->interval_value : 0;

                    if ($interval < 1) {
                        continue;
                    }

                    DB::connection('maintenance')->table('maintenance_plans')
                        ->where('id', $plan->id)
                        ->update(['next_due_date' => $createdAt->addDays($interval)->toDateString()]);
                }
            });
    }

    public function down(): void
    {
        Schema::connection('maintenance')->dropIfExists('maintenance_plan_occurrences');

        Schema::connection('maintenance')->table('maintenance_plans', function (Blueprint $table) {
            $table->dropIndex(['next_due_date']);
            $table->dropColumn(['next_due_date', 'last_generated_at']);
        });
    }
};
