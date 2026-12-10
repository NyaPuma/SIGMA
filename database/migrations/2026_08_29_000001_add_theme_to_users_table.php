<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('core')->table('users', function (Blueprint $table) {
            $table->string('theme', 64)->nullable()->after('locale');
        });
    }

    public function down(): void
    {
        Schema::connection('core')->table('users', function (Blueprint $table) {
            $table->dropColumn('theme');
        });
    }
};
