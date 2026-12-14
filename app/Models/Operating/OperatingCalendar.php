<?php

declare(strict_types=1);

namespace App\Models\Operating;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Reusable operating calendar definition. Its operating pattern lives in
 * immutable revisions so history never changes when a schedule is edited.
 *
 * @property int $id
 * @property string $name
 * @property string $timezone
 * @property bool $active
 * @property int $current_revision
 */
final class OperatingCalendar extends Model
{
    use Auditable;
    use SoftDeletes;

    protected $connection = 'assets';

    protected $fillable = ['name', 'description', 'timezone', 'active', 'current_revision', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'current_revision' => 'integer'];
    }

    /** @return HasMany<OperatingCalendarRevision, $this> */
    public function revisions(): HasMany
    {
        return $this->hasMany(OperatingCalendarRevision::class)->orderBy('revision');
    }

    /** @return HasMany<EquipmentOperatingCalendarAssignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(EquipmentOperatingCalendarAssignment::class);
    }

    /** @param Builder<OperatingCalendar> $query
     *  @return Builder<OperatingCalendar> */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    /**
     * The revision effective on a local date (latest effective_from <= date).
     */
    public function revisionForDate(\DateTimeInterface|string $date): ?OperatingCalendarRevision
    {
        $day = $date instanceof \DateTimeInterface ? $date->format('Y-m-d') : substr((string) $date, 0, 10);

        return $this->revisions()
            ->where('effective_from', '<=', $day)
            ->orderByDesc('effective_from')
            ->first();
    }
}
