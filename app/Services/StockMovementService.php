<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\StockMovementTypeEnum;
use App\Models\Part;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\Realtime;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;

/**
 * Centralizes all part stock changes.
 *
 * Business rule: any change to `current_stock` must go through a record in
 * `stock_movements`, within a transaction, ensuring full traceability and atomicity.
 */
final class StockMovementService
{
    /**
     * Records a movement and updates part stock atomically.
     *
     * @param  int  $quantity  quantity (positive for in/return, negative for out,
     *                         signed for adjust — any value accepted)
     * @param  User|null  $user  user recording the movement
     */
    public function record(
        Part $part,
        StockMovementTypeEnum $movementType,
        int $quantity,
        ?string $reason = null,
        ?int $ticketId = null,
        ?int $equipmentId = null,
        ?User $user = null,
        ?float $unitPriceSnapshot = null,
    ): StockMovement {
        if ($quantity === 0) {
            throw new InvalidArgumentException('A movement quantity cannot be zero.');
        }

        return DB::connection('inventory')->transaction(function () use ($part, $movementType, $quantity, $reason, $ticketId, $equipmentId, $user, $unitPriceSnapshot) {
            $locked = Part::query()->lockForUpdate()->find($part->id);

            if ($locked === null) {
                throw new RuntimeException("Part '{$part->sku}' not found.");
            }

            return $this->applyMovement($locked, $movementType, $quantity, $reason, $ticketId, $equipmentId, $user, $unitPriceSnapshot);
        });
    }

    /**
     * Consumes several parts for one ticket in a single inventory transaction.
     *
     * All requested parts are locked in ascending id order, the whole batch is
     * validated before anything is written, and a failure rolls back every item.
     * The idempotency key is persisted with the result so a retried submission
     * returns the first result instead of consuming twice.
     *
     * @param  array<int, array{part_id: mixed, quantity: mixed}>  $items
     * @return array{parts: array<int, array<string, mixed>>, movements: array<int, array<string, mixed>>, total_cost: float}
     */
    public function consumeForTicket(
        int $ticketId,
        ?int $equipmentId,
        array $items,
        ?User $user,
        string $idempotencyKey,
        ?callable $onCommitted = null,
    ): array {
        return DB::connection('inventory')->transaction(function () use ($ticketId, $equipmentId, $items, $user, $idempotencyKey, $onCommitted): array {
            $replay = $this->beginOperation($idempotencyKey, 'consume', $ticketId, $user?->id);

            if ($replay !== null) {
                return $replay;
            }

            $quantities = $this->normalizeItems($items);

            /** @var array<int, Part> $parts */
            $parts = Part::query()
                ->whereIn('id', array_keys($quantities))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id')
                ->all();

            if (count($parts) !== count($quantities)) {
                throw ValidationException::withMessages([
                    'items' => 'One or more parts do not exist.',
                ]);
            }

            foreach ($quantities as $partId => $quantity) {
                $part = $parts[$partId];

                if (! $part->active) {
                    throw ValidationException::withMessages([
                        'items' => "Part '{$part->sku}' is inactive.",
                    ]);
                }

                if ($part->current_stock < $quantity) {
                    throw ValidationException::withMessages([
                        'items' => "Insufficient stock for part '{$part->sku}'.",
                    ]);
                }
            }

            foreach ($quantities as $partId => $quantity) {
                $this->applyMovement(
                    $parts[$partId],
                    StockMovementTypeEnum::Out,
                    $quantity,
                    'Ticket parts consumption',
                    $ticketId,
                    $equipmentId,
                    $user,
                    (float) $parts[$partId]->cost_price,
                );
            }

            $summary = $this->summaryForTicket($ticketId);
            $this->finishOperation($idempotencyKey, $summary);
            $this->announce($ticketId, $onCommitted);

            return $summary;
        });
    }

    /**
     * Returns unused parts of one ticket in a single inventory transaction.
     *
     * The returned quantity can never exceed what is still consumed for the
     * ticket, and the unit price is the weighted snapshot of those movements so
     * the effective parts cost decreases by exactly the returned value.
     *
     * @return array{parts: array<int, array<string, mixed>>, movements: array<int, array<string, mixed>>, total_cost: float}
     */
    public function returnForTicket(
        int $ticketId,
        ?int $equipmentId,
        int $partId,
        int $quantity,
        ?User $user,
        string $idempotencyKey,
        ?callable $onCommitted = null,
    ): array {
        if ($quantity <= 0) {
            throw ValidationException::withMessages([
                'quantity' => 'The returned quantity must be a positive integer.',
            ]);
        }

        return DB::connection('inventory')->transaction(function () use ($ticketId, $equipmentId, $partId, $quantity, $user, $idempotencyKey, $onCommitted): array {
            $replay = $this->beginOperation($idempotencyKey, 'return', $ticketId, $user?->id);

            if ($replay !== null) {
                return $replay;
            }

            $part = Part::query()->lockForUpdate()->find($partId);

            if (! $part instanceof Part) {
                throw ValidationException::withMessages([
                    'part_id' => 'The selected part does not exist.',
                ]);
            }

            [$remainingQuantity, $remainingValue] = $this->remainingConsumption($ticketId, $partId);

            if ($quantity > $remainingQuantity) {
                throw ValidationException::withMessages([
                    'quantity' => 'The returned quantity exceeds the quantity consumed for this ticket.',
                ]);
            }

            $snapshot = round($remainingValue / max($remainingQuantity, 1), 2);

            $this->applyMovement(
                $part,
                StockMovementTypeEnum::Return,
                $quantity,
                'Ticket parts return',
                $ticketId,
                $equipmentId,
                $user,
                $snapshot,
            );

            $summary = $this->summaryForTicket($ticketId);
            $this->finishOperation($idempotencyKey, $summary);
            $this->announce($ticketId, $onCommitted);

            return $summary;
        });
    }

