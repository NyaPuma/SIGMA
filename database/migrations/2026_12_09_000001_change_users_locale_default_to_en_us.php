<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * English (United States) is the application default, so new rows no
     * longer inherit European Portuguese from the original column default.
     * Existing rows keep their saved preference.
     */
    public function up(): void
    {
        Schema::connection('core')->table('users', function (Blueprint $table) {
            $table->string('locale', 10)->nullable()->default('en-US')->change();
        });
    }

    public function down(): void
    {
        Schema::connection('core')->table('users', function (Blueprint $table) {
            $table->string('locale', 10)->nullable()->default('pt-PT')->change();
        });
    }
};
