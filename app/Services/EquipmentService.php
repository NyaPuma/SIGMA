<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Equipment;
use App\Support\SqlPattern;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class EquipmentService
{
    /**
     * Returns a paginated listing of equipment based on search terms and status.
     *
     * @return LengthAwarePaginator<int, Equipment>
     */
    public function listPaginated(?string $search = null, ?string $status = null, int $perPage = 15): LengthAwarePaginator
    {
        $query = Equipment::with('room');

        if ($search !== null && $search !== '') {
            SqlPattern::whereContains($query, ['name', 'serial', 'brand', 'model'], $search);
        }

        if ($status !== null && $status !== '') {
            // Status filter: operational, maintenance, faulty, retired
            $query->where('status', $status);
        }

        // The shared item selector asks for larger pages; cap it so one
        // authenticated request cannot pull the whole inventory.
        $perPage = $perPage > 0 ? min($perPage, 100) : 15;

        return $query->orderBy('name')->paginate($perPage);
    }
}