    /**
     * Runs the realtime hint only for work that really happened (never on a
     * replayed idempotent request), after the inventory transaction commits.
     */
    private function announce(int $ticketId, ?callable $onCommitted): void
    {
        if ($onCommitted === null) {
            return;
        }

        Realtime::broadcast(
            'inventory',
            static function () use ($onCommitted): void {
                $onCommitted();
            },
            ['ticket_id' => $ticketId],
        );
    }

    /**
     * Consumed parts (out movements minus returns) and their cost for one ticket.
     *
     * @return array{parts: array<int, array<string, mixed>>, movements: array<int, array<string, mixed>>, total_cost: float}
     */
    public function summaryForTicket(int $ticketId): array
    {
        $movements = StockMovement::query()
            ->where('ticket_id', $ticketId)
            ->whereIn('movement_type', [StockMovementTypeEnum::Out->value, StockMovementTypeEnum::Return->value])
            ->orderBy('id')
            ->get();

        /** @var array<int, int> $partIds */
        $partIds = $movements->pluck('part_id')->unique()->values()->all();
        /** @var array<int, Part> $catalog */
        $catalog = Part::query()->whereIn('id', $partIds)->get()->keyBy('id')->all();

        /** @var array<int, array{part_id: int, name: string, sku: string, unit_of_measure: string, consumed_quantity: int, returned_quantity: int, cost: float}> $rows */
        $rows = [];

        foreach ($movements as $movement) {
            $partId = (int) $movement->part_id;
            $part = $catalog[$partId] ?? null;
            $isReturn = $movement->movement_type === StockMovementTypeEnum::Return->value;
            $quantity = abs((int) $movement->quantity);
            $value = $quantity * (float) $movement->unit_price_snapshot;

            $rows[$partId] ??= [
                'part_id' => $partId,
                'name' => $part instanceof Part ? $part->name : '#'.$partId,
                'sku' => $part instanceof Part ? $part->sku : '',
                'unit_of_measure' => $part instanceof Part ? $part->unit_of_measure : '',
                'consumed_quantity' => 0,
                'returned_quantity' => 0,
                'cost' => 0.0,
            ];

            if ($isReturn) {
                $rows[$partId]['returned_quantity'] += $quantity;
                $rows[$partId]['cost'] -= $value;
            } else {
                $rows[$partId]['consumed_quantity'] += $quantity;
                $rows[$partId]['cost'] += $value;
            }
        }

        $parts = array_values(array_map(static function (array $row): array {
            $row['cost'] = round($row['cost'], 2);
            $row['remaining_quantity'] = max($row['consumed_quantity'] - $row['returned_quantity'], 0);

            return $row;
        }, $rows));

        $total = round(array_sum(array_map(static fn (array $row): float => $row['cost'], $parts)), 2);

        $recent = $movements->take(-50)->reverse()->values()->map(static function (StockMovement $movement) use ($catalog): array {
            $partId = (int) $movement->part_id;

            return [
                'id' => (int) $movement->id,
                'part_id' => $partId,
                'part_name' => ($catalog[$partId] ?? null) instanceof Part ? $catalog[$partId]->name : '#'.$partId,
                'movement_type' => $movement->movement_type,
                'quantity' => abs((int) $movement->quantity),
                'unit_price_snapshot' => (float) $movement->unit_price_snapshot,
                'user_id' => $movement->user_id,
                'created_at' => $movement->created_at?->toIso8601String(),
            ];
        })->all();

        return [
            'parts' => $parts,
            'movements' => $recent,
            'total_cost' => $total,
        ];
    }

