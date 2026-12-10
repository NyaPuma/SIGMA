<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
        |--------------------------------------------------------------------------
        | Jobs
        |--------------------------------------------------------------------------
        */

        Schema::connection('infrastructure')->create('jobs', function (Blueprint $table) {
            $table->id();

            /*
            |--------------------------------------------------------------------------
            | Queue
            |--------------------------------------------------------------------------
            */

            $table->string('queue', 100);

            /*
            |--------------------------------------------------------------------------
            | Payload
            |--------------------------------------------------------------------------
            */

            $table->longText('payload');

            /*
            |--------------------------------------------------------------------------
            | Status
            |--------------------------------------------------------------------------
            */

            $table->unsignedTinyInteger('attempts')
                ->default(0);

            $table->unsignedInteger('reserved_at')
                ->nullable();

            $table->unsignedInteger('available_at');

            $table->unsignedInteger('created_at');

            /*
            |--------------------------------------------------------------------------
            | Indexes
            |--------------------------------------------------------------------------
            */

            $table->index([
                'queue',
                'reserved_at',
                'available_at',
            ]);
        });

        /*
        |--------------------------------------------------------------------------
        | Job Batches
        |--------------------------------------------------------------------------
        */

        Schema::connection('infrastructure')->create('job_batches', function (Blueprint $table) {
            $table->string('id', 255)
                ->primary();

            /*
            |--------------------------------------------------------------------------
            | Information
            |--------------------------------------------------------------------------
            */

            $table->string('name', 150);

            /*
            |--------------------------------------------------------------------------
            | Statistics
            |--------------------------------------------------------------------------
            */

            $table->unsignedInteger('total_jobs')
                ->default(0);

            $table->unsignedInteger('pending_jobs')
                ->default(0);

            $table->unsignedInteger('failed_jobs')
                ->default(0);

            /*
            |--------------------------------------------------------------------------
            | Data
            |--------------------------------------------------------------------------
            */

            $table->longText('failed_job_ids');

            $table->mediumText('options')
                ->nullable();

            /*
            |--------------------------------------------------------------------------
            | Dates
            |--------------------------------------------------------------------------
            */

            $table->unsignedInteger('cancelled_at')
                ->nullable();

            $table->unsignedInteger('created_at');

            $table->unsignedInteger('finished_at')
                ->nullable();

            /*
            |--------------------------------------------------------------------------
            | Indexes
            |--------------------------------------------------------------------------
            */

            $table->index([
                'finished_at',
                'cancelled_at',
            ]);
        });

        /*
        |--------------------------------------------------------------------------
        | Failed Jobs
        |--------------------------------------------------------------------------
        */

        Schema::connection('infrastructure')->create('failed_jobs', function (Blueprint $table) {
            $table->id();

            /*
            |--------------------------------------------------------------------------
            | Identification
            |--------------------------------------------------------------------------
            */

            $table->uuid('uuid')
                ->unique();

            /*
            |--------------------------------------------------------------------------
            | Source
            |--------------------------------------------------------------------------
            */

            $table->text('connection');

            $table->text('queue');

            /*
            |--------------------------------------------------------------------------
            | Content
            |--------------------------------------------------------------------------
            */

            $table->longText('payload');

            $table->longText('exception');

            /*
            |--------------------------------------------------------------------------
            | Date
            |--------------------------------------------------------------------------
            */

            $table->timestamp('failed_at')
                ->useCurrent();

            /*
            |--------------------------------------------------------------------------
            | Indexes
            |--------------------------------------------------------------------------
            */

            $table->index('failed_at');
        });
    }

    public function down(): void
    {
        Schema::connection('infrastructure')->dropIfExists('failed_jobs');
        Schema::connection('infrastructure')->dropIfExists('job_batches');
        Schema::connection('infrastructure')->dropIfExists('jobs');
    }
};
