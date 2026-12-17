<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Room;
use App\Repositories\Contracts\RoomRepositoryInterface;
use App\Support\SqlPattern;
use Illuminate\Pagination\LengthAwarePaginator;

final class RoomRepository implements RoomRepositoryInterface
{
    /**
     * {@inheritDoc}
     */
    public function findById(int $id): ?Room
    {
        return Room::find($id);
    }

    /**
     * {@inheritDoc}
     */
    public function getAll(array $relations = [], array $withCounts = [], ?string $search = null, ?string $location = null): LengthAwarePaginator
    {
        $query = Room::with($relations)->withCount($withCounts)->latest();

        // Search filter (name, code) — mirrors the rooms management UI.
        if ($search) {
            SqlPattern::whereContains($query, ['name', 'code'], $search);
        }

        // Location filter
        if ($location) {
            SqlPattern::whereContains($query, ['location'], $location);
        }

        return $query->paginate(15);
    }

    /**
     * {@inheritDoc}
     */
    /**
     * @return array<int, array<string, mixed>>
     */
    public function getActive(): array
    {
        $result = Room::where('active', true)
            ->orderBy('location')
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'location'])
            ->toArray();

        /** @var array<int, array<string, mixed>> $result */
        return $result;
    }

    /**
     * {@inheritDoc}
     */
    public function create(array $data): Room
    {
        return Room::create($data);
    }

    /**
     * {@inheritDoc}
     */
    public function update(Room $room, array $data): bool
    {
        return $room->update($data);
    }

    /**
     * {@inheritDoc}
     */
    public function inactivate(Room $room): bool
    {
        return $room->update(['active' => false]);
    }
}