    /**
     * Applies one movement to an already locked part row.
     */
    private function applyMovement(
        Part $locked,
        StockMovementTypeEnum $movementType,
        int $quantity,
        ?string $reason,
        ?int $ticketId,
        ?int $equipmentId,
        ?User $user,
        ?float $unitPriceSnapshot,
    ): StockMovement {
        $delta = $this->delta($movementType, $quantity);
        $newStock = $locked->current_stock + $delta;

        if ($newStock < 0) {
            throw new InvalidArgumentException(
                "Insufficient stock: the movement would leave part '{$locked->sku}' with negative stock."
            );
        }

        $snapshot = $unitPriceSnapshot ?? (float) $locked->cost_price;

        $locked->update([
            'current_stock' => $newStock,
        ]);

        return StockMovement::create([
            'part_id' => $locked->id,
            'ticket_id' => $ticketId,
            'equipment_id' => $equipmentId,
            'user_id' => $user?->id,
            'movement_type' => $movementType->value,
            'quantity' => $quantity,
            'reason' => $reason !== null ? trim($reason) : null,
            'unit_price_snapshot' => $snapshot,
            'stock_after' => $newStock,
        ]);
    }

    /**
     * @param  array<int, array{part_id: mixed, quantity: mixed}>  $items
     * @return array<int, int> part id => quantity, in ascending id order
     */
    private function normalizeItems(array $items): array
    {
        $quantities = [];

        foreach ($items as $item) {
            $partId = is_numeric($item['part_id'] ?? null) ? (int) $item['part_id'] : 0;
            $quantity = is_numeric($item['quantity'] ?? null) ? (int) $item['quantity'] : 0;

            if ($partId <= 0 || $quantity <= 0) {
                throw ValidationException::withMessages([
                    'items' => 'Every item needs a valid part and a positive quantity.',
                ]);
            }

            $quantities[$partId] = ($quantities[$partId] ?? 0) + $quantity;
        }

        if ($quantities === []) {
            throw ValidationException::withMessages([
                'items' => 'At least one part is required.',
            ]);
        }

        ksort($quantities);

        return $quantities;
    }

    /**
     * Remaining consumed quantity and value for one ticket and part.
     *
     * @return array{0: int, 1: float}
     */
    private function remainingConsumption(int $ticketId, int $partId): array
    {
        $movements = StockMovement::query()
            ->where('ticket_id', $ticketId)
            ->where('part_id', $partId)
            ->whereIn('movement_type', [StockMovementTypeEnum::Out->value, StockMovementTypeEnum::Return->value])
            ->get();

        $quantity = 0;
        $value = 0.0;

        foreach ($movements as $movement) {
            $signed = $movement->movement_type === StockMovementTypeEnum::Return->value
                ? -abs((int) $movement->quantity)
                : abs((int) $movement->quantity);

            $quantity += $signed;
            $value += $signed * (float) $movement->unit_price_snapshot;
        }

        return [max($quantity, 0), max($value, 0.0)];
    }

    /**
     * Returns a previous result for a repeated key, or reserves the key.
     *
     * @return array{parts: array<int, array<string, mixed>>, movements: array<int, array<string, mixed>>, total_cost: float}|null
     */
    private function beginOperation(string $key, string $operation, int $ticketId, ?int $userId): ?array
    {
        $existing = DB::connection('inventory')->table('inventory_operation_keys')
            ->where('key', $key)
            ->lockForUpdate()
            ->first();

        if ($existing !== null) {
            return $this->replayOrFail($existing->response);
        }

        try {
            DB::connection('inventory')->table('inventory_operation_keys')->insert([
                'key' => $key,
                'operation' => $operation,
                'ticket_id' => $ticketId,
                'user_id' => $userId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException) {
            // A concurrent submission inserted the same key first.
            $row = DB::connection('inventory')->table('inventory_operation_keys')->where('key', $key)->first();

            return $this->replayOrFail($row?->response);
        }

        return null;
    }

    /**
     * @return array{parts: array<int, array<string, mixed>>, movements: array<int, array<string, mixed>>, total_cost: float}
     */
    private function replayOrFail(mixed $response): array
    {
        if (! is_string($response)) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'The same operation is still being processed.',
            ]);
        }

        /** @var array{parts: array<int, array<string, mixed>>, movements: array<int, array<string, mixed>>, total_cost: float} $decoded */
        $decoded = json_decode($response, true, 512, JSON_THROW_ON_ERROR);

        return $decoded;
    }

    /**
     * @param  array{parts: array<int, array<string, mixed>>, movements: array<int, array<string, mixed>>, total_cost: float}  $summary
     */
    private function finishOperation(string $key, array $summary): void
    {
        DB::connection('inventory')->table('inventory_operation_keys')
            ->where('key', $key)
            ->update([
                'response' => json_encode($summary, JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ]);
    }

    /**
     * Calculates stock delta based on movement type.
     */
    private function delta(StockMovementTypeEnum $type, int $quantity): int
    {
        return match ($type) {
            StockMovementTypeEnum::In,
            StockMovementTypeEnum::Return => abs($quantity),
            StockMovementTypeEnum::Out => -abs($quantity),
            StockMovementTypeEnum::Adjust => $quantity,
        };
    }
}
