<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('maintenance')->create('ticket_comments', function (Blueprint $table) {
            $table->id();

            /*
            |--------------------------------------------------------------------------
            | Relationships
            |--------------------------------------------------------------------------
            */

            $table->foreignId('ticket_id')
                ->constrained('tickets')
                ->cascadeOnDelete();

            // Cross-module reference to core.users: indexed, not constrained.
            $table->foreignId('user_id')
                ->index();

            $table->foreignId('parent_id')
                ->nullable()
                ->constrained('ticket_comments')
                ->nullOnDelete();

            /*
            |--------------------------------------------------------------------------
            | Comment
            |--------------------------------------------------------------------------
            */

            $table->text('comment');

            $table->boolean('is_internal')
                ->default(false);

            $table->timestamp('edited_at')
                ->nullable();

            /*
            |--------------------------------------------------------------------------
            | Timestamps
            |--------------------------------------------------------------------------
            */

            $table->timestamps();

            $table->softDeletes();

            /*
            |--------------------------------------------------------------------------
            | Indexes
            |--------------------------------------------------------------------------
            */

            // Chronological listing of comments per ticket
            $table->index(
                ['ticket_id', 'created_at'],
                'ticket_comments_ticket_created_idx'
            );

            // Internal comments per ticket
            $table->index(
                ['ticket_id', 'is_internal'],
                'ticket_comments_ticket_internal_idx'
            );

            // Respostas (threads)
            $table->index(
                ['parent_id', 'created_at'],
                'ticket_comments_parent_created_idx'
            );

            // Edited comments
            $table->index(
                'edited_at',
                'ticket_comments_edited_at_idx'
            );

            // Soft Deletes
            $table->index(
                ['deleted_at', 'ticket_id'],
                'ticket_comments_deleted_ticket_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::connection('maintenance')->dropIfExists('ticket_comments');
    }
};
