<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adds the automatic technician recommendation (AI) columns to the tickets table.
     */
    public function up(): void
    {
        Schema::connection('maintenance')->table('tickets', function (Blueprint $table) {
            $table->unsignedBigInteger('recommended_technician_id')->nullable()->after('closed_by');
            $table->text('ai_recommendation_reason')->nullable()->after('recommended_technician_id');
            $table->timestamp('ai_processed_at')->nullable()->after('ai_recommendation_reason');
        });
    }

    public function down(): void
    {
        Schema::connection('maintenance')->table('tickets', function (Blueprint $table) {
            $table->dropColumn(['recommended_technician_id', 'ai_recommendation_reason', 'ai_processed_at']);
        });
    }
};
