<?php

declare(strict_types=1);

namespace App\Services\Concerns;

use App\Models\User;
use RuntimeException;

/**
 * Shared actor resolution for the preventive maintenance schedulers: an
 * optional configured administrator, never an arbitrary user.
 */
trait ResolvesMaintenanceSchedulerActor
{
    private function resolveActor(): ?User
    {
        $rawId = config('maintenance.scheduler.actor_id');

        if ($rawId === null || $rawId === '') {
            return null;
        }

        if (! is_numeric($rawId)) {
            throw new RuntimeException('MAINTENANCE_SCHEDULER_ACTOR_ID must be a user id.');
        }

        $user = User::find((int) $rawId);

        if (! $user instanceof User || ! $user->active || ! $user->isAdmin()) {
            throw new RuntimeException('MAINTENANCE_SCHEDULER_ACTOR_ID must reference an active administrator.');
        }

        return $user;
    }
}
