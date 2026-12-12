<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One scheduled occurrence of a preventive maintenance plan and the ticket it
 * generated. Rows are never deleted or edited into a different due date: the
 * unique (plan, due date) pair is the idempotency guarantee.
 *
 * @property int $id
 * @property int $maintenance_plan_id
 * @property Carbon $due_date
 * @property int|null $ticket_id
 * @property Carbon $generated_at
 */
final class MaintenancePlanOccurrence extends Model
{
    protected $connection = 'maintenance';

    protected $fillable = [
        'maintenance_plan_id',
        'due_date',
        'ticket_id',
        'generated_at',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'generated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<MaintenancePlan, $this> */
    public function maintenancePlan(): BelongsTo
    {
        return $this->belongsTo(MaintenancePlan::class);
    }

    /** @return BelongsTo<Ticket, $this> */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }
}
