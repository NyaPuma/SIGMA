# ADR-0004: Ticket Parts Cost Accounting

## Status

Accepted

## Context

Technicians can now register the spare parts consumed during an intervention
(`stock_movements` rows with `ticket_id`, `unit_price_snapshot` and `movement_type`).
The ticket already carries `actual_cost`, filled by the technician when closing it. Two
cost numbers could easily be double-counted if their meanings were not fixed.

What the code does today (verified):

- `actual_cost` is whatever the closer submits (`CloseTicketAction` writes it from the
  request); it is used by `MonthlyTicketsQuery`, `AnalyticsDashboardService` and the
  monthly reports as the intervention cost. It is not derived from stock.
- `StockDashboardService::costByTicket()` computes parts cost from
  `ABS(quantity) * unit_price_snapshot` grouped by `ticket_id`, including returns with
  their own snapshot.

## Decision

1. **`actual_cost` keeps its meaning: the manually recorded intervention cost**
   (labour/other costs entered at closure). It is never filled from stock.
2. **Parts cost is derived, never stored on the ticket**:
   `parts_cost(ticket) = Σ(out quantity × snapshot) − Σ(return quantity × snapshot)`.
   The ticket parts endpoint and the stock reports compute it from the immutable
   movements, so historical prices are preserved.
3. **Returns reduce the effective parts cost** using the weighted snapshot of the
   remaining consumed movements; the original outbound movements are never edited.
4. **Stock adjustments are not ticket consumption**: only `out` and `return`
   movements with a `ticket_id` count.
5. **Combined intervention cost** is presented as `actual_cost + parts_cost` in the
   UI/reporting where both are known - it is not persisted, which is what prevents
   double counting.
6. No schema change was needed for cost. The only schema addition of this phase is
   `inventory_operation_keys` (idempotency).

## Consequences

- Parts costs stay reproducible from history even if catalogue prices change.
- Closing a ticket does not change the parts cost; a return after closure is
  intentionally not allowed (operations require an active intervention), so a closed
  ticket's cost is final.
- Reports that use `actual_cost` keep their previous meaning; reports that use stock
  movements keep counting parts once.
