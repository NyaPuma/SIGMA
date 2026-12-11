<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Persisted idempotency keys for ticket parts operations, on the inventory
     * connection that owns the stock. The unique key is enforced by the database.
     */
    public function up(): void
    {
        Schema::connection('inventory')->create('inventory_operation_keys', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('operation', 40);
            $table->unsignedBigInteger('ticket_id')->index();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->json('response')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('inventory')->dropIfExists('inventory_operation_keys');
    }
};
