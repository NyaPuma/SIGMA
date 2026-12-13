<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EquipmentMeterTypeEnum;
use Database\Factories\MaintenancePlanFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $equipment_id
 * @property string $name
 * @property string $interval_type
 * @property int $interval_value
 * @property bool $active
 * @property Carbon|null $next_due_date
 * @property string|null $next_due_value
 * @property Carbon|null $last_generated_at
 * @property-read Equipment|null $equipment
 * @property-read Collection<int, Part> $parts
 */
final class MaintenancePlan extends Model
{
    /** @use HasFactory<MaintenancePlanFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $connection = 'maintenance';

    protected $fillable = [
        'equipment_id',
        'name',
        'interval_type',
        'interval_value',
        'description',
        'active',
        'next_due_date',
        'next_due_value',
        'last_generated_at',
    ];

    protected function casts(): array
    {
        return [
            'interval_value' => 'integer',
            'active' => 'boolean',
            'next_due_date' => 'date',
            'next_due_value' => 'decimal:2',
            'last_generated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Equipment, $this> */
    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    /**
     * Load the plan's parts across connections.
     *
     * `maintenance_plan_part` lives on this model's connection while `parts`
     * lives on inventory, so an Eloquent belongsToMany cannot query the pivot:
     * read it here, load the parts separately and attach the pivot values.
     */
    public function loadParts(): self
    {
        $pivotRows = $this->getConnection()
            ->table('maintenance_plan_part')
            ->where('maintenance_plan_id', $this->getKey())
            ->get(['part_id', 'expected_quantity']);

        $parts = Part::query()
            ->whereIn('id', $pivotRows->pluck('part_id'))
            ->get()
            ->keyBy('id');

        $resolved = $pivotRows
            ->map(function (object $row) use ($parts): ?Part {
                $partId = is_numeric($row->part_id) ? (int) $row->part_id : 0;
                $part = $parts->get($partId);

                if ($part === null) {
                    return null;
                }

                $part->setRelation('pivot', new Pivot([
                    'maintenance_plan_id' => $this->getKey(),
                    'part_id' => $partId,
                    'expected_quantity' => is_numeric($row->expected_quantity) ? (int) $row->expected_quantity : 0,
                ]));

                return $part;
            })
            ->filter()
            ->values();

        $this->setRelation('parts', $resolved);

        return $this;
    }

    /** @param Builder<MaintenancePlan> $query
     *  @return Builder<MaintenancePlan> */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    /** @return HasMany<MaintenancePlanOccurrence, $this> */
    public function occurrences(): HasMany
    {
        return $this->hasMany(MaintenancePlanOccurrence::class);
    }

    /** @return HasMany<MaintenancePlanMeterOccurrence, $this> */
    public function meterOccurrences(): HasMany
    {
        return $this->hasMany(MaintenancePlanMeterOccurrence::class)->latest('generated_at')->latest('id');
    }

    /**
     * All three interval types can be scheduled automatically now: days from
     * the calendar, usage_hours/cycles from the equipment meter readings.
     */
    public function supportsAutomaticScheduling(): bool
    {
        return $this->requiresMeterReading() || $this->interval_type === 'days';
    }

    /**
     * Whether the interval is measured by an equipment meter.
     */
    public function requiresMeterReading(): bool
    {
        return EquipmentMeterTypeEnum::normalize($this->interval_type) !== null;
    }

    /**
     * The meter type this plan consumes, when it is usage-based.
     */
    public function meterType(): ?EquipmentMeterTypeEnum
    {
        return EquipmentMeterTypeEnum::normalize($this->interval_type);
    }

    /**
     * A usage-based plan without a threshold has no baseline reading yet and
     * must not generate anything.
     */
    public function isAwaitingBaseline(): bool
    {
        return $this->requiresMeterReading() && $this->next_due_value === null;
    }

    public function isOverdue(): bool
    {
        return $this->active
            && $this->next_due_date !== null
            && $this->next_due_date->lte(today());
    }
}
