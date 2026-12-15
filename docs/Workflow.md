## Workflow & State Transition Rules and Auditing

The lifecycle of a fault is strictly managed via Eloquent ORM. All operational actions dispatch events that feed the background history through the system's migration infrastructure and audit tables, recording in the `audits` table the users, JSON-structured payloads with modified fields (`old_values` and `new_values`), and automatic control timestamps (`created_at`, `in_progress_at`, `closed_at`).

Each state transition or new comment additionally dispatches an **asynchronous Job** in the Queue to send real-time notifications via **WebSockets** (through Laravel Echo / Pusher) and formatted emails.

### Transition Details and Expected Behavior

#### 1. From [Open] to [In Progress]
* **Trigger:** The Administrator approves and submits the technical allocation in the AI-assisted interface (`PATCH /admin/tickets/{id}/atribuir`) or the Technician clicks "Start Repair" on their exclusive panel (`PUT /technician/tickets/{id}/start`).
* **Business Rule:**
  - The system associates the technician ID to the `assigned_to` field in the `tickets` table.
  - The server automatically injects the current timestamp into the `in_progress_at` column via the `now()` macro.
  - The ticket is locked for editing or reassignment by other users.
  - **Notification:** The ticket creator (`user_id`) receives a real-time alert via WebSockets and an email notification warning that the intervention has started.

#### 2. From [In Progress] to [Pending Budget] (Exceptional Workflow)
* **Trigger:** The Technician detects the need to acquire high-cost external components and dispatches route `PUT /technician/tickets/{id}/request-budget`.
* **Business Rule:**
  - The financial estimate (`budget_amount`) and technical justification become mandatory fields in the form.
  - The ticket state changes to the budget pause identifier and the operational resolution timer (SLA) is **suspended**.
  - **Notification:** The Administrator receives an instant warning on their dashboard and reactive counters increment the alert.

#### 3. From [Pending Budget] to [In Progress] or [Cancelled]
* **Trigger:** The Administrator takes a financial decision action on the budget at the protected route `PATCH /admin/tickets/{id}/approve-budget`.
* **Business Rule:**
  - **If Approved:** The ticket returns to the `In Progress` state, the `budget_approved_by` field records the administrator ID, the SLA is reactivated on the server, and the technician receives a real-time push to proceed with the repair.
  - **If Rejected:** The ticket is moved to the `Cancelled` state, requiring Administrator feedback. The `closed_at` timestamp is filled.

#### 4. From [In Progress] to [Closed]
* **Trigger:** The Technician completes the physical mechanical/electrical repair in the factory and clicks "Close Ticket" (`PUT /technician/tickets/{id}/close`).
* **Business Rule:**
  - The *Form Request* requires descriptive entry of the final technical report, minutes spent (`minutes_spent`), and a record of parts consumed from internal stock.
  - **Parts consumption (while In Progress):** the assigned technician (or an administrator) registers consumed parts from the ticket detail page (`POST /tickets/{ticket}/parts/consume`, batched and atomic in the `inventory` database) and can return unused parts (`POST /tickets/{ticket}/parts/return`, which never deletes the original movement). Ticket data lives in `maintenance` and stock in `inventory`, so the two are separate transactions: the parts stay registered even if the closure later fails, and the technician can retry the closure or return the parts.
  - The parts cost is derived from the immutable stock movements (`out` minus `return` at their historical unit price) and is shown separately from the intervention cost (`actual_cost`).
  - The system records the final timestamp in the `closed_at` column and reactively updates statistical dashboards (`Chart.js`) via WebSockets. The ticket is locked, preventing insertion of new operational comments.

#### 5. From [Open] to [Cancelled]
* **Trigger:** The operator decides to cancel the alert due to a registration error or duplication via route `POST /tickets/{id}/cancel`.
* **Business Rule:**
  - **Strict Security Condition:** The operation is only validated by the controller if the ticket remains in the original `Open` state and the `user_id` matches the record creator. If the ticket has already been claimed by a technician (`In Progress`), the controller blocks the request and returns an HTTP `403 Access Denied` exception.

---

## Automatic preventive maintenance (day-based plans)

Active maintenance plans whose interval type is `days` are evaluated by the scheduler and generate standard preventive tickets.

### Recurrence

- A plan stores its next due date (`maintenance_plans.next_due_date`). A new day-based plan starts at creation + interval; a plan edited to another interval is recomputed from its last occurrence (or today) + the new interval.
- An overdue plan keeps its overdue date on edit, so pending work is never hidden.
- Switching a plan to `usage_hours` or `cycles` clears the due date and switches it to meter-based scheduling (`maintenance:generate-meter-due`, every 15 minutes): see "Usage-based preventive maintenance" below.
- The next due date is always **the due date + interval** (never "today + interval"), so a late scheduler run does not drift the schedule.

