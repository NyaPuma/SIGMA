<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('core')->table('users', function (Blueprint $table) {
            $table->string('locale', 10)->nullable()->default('pt-PT')->after('email');
        });
    }

    public function down(): void
    {
        Schema::connection('core')->table('users', function (Blueprint $table) {
            $table->dropColumn('locale');
        });
    }
};
