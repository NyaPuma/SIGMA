---
name: SIGMA Feature Delivery
description: Use when implementing or changing an end-to-end SIGMA maintenance workflow, including tickets, preventive maintenance, equipment, stock, budgets, users, notifications, or API/web behaviour.
---

# SIGMA feature delivery

Implement a complete vertical slice that follows the architecture already used by the
affected feature. Do not introduce a second pattern just because it is familiar.

## Trace the existing workflow first

1. Identify the affected web and API routes in `routes/web.php` and `routes/api.php`.
2. Follow middleware, controller, Form Request, Policy, Action/Domain Action, Service,
   Repository, Model, Event/Listener/Observer, Job/Notification, and API Resource or
   Blade view as applicable. Not every workflow uses every layer.
3. Read the neighbouring tests and the local README for the directories being changed.
4. Check whether a similar workflow already exists before adding a new abstraction.

## Implementation rules

- Keep controllers focused on HTTP concerns. Put single-purpose operations in Actions
  and orchestration in Services, following nearby conventions.
- Reuse existing DTOs and Form Requests; do not duplicate validation or business rules
  across the web and API paths.
- Enforce business invariants in application/domain code, not only in the UI.
- Keep side effects (notifications, mail, queued work, audit records) consistent with
  the existing transaction and event patterns.
- Preserve the existing role model: Operator, Technician, and Administrator. Verify
  both the route-level and resource-level behaviour when a workflow is role-restricted.
- Keep API Resources and web responses aligned with their established contracts.
- Add or update translations rather than introducing hard-coded user-facing strings.

## Completion checklist

- Add regression tests for success, validation failure, forbidden access, and relevant
  boundary conditions.
- Check whether the change affects reports, exports, audit history, scheduled work,
  queues, or notifications.
- Run the narrowest relevant test first, then the complete affected suite.
- Run Pint and PHPStan for PHP changes, and `npm run build` for frontend changes.
- Report exactly which checks ran and which could not be run.
