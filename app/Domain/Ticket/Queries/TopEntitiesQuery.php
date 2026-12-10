<?php

namespace App\Domain\Ticket\Queries;

use App\Models\Equipment;
use App\Models\Room;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final readonly class TopEntitiesQuery
{
    /**
     * @param  Builder<Ticket>  $baseQuery
     */
    public function __construct(
        private Builder $baseQuery,
    ) {}

    /**
     * @return Collection<int, array{name: string, total: int, subtitle: string}>
     */
    public function getTopEquipments(): Collection
    {
        $rows = (clone $this->baseQuery)
            ->whereNotNull('tickets.equipment_id')
            ->select('tickets.equipment_id', DB::raw('COUNT(*) as total'))
            ->groupBy('tickets.equipment_id')
            ->orderByDesc('total')
            ->limit(5)
            ->get();

        $names = Equipment::withTrashed()
            ->whereIn('id', $rows->pluck('equipment_id')->filter()->all())
            ->pluck('name', 'id');

        return $this->mapRows($rows, $names, 'equipment_id', 'interventions');
    }

    /**
     * @return Collection<int, array{name: string, total: int, subtitle: string}>
     */
    public function getTopRooms(): Collection
    {
        $rows = (clone $this->baseQuery)
            ->whereNotNull('tickets.room_id')
            ->select('tickets.room_id', DB::raw('COUNT(*) as total'))
            ->groupBy('tickets.room_id')
            ->orderByDesc('total')
            ->limit(5)
            ->get();

        $names = Room::withTrashed()
            ->whereIn('id', $rows->pluck('room_id')->filter()->all())
            ->pluck('name', 'id');

        return $this->mapRows($rows, $names, 'room_id', 'tickets');
    }

    /**
     * @return Collection<int, array{name: string, total: int, subtitle: string}>
     */
    public function getTopTechnicians(): Collection
    {
        $rows = (clone $this->baseQuery)
            ->whereNotNull('tickets.assigned_to')
            ->select('tickets.assigned_to', DB::raw('COUNT(*) as total'))
            ->groupBy('tickets.assigned_to')
            ->orderByDesc('total')
            ->limit(5)
            ->get();

        $names = User::withTrashed()
            ->whereIn('id', $rows->pluck('assigned_to')->filter()->all())
            ->pluck('name', 'id');

        return $this->mapRows($rows, $names, 'assigned_to', 'actions');
    }

    /**
     * @param  iterable<array-key, mixed>  $rows
     * @param  iterable<array-key, mixed>  $names
     * @return Collection<int, array{name: string, total: int, subtitle: string}>
     */
    private function mapRows(iterable $rows, iterable $names, string $idKey, string $subtitle): Collection
    {
        $names = collect($names);

        /** @var Collection<int, array{name: string, total: int, subtitle: string}> $result */
        $result = collect($rows)->map(function (mixed $row) use ($names, $idKey, $subtitle): array {
            $id = data_get($row, $idKey);
            $name = is_numeric($id) ? ($names[(int) $id] ?? null) : null;

            return [
                'name' => is_string($name) ? $name : '',
                'total' => is_numeric(data_get($row, 'total')) ? (int) data_get($row, 'total') : 0,
                'subtitle' => $subtitle,
            ];
        });

        return $result;
    }
}
