<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Operating\OperatingCalendar;
use App\Models\User;

/**
 * Operating calendars: technicians may read schedules, only administrators
 * may change definitions, revisions or assignments.
 */
final class OperatingCalendarPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isTechnician();
    }

    public function view(User $user, OperatingCalendar $calendar): bool
    {
        return $user->isAdmin() || $user->isTechnician();
    }

    public function manage(User $user): bool
    {
        return $user->isAdmin();
    }
}
