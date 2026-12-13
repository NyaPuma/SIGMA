# Cross-module transactions

The application is a modular monolith split across six connections (`core`,
`assets`, `maintenance`, `inventory`, `platform`, `infrastructure`). A business
transaction must run on the connection of the module it writes, and a write
that belongs to another module must only happen after that transaction
commits.

## Usage-based preventive scheduling

`ResetEquipmentMeterAction` writes the meter generation, the baseline reading and the lifecycle event inside one `assets` transaction; its audit row goes to `platform` after commit.

`UsageBasedPreventiveMaintenanceScheduler` reads the latest `equipment_meter_readings` row from `assets` and performs all writes (plan threshold, meter occurrence, ticket) inside one `maintenance` transaction - no distributed transaction. Audit and notification writes to `platform` keep their after-commit behaviour.

## Deferred platform writes

`audits` and `notifications` live on `platform`, while the rows they describe
live on the business modules. Both writers now defer their work:

- `app/Traits/Auditable.php::createAudit()` builds the scalar payload and calls
  `DB::connection('platform')->afterCommit(fn () => Audit::create($payload))`.
- `app/Services/NotificationCreatorService.php` does the same through the
  `Notification` model's connection for `createForUser()` and the bulk insert
  in `createForAdminsMany()`.

`afterCommit` runs the callback immediately when no transaction is open, and
the testing `DatabaseTransactionsManager` skips the `RefreshDatabase` wrapper
transactions, so existing assertions still see the rows. Inside a real
transaction the callback is attached to the transaction record and is
discarded on rollback.

## Transaction inventory

`rg -n "DB::transaction|->transaction\(" app` returns 65 matches: 31 executable
call sites and 34 prose mentions in the `app/**/README.md` files. Only the
executable sites are classified below.

21 of the 31 write more than one module. Every such site writes one business
module plus `platform` (audit rows and, for ticket flows, notifications). No
transaction writes two business modules. The `platform` writes are the ones
deferred above.

### Owner: maintenance

| Site | Cross-module write | Notes |
| --- | --- | --- |
| `app/Actions/CreateTicketAction.php:22` | platform | ticket audit; created-ticket notification |
| `app/Actions/CreatePublicTicketAction.php:30` | platform | ticket audit; created-ticket notification |
| `app/Actions/CreatePreventiveTicketAction.php:31` | platform | ticket audit; created-ticket notification |
| `app/Actions/ScheduleMaintenanceAction.php:30` | platform | ticket audit; created-ticket notification |
| `app/Actions/ScheduleTicketAction.php:27` | platform | ticket audit |
| `app/Actions/SubmitBudgetAction.php:23` | platform | ticket audit |
| `app/Actions/ApproveBudgetAction.php:32` | platform | ticket audit; the decision notification already runs after the transaction |
| `app/Domain/Ticket/Actions/StartTicketAction.php:24` | platform | ticket audit; status notification |
| `app/Domain/Ticket/Actions/ReopenTicketAction.php:23` | platform | ticket audit; status notification |
| `app/Domain/Ticket/Actions/CloseTicketAction.php:27` | platform | ticket audit; status notification |
| `app/Domain/Ticket/Actions/CancelTicketAction.php:26` | platform | ticket audit; status notification |
| `app/Services/TicketWorkflowService.php:57` | platform | nested wrapper around `CloseTicketAction` |
| `app/Http/Controllers/TicketBudgetController.php:71` | platform | ticket audit; budget notifications are written inside the transaction |
| `app/Console/Commands/SimulateTelemetry.php:143` | platform | ticket audit; created-ticket notification |

### Owner: inventory

| Site | Cross-module write | Notes |
| --- | --- | --- |
| `app/Services/StockMovementService.php:44` | platform | part audit |
| `app/Actions/CreatePartAction.php:21` | platform | part audit; nests `StockMovementService::record()` |
| `app/Actions/UpdatePartAction.php:15` | platform | part audit |

### Owner: assets

| Site | Cross-module write | Notes |
| --- | --- | --- |
| `app/Actions/CreateRoomAction.php:13` | platform | room audit |
| `app/Actions/UpdateRoomAction.php:13` | platform | room audit |
| `app/Actions/CreateEquipmentAction.php:13` | platform | equipment audit |
| `app/Actions/UpdateEquipmentAction.php:13` | platform | equipment audit |

### Single-module transactions

These write one module only and need no cross-module handling:

- `core`: `app/Actions/CreateUserAction.php:19`,
  `app/Actions/UpdateUserAction.php:13`
- `inventory`: `app/Actions/CreateSupplierAction.php:15`,
  `app/Actions/UpdateSupplierAction.php:15`,
  `app/Actions/TaxRateActions.php:14`,
  `app/Actions/TaxRateActions.php:32`,
  `app/Actions/PartCategoryActions.php:14`,
  `app/Actions/PartCategoryActions.php:24`
- `maintenance`: `app/Actions/MaintenancePlanActions.php:27`,
  `app/Actions/MaintenancePlanActions.php:55`

## Nested transactions

Every transaction above opens on the module connection that owns its writes
(`DB::connection('<module>')->transaction(...)`). Nested pairs
(`TicketWorkflowService` -> `CloseTicketAction` on `maintenance`,
`CreatePartAction` -> `StockMovementService` on `inventory`) therefore run on
the same connection, and Laravel turns the inner transaction into a savepoint
of the outer one instead of a second, independent transaction.

The pivot between `MaintenancePlan` (`maintenance`) and `Part` (`inventory`) is
no longer an Eloquent `belongsToMany`: `MaintenancePlan::loadParts()` reads
`maintenance_plan_part` on the maintenance connection and loads the parts from
inventory, and `MaintenancePlanActions::syncParts()` writes the pivot directly
on the maintenance connection.
