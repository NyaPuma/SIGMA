<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;

/**
 * Historical note: this migration used to null dangling `tickets.recommended_technician_id`
 * values and add a foreign key to `users`.
 *
 * Both actions crossed modules (maintenance -> core) and are impossible once each module
 * has its own connection: the UPDATE joined `users` from another database and a foreign
 * key cannot span connections. The column keeps the index added by 2026_08_28_000001, and
 * `php artisan db:check-integrity` reports orphan ids.
 */
return new class extends Migration
{
    public function up(): void {}

    public function down(): void {}
};
