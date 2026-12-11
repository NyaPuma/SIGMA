# Multi-tenancy assessment

Status: assessment only - no tenancy code, packages or columns were added.

## Question

Should SIGMA support one organization, several facilities inside one organization, or
several independent organizations on a shared SaaS deployment?

## Recommendation

**Now: option 1 (single organization), designed so option 2 (facilities) is a scoped
feature later. Defer option 3 (multi-tenant SaaS) until a commercial requirement
exists.**

Rationale: the product is a maintenance-management system for one organization with
one set of users, roles, stock, equipment and budgets. Nothing in the current
requirements or data model needs tenant isolation. Facility scoping ("North plant" vs
"South plant") is an ordinary business dimension (a `facility_id` scope on rooms,
equipment, tickets, stock), not tenant isolation: facilities share users, roles,
inventory policy and reporting. Multi-tenant SaaS changes authentication, every
query, caching, queues, storage, backups and the six database connections - a
multi-month rework with no current customer asking for it.

## Hierarchy vs tenant isolation

- **Organizational hierarchy** is data inside one application instance: company →
  facility → department → room. Users may see several facilities; roles and reports
  cross them; one database, one deployment, one backup. Implemented with scoping
  columns and policies.
- **Tenant isolation** is a hard boundary: each organization's data, users, files,
  cache, queues and backups are invisible to the others, even against a bug in the
  application. It requires tenant resolution on every request, tenant-aware
  connections, and a security review per shared resource.

## Options

| Option | Meaning | Fit |
|---|---|---|
| 1. Single organization | One tenant, no tenant column | Current product; recommended now |
| 2. Multiple facilities in one organization | Facility scope inside one tenant | Likely next growth step; cheap |
| 3. Shared SaaS, multiple organizations | True tenant isolation | Deferred; only with a business case |

## Strategies evaluated for option 3

| Concern | Shared database with `tenant_id` | Database per tenant |
|---|---|---|
| Complexity now | Medium: every query scoped, global scopes, policies | High: provisioning, migrations per tenant, connection switching |
| Six module connections | One extra column in each module DB; cross-module integrity must include tenant | Each module connection must be reconfigured per tenant (6× per request/job) |
| Authentication | Tenant resolved from user/domain; users may belong to one tenant | One user database plus per-tenant tenant DBs |
| Authorization | Policies must always include the tenant | Connection itself isolates data |
| Cache/session isolation | Prefix keys per tenant; session carries tenant | Per-tenant cache prefix and session domain |
| Queue/scheduled jobs | Jobs must serialize the tenant and restore it | Jobs need tenant context to pick connections |
| File storage | Tenant prefix in the disk path | Per-tenant disk root or bucket |
| Audit/report isolation | `audits` rows carry tenant; reports filter it | Per-tenant audits DB |
| Backup/restore | One dump, restore everything (or selective by tenant) | Per-tenant dumps (6 DBs × N tenants) |
| Failure blast radius | One bug can leak across tenants | Strong isolation |
| Cost | Low | High: 6 databases per tenant |

For SIGMA's six-connection architecture, **shared database with tenant identifiers**
would be the only affordable first step (one schema set, tenant column everywhere).
Database-per-tenant multiplies the six connections by the number of tenants and needs
runtime reconfiguration of every module connection.

## Package compatibility (verified on Packagist, not installed)

- `stancl/tenancy` (latest 3.x): requires `php ^8.4`, `illuminate/support ^12.0|^13.0`
  → Laravel 13 compatible.
- `spatie/laravel-multitenancy` (latest 4.x): requires `php ^8.3`,
  `illuminate/support ^12.0|^13.0` → Laravel 13 compatible.
- `laravel/reverb` (if used for tenant-aware realtime): `illuminate/* ^12.0|^13.0`.

**Interaction with explicit model connections:** both packages switch the *default*
database connection to the tenant database. Models in this project declare
`protected $connection = 'core' | 'assets' | ...`, so they bypass that switch. Using
either package would require a custom bootstrapper that reconfigures all six module
connections per tenant (or per-tenant schema names) and a spike to prove it with
queues, sessions and storage. Neither package supports this out of the box; that must
be verified before committing to option 3.

## Architectural decision

- Keep option 1 now. Add no `tenant_id` columns and install no tenancy packages.
- If facility separation is requested, implement option 2 with a `facilities` table
  and a `facility_id` scope (plus policies and report filters) - this also reserves
  the vocabulary for a later tenant layer without changing the six connections.
- Revisit option 3 only with a paying multi-organization requirement and a security
  design for tenant context propagation across the six module connections, cache,
  session, queue, storage and backups.

## Consequences

Deferring tenancy keeps the codebase and the database split simple and avoids
premature complexity. The cost is that a future SaaS pivot will touch authentication,
every query and every module connection. The facility-scope design keeps that pivot
possible without committing to it now.