### Generation

`php artisan maintenance:generate-due [--dry-run] [--limit=N]` (scheduled daily at 03:00, `withoutOverlapping`):

1. Selects active day-based plans with `next_due_date <= today`, oldest first, up to the limit.
2. For each plan, inside one `maintenance` transaction: locks the plan row, re-checks the due date, resolves the equipment, creates (or resumes) the occurrence row for that due date, creates the preventive ticket scheduled for that due date, links it to the occurrence, then advances the due date by one interval.
3. The unique index on `(maintenance_plan_id, due_date)` is the final idempotency guarantee; a crashed run resumes from the occurrence instead of duplicating it.
4. A failure rolls back ticket, occurrence and due date together and is logged; the plan stays due for the next run.

### Catch-up policy

Each run generates **at most one occurrence per plan** and processes at most `limit` plans. A plan that missed several intervals drains its backlog over several runs (one per day) instead of creating an unbounded burst. No occurrence is silently skipped.

### Realtime, audit and notifications

Generated tickets are normal tickets: the existing observers broadcast the dashboard update and create audit rows on `platform` after commit. No stock is deducted - expected parts on a plan are a reference, not consumption (see PR #212's workflow).

### Creator attribution

Tickets are system-generated with no reporter (the schema allows it, like public QR tickets) unless `MAINTENANCE_SCHEDULER_ACTOR_ID` names an active administrator. A configured but invalid actor makes the run fail visibly instead of attributing the ticket to an arbitrary user.

### Troubleshooting

- `php artisan maintenance:generate-due --dry-run` shows what would be generated.
- `storage/logs/maintenance-scheduler.log` holds the daily summary; failures also go to the application log with the plan id.
- In local SQLite development all six connections share one file; a cache write inside the maintenance transaction can hit "database is locked". Run `CACHE_STORE=array php artisan maintenance:generate-due` locally, or use separate database files / MySQL.

---

## Operating calendars and planned operating time

- `operating_calendars` (assets) hold metadata; their pattern lives in immutable `operating_calendar_revisions` (effective-from date, IANA timezone, weekly shifts, dated exceptions). Editing a schedule creates a new revision; history is never rewritten.
- Weekly shifts are local wall-clock intervals (multiple per weekday, overnight when end <= start, 24 h when start == end). Dated exceptions override the week for that date (closure or special hours).
- `equipment_operating_calendar_assignments` are effective-dated: a new assignment closes the previous one the day before it starts; no two assignments overlap.
- `EquipmentOperatingScheduleResolver` returns planned minutes, merged half-open intervals and explicit unconfigured gaps for a bounded range (400 days), converting local times to UTC through the IANA database (DST aware).
- Equipment without an assignment is **unconfigured**, never 0 minutes and never 24/7.
- Availability percentages combine this planned time with actual downtime in `equipment_downtime_periods` (see "Equipment availability calculation" below).

## Usage-based preventive maintenance (operating hours / cycles)

`php artisan maintenance:generate-meter-due [--dry-run] [--limit=N]` runs every 15 minutes (`withoutOverlapping`) and is independent from the day-based `maintenance:generate-due`.

### Baseline

- A plan stores `next_due_value` (decimal, same precision as the meter readings).
- Creating a usage-based plan with an existing meter reading sets `next_due_value = latest reading + interval`.
- Without a reading the threshold stays empty ("waiting for a meter reading"): the plan generates nothing. The first reading that arrives becomes the baseline once - **it never generates a retroactive ticket**, because the usage before the first reading is unknown.

### Threshold progression

1. The plan row is locked in a `maintenance` transaction.
2. The latest reading of the plan's meter type is read from `assets`.
3. `bccomp(reading, next_due_value)` decides: below the threshold → skip; at or above → generate.
4. One preventive ticket is created (Open status, the plan equipment, `source = preventive`, description with the meter type, due threshold and triggering reading), an occurrence is recorded and `next_due_value` advances by the interval (from the due value, never from the reading).

### Occurrences and idempotency

`maintenance_plan_meter_occurrences` stores `(plan, due_value, triggered_value, triggering_reading_id, ticket_id, generated_at)` with a **unique (maintenance_plan_id, due_value)** index. Duplicate workers, retries and crashes are safe: an occurrence with a ticket is finished (the plan advances) and never duplicated; an occurrence without a ticket is resumed.

### Catch-up

At most one occurrence per plan per run and at most `limit` tickets per run, oldest threshold first. A backlog (for example a plan 3 intervals behind) drains over several runs and no threshold is skipped.

### Editing plans

- Changing the interval while a threshold is already reached keeps it (overdue work is not hidden).
- Otherwise the threshold is recomputed from the last occurrence or the current reading plus the new interval.
- Changing the meter type re-baselines on the new meter (hours are never compared with cycles).
- Deactivating stops generation; reactivating keeps any overdue threshold, so it generates on the next run.

### Limitations

- Catch-up is intentionally one occurrence per plan per run.

---

## Equipment meter lifecycle (generations)

- **Raw value** is what the physical meter displays. **Cumulative usage** is the equipment's logical usage and never decreases: `cumulative = generation offset + raw`.
- A **reset, replacement or counter rollover** (`POST /equipments/{equipment}/meter-readings/reset`) creates an immutable `equipment_meter_resets` event and a baseline reading in a new generation. The offset keeps the cumulative usage continuous, so preventive thresholds stay valid.
- Reasons: `replacement`, `hardware_reset`, `counter_rollover`. A reset requires an existing baseline reading; the first reading must use the normal reading workflow.
- Readings are monotonic **within** a generation; a new generation accepts lower raw values. Equal values are accepted, fractional cycles are not.
- Authorized: administrators and technicians (equipment policy `resetMeter`); operators cannot record or reset. The reset event is audited after commit.
- A reset never generates a preventive ticket and never changes `next_due_value`; the next threshold is reached after the remaining usage.

---

## Maintenance reliability KPIs (analytics)

- **MTTR (Mean Time to Repair)** = the average of `tickets.minutes_spent` over closed, equipment-associated, non-preventive, non-cancelled/rejected, non-deleted tickets with recorded repair minutes. It measures **reported technician repair effort**, not machine downtime and not ticket lead time. It is `null` (rendered as unavailable, never 0) when no valid observation exists, and the sample count is always exposed.
- **Average Resolution Lead Time** = the average of `closed_at - opened_at` (the existing `average_resolution_minutes`). It is the complete elapsed time from creation to closure, including waiting and budget pauses - they are not reconstructed. It is never labelled MTTR.
- **MTBF (Mean Operating Hours Between Failures)** = estimated mean operating hours between reported equipment failures. Per equipment, consecutive corrective failure snapshots are ordered by ticket time; each interval is `current cumulative hours - previous cumulative hours` (exact decimal arithmetic on cumulative usage, never raw meter values, continuous across meter generations); the result is `sum(intervals) / count(intervals)`. Different equipment items are never mixed, and it is `null` with fewer than two valid observations. It cannot represent true machine uptime more accurately than the manual readings allow.
- **MCBF (Mean Cycles Between Failures)** = the same method on cumulative cycle readings. Never combined with hours.
- **Failure-time snapshots** = when a corrective ticket is created (web or QR), the latest available meter reading of its equipment is copied into `ticket_meter_snapshots` on the `maintenance` connection (raw, cumulative, generation, source reading id/time, capture time). No reading is fabricated and no historical ticket is backfilled: a reading taken today cannot establish the meter value at a failure reported months ago. Preventive tickets are never captured.
- **Measurement coverage** = corrective tickets with equipment, with a usage snapshot, without any reading, stale snapshots (source reading older than `ANALYTICS_SNAPSHOT_MAX_AGE_HOURS`, default 168 h) and the oldest source age. A ticket without a reading is an insufficient-data observation, never an error.

Actual equipment downtime is recorded explicitly since Phase 18 (see "Equipment downtime and service restoration" below); these reliability KPIs still do not represent it.

---

## Equipment downtime and service restoration

Downtime is tracked explicitly and separately from the ticket lifecycle:

- **Ticket lifecycle** (`opened_at`, `in_progress_at`, `closed_at`, `resolved_at`) and **technician repair effort** (`minutes_spent`) keep their own meaning. Neither is machine downtime.
- **Actual downtime** lives in `equipment_downtime_periods` (maintenance connection, equipment id as a scalar assets reference): `started_at`/`restored_at` are the actual physical times, while `created_at`/`updated_at` are when they were registered - a technician may record an event after it happened.
- `equipment_downtime_events` is append-only (`started`, `restored`) and keeps both `occurred_at` and `recorded_at`.
- **One active period per equipment**: `active_equipment_id` is unique while active and NULL after restoration, which is portable to SQLite and MySQL and safe under concurrency (the ticket row is locked and the unique index is the final guarantee).
- **Starting** requires a corrective ticket with equipment (preventive, cancelled and rejected tickets are refused), a non-future time, and records the authenticated user. **Restoring** is its own explicit operation - closing a ticket never restores service, and a ticket cannot be closed or cancelled while its equipment has an active downtime.
- Authorization: administrators, or the technician assigned to the ticket (`TicketPolicy::manageDowntime`); reading follows normal ticket access.
- This phase provides the downtime data source; OEE is not calculated (availability is calculated below).

---

## Equipment availability calculation

- **Formula:** `Availability (%) = ((Planned Operating Minutes - Downtime During Planned Operating Minutes) / Planned Operating Minutes) * 100`, rounded to two decimal places. The denominator is the time the equipment was actually scheduled to operate (resolver intervals), **not** the total elapsed calendar time. Example: 8 scheduled hours with 1 hour of downtime inside them is 87.5%.
- **Planned time** comes solely from `EquipmentOperatingScheduleResolver` (UTC half-open `[start, end)` intervals, 400-day maximum). **Downtime** comes solely from `equipment_downtime_periods.started_at`/`restored_at` (maintenance connection) - never ticket timestamps, `created_at`/`updated_at`, or event `recorded_at`.
- Downtime intervals are clipped to the requested range and merged (historical periods may overlap, and overlapping/adjacent periods are counted once), then intersected with the planned intervals. Only the intersection deducts: downtime outside scheduled operation (for example on a non-operating day) does not reduce availability, and a configured non-operating day contributes zero planned minutes, which is not the same as an unconfigured day.
- **Active downtime** (`restored_at` is null) is capped at the earliest of the requested range end and the current time: it is never counted into future time, and a period starting after the requested range is excluded.
- **Calculation statuses** (`availability_status`, with `availability_percentage` null unless `calculated`):
  - `not_configured` - no assignment covers the range; planned and available minutes are 0.
  - `partially_configured` - part of the range is uncovered; known planned/downtime minutes and `unconfigured_intervals` are preserved, but no percentage is manufactured from incomplete coverage.
  - `no_planned_time` - the range is fully configured but contains zero planned minutes; the percentage is null, never 100%.
  - `calculated` - the range is fully configured with positive planned minutes.
- **Endpoint:** `GET /equipments/{equipment}/availability?from=YYYY-MM-DD&to=YYYY-MM-DD` (name `equipments.availability.preview`), inside the authenticated web group and re-authorized with `EquipmentPolicy::view` on every request (administrators and technicians only; operators get 403, guests are unauthenticated). It accepts no client-supplied intervals or downtime values; all figures come from trusted database records, and the calculation is read-only.
- Availability is not reliability, MTTR, MTBF, resolution lead time, or platform uptime, and it is not OEE (at most one possible OEE component); no OEE is implemented.
- **Portfolio aggregation:** `GET /api/analytics/equipment-availability?from=YYYY-MM-DD&to=YYYY-MM-DD` (admin only, `TicketPolicy::viewAnalytics`, same 400-day date validation) aggregates every active, non-deleted equipment item in bounded batches. The portfolio percentage is weighted by planned operating minutes - `(sum of available) / (sum of planned) * 100`, rounded to two decimals - over only the items whose individual status is `calculated`; it is not an arithmetic average of individual percentages. `not_configured`, `partially_configured` and `no_planned_time` items are counted in `status_counts` and excluded from the denominator, never treated as 0%. The response exposes `calculated_coverage_count`/`calculated_coverage_percentage` against the full active scope, and `availability_percentage` is `null` when no item could be calculated (no valid denominator). Batch loading keeps the assets (assignments, revisions) and maintenance (downtime) connections separate with a constant number of queries per batch. In the same bounded batches - no second calculation pass - the response also exposes `lowest_availability_equipment`: at most ten `calculated` items (including legitimate 0% and 100%), ordered by individual availability percentage ascending with equipment id ascending as the stable tie-break, each entry carrying one-based `rank`, `equipment_id`, `name`, `serial` (null when stored as null), `availability_percentage`, `planned_minutes`, `downtime_within_planned_minutes` and `available_minutes`; it is an empty array when no equipment could be calculated and never contains non-`calculated` statuses. The Analytics dashboard (**Equipment availability** panel, after the reliability KPI cards) consumes this endpoint directly: it renders the server percentage and coverage without recalculating anything, loads once on page init and only reloads when the administrator applies a date range (never on dashboard polling), and labels its inputs `From (inclusive)` / `To (exclusive)` to mirror the `[from, to)` semantics. The dashboard renders the ranking in the same Equipment Availability panel, below the calculation-status distribution, from the same single response (no second request, no client-side sorting or recalculation): a semantic table with rank, equipment (linked to its detail page via the `ui.equipments.show` route template generated in Blade), serial (localized unavailable indicator when null), availability percentage (two decimals) and planned/downtime/available durations. Malformed ranking payloads (missing field, more than ten entries, non-consecutive ranks, duplicate or non-positive-safe-integer equipment ids, invalid types) reject the whole response through the existing invalid-response handling - server/frontend skew is all-or-nothing by contract. When the portfolio is empty the existing empty state is preserved; when active equipment exists but nothing was calculated, a localized no-ranking message replaces the table and no 0% rows are fabricated. The existing `metricAvailability` KPI remains platform availability and is unrelated.

