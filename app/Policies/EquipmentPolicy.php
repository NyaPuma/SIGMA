<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Equipment;
use App\Models\User;

final class EquipmentPolicy
{
    /**
     * Determines whether the user can view the equipment listing.
     */
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isTechnician();
    }

    /**
     * Determines whether the user can view a specific equipment.
     */
    public function view(User $user, Equipment $equipment): bool
    {
        return $user->isAdmin() || $user->isTechnician();
    }

    /**
     * Determines whether the user can create new equipment.
     */
    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    /**
     * Determines whether the user can update an existing equipment.
     */
    public function update(User $user, Equipment $equipment): bool
    {
        return $user->isAdmin();
    }

    /**
     * Determines whether the user can delete an equipment.
     */
    public function delete(User $user, Equipment $equipment): bool
    {
        return $user->isAdmin();
    }

    /**
     * Whether the user may inspect meter readings of this equipment.
     */
    public function viewMeterReadings(User $user, Equipment $equipment): bool
    {
        return $this->view($user, $equipment);
    }

    /**
     * Whether the user may record meter readings: administrators and
     * technicians, never operators.
     */
    public function recordMeterReading(User $user, Equipment $equipment): bool
    {
        return $user->isAdmin() || $user->isTechnician();
    }

    /**
     * Whether the user may reset/replace a physical meter. A separate ability
     * so the role list can be tightened without touching reading permissions.
     */
    public function resetMeter(User $user, Equipment $equipment): bool
    {
        return $user->isAdmin() || $user->isTechnician();
    }

    /**
     * Custom method kept for compatibility.
     */
    public function manage(User $user, ?Equipment $equipment = null): bool
    {
        return $user->isAdmin();
    }

    /**
     * Custom method kept for compatibility.
     */
    public function manageAny(User $user): bool
    {
        return $user->isAdmin();
    }
}
