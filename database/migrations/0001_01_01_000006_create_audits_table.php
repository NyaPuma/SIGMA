<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('platform')->create('audits', function (Blueprint $table) {
            $table->id();

            /*
            |--------------------------------------------------------------------------
            | User
            |--------------------------------------------------------------------------
            */

            // Cross-module reference to core.users: indexed, not constrained.
            $table->foreignId('user_id')
                ->nullable()
                ->index();

            /*
            |--------------------------------------------------------------------------
            | Audited Model (Polymorphic)
            |--------------------------------------------------------------------------
            */

            $table->string('auditable_type', 150);

            $table->unsignedBigInteger('auditable_id');

            /*
            |--------------------------------------------------------------------------
            | Event
            |--------------------------------------------------------------------------
            */

            $table->enum('event', [
                'created',
                'updated',
                'deleted',
                'restored',
            ]);

            /*
            |--------------------------------------------------------------------------
            | Changes
            |--------------------------------------------------------------------------
            */

            $table->json('old_values')->nullable();

            $table->json('new_values')->nullable();

            /*
            |--------------------------------------------------------------------------
            | Request Information
            |--------------------------------------------------------------------------
            */

            $table->string('url', 2048)->nullable();

            $table->string('ip_address', 45)->nullable();

            $table->text('user_agent')->nullable();

            /*
            |--------------------------------------------------------------------------
            | Timestamps
            |--------------------------------------------------------------------------
            */

            $table->timestamps();

            /*
            |--------------------------------------------------------------------------
            | Indexes
            |--------------------------------------------------------------------------
            */

            // Pesquisa por entidade auditada
            $table->index(
                ['auditable_type', 'auditable_id'],
                'audits_auditable_idx'
            );

            // Audit history by user
            $table->index(
                ['user_id', 'created_at'],
                'audits_user_created_idx'
            );

            // Search by event type
            $table->index(
                ['event', 'created_at'],
                'audits_event_created_idx'
            );

            // Chronological ordering
            $table->index(
                'created_at',
                'audits_created_at_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::connection('platform')->dropIfExists('audits');
    }
};
