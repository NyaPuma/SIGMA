# User Guide: Integrated Maintenance Management System

This manual describes the main features available on the platform, organized by the three user profiles.

---

## 1. Operator Profile (Factory Worker)
The focus of this profile is the quick reporting of anomalies and operational failures in the factory.

* **Submit a Breakdown Report:**
    1. Go to the "New Ticket" menu.
    2. Select the Equipment and its respective Room.
    3. Describe the problem in detail (e.g., abnormal noise, sudden stoppage).
    4. **Evidence Upload:** Attach photographs of the breakdown to speed up the initial diagnosis.
* **Consult Tickets:**
    * View the status of your requests (Open, In Progress or Closed) through the "My Tickets" listing.
* **Communication:**
    * Use the comment system within each ticket you have created to clarify doubts or provide updates to the responsible technician.

---

## 2. Maintenance Technician Profile
The focus of this profile is repair efficiency, stock control and workflow updating.

* **Field Opening:**
    * Has the autonomy to immediately open a breakdown ticket on the platform if a mechanical or electrical failure is detected during rounds around the factory.
* **Breakdown Panel and Global Queue:**
    * Consult the list of pending tickets assigned or available for triage, with support for advanced filters by equipment, status or physical location.
* **Start Repair:**
    * When taking over an intervention, click "Start Repair". The status automatically transitions to "In Progress" and locks the route, starting time counting with a server timestamp (`NOW()`).
* **Report Progress & Comments:**
    * Add technical notes and upload photos of replaced components throughout the ticket's life cycle.
* **Budget Request:**
    * If the breakdown requires high-cost components, change the status to "Pending Budget" and attach the respective financial justification for review by Management.
* **Register Consumed Parts (while In Progress):**
    * In the ticket detail page, open the **Parts** section.
    * Search by SKU or name, check the available stock and unit of measure, enter the quantity and confirm. Stock is deducted immediately and the movement is linked to the ticket.
    * If a part was not used, enter the return quantity next to the part. The original entry stays in the history and the returned quantity goes back to stock.
    * The section shows the consumed parts, the recent movements and the total parts cost.
* **Ticket Closure:**
    * Upon completing the physical repair, submit the technical report, the minutes spent and the intervention cost. The parts cost is shown separately and is not typed in again. The system calculates the MTTR and updates the statistical indicators.

---

## 2.1 Preventive maintenance automation

* **Admin:** when you create a maintenance plan with the interval "days", the system computes its next due date. The plan list shows the next due date, an **Overdue** badge when it has passed, and a **History** button with the generated occurrences and their tickets.
* Plans can be measured by the calendar (**days**) or by the equipment meters (**usage hours** / **cycles**). Usage-based plans are scheduled automatically too: without a meter reading they wait for a baseline (shown in the list), and the first reading only establishes that baseline - it never creates retroactive work.
* When the equipment reaches the plan's threshold, one preventive ticket is generated for that threshold, the occurrence is recorded and the next threshold is calculated. If several thresholds were crossed, they are generated one per run (oldest first), never skipped.
* Replacing or resetting a physical meter does not restart the accumulated usage: the thresholds continue from the cumulative value (see the meter section above).
* Every day the scheduler creates the due preventive tickets (open status, scheduled for the original due date, linked to the plan occurrence) and advances the plan. If several intervals were missed, the backlog is drained one occurrence per day.
* **Technician:** generated tickets appear in your normal queue, assigned only if the plan defines a technician. Expected parts on the plan are a reference - register the parts you actually consume in the ticket, as usual.

---

## 2.2 Equipment usage meters (administrator and technician)

* **Where:** equipment detail page (`/ui/equipments/{id}`), **Usage meters** section.
* **What you see:** the latest operating-hours and cycles values, with unit, recording date and who recorded them.
* **Recording a reading:** choose the meter type, enter the new cumulative value (up to two decimals for hours, whole numbers for cycles) and an optional note. Readings can never decrease - a lower value is rejected because a meter reset needs a separate audited process. Equal values are accepted (idle equipment).
* **History:** the readings are listed newest first with the user and notes; the list is paginated (bounded response).
* **Downtime:** on a ticket, the Downtime card lets the assigned technician (or an administrator) register when the equipment actually stopped working and, separately, when service was restored - with the real date and time, not the ticket dates. A ticket cannot be closed or cancelled while its equipment is still down; restore the service first.
* **Reliability:** the Analytics dashboard separates the indicators clearly:
    * **MTTR** - average recorded repair minutes (`minutes_spent`) with the number of observations. It is repair effort, **not** machine downtime.
    * **Resolution lead time** - average elapsed time from opening to closure, including waiting; it is not repair time.
    * **MTBF / MCBF** - estimated operating hours (or cycles) between reported failures, calculated from the cumulative meter snapshots taken when each fault ticket is created. They never mix equipment or units.
    * **Measurement coverage** - how many corrective tickets have a usable reading, how many have none, and how old the source readings were when captured.
    * **Equipment availability** - the **Equipment availability** panel (below the reliability indicators) shows the weighted availability of the whole active equipment portfolio for a selectable date range: the percentage is weighted by planned operating minutes and only counts equipment whose availability could be fully calculated, so the panel also shows how many active items that covers and how the rest breakdown by calculation status (not configured, partially configured, no planned time). The start date is inclusive and the end date is exclusive. This is equipment availability, not platform uptime (the separate platform availability indicator further down the page measures the platform itself). Below the statuses, the panel also lists the **Lowest Availability Equipment**: at most ten equipment items with the lowest fully calculated availability for the same selected date range (lowest percentage first; equipment id breaking ties), each linking to its equipment detail page. Equipment that could not be fully calculated is excluded from the ranking rather than shown with an artificial percentage.
    * "Unavailable" means there is not enough data; it is never displayed as zero.
* **Automatic scheduling:** a plan measured in operating hours or cycles is scheduled from these readings. The first reading only sets the baseline; afterwards a preventive ticket is created automatically whenever the equipment reaches the next threshold (one ticket per threshold, even after downtime).
* **Meter replacement or reset:** when a physical meter is replaced, reset or rolls over, use the **Reset or replace meter** form (administrators and technicians). Enter the new meter's initial value and the reason. The accumulated usage is preserved, so maintenance thresholds do not restart - the new meter simply starts a new generation, shown next to each reading in the history.

---

## 2.3 Operating calendars (administrator; technicians read)

* **Where:** `Operating calendars` in the admin area (`/ui/admin/operating-calendars`), and the **Operating schedule** section of each equipment page.
* **Calendar:** a name, optional description, an IANA timezone and a weekly schedule. Each weekday can have several shifts: `08:00-17:00` is a normal shift, `22:00-06:00` is an overnight shift ending the following local day, and `00:00-00:00` is a deliberate 24-hour shift. No shift means the equipment is planned to be off that day.
* **Exceptions:** a date can be a full closure or a special operating day with one or more intervals and a note. Exceptions override the weekly pattern for that date only.
* **Revisions are immutable:** changing a schedule creates a new revision effective from a date; previous revisions are never rewritten and stay visible in the history.
* **Metadata editing:** an administrator can rename a calendar or change its description from the calendar detail page. This never creates a revision and never changes shifts, exceptions, the timezone or equipment assignments; schedule changes always go through a new revision.
* **Assignment:** an administrator assigns a calendar to equipment from a calendar page or the equipment page, with an effective date. A future-effective assignment closes the previous one the day before it starts; historical assignments are kept.
* **Planned time:** the equipment page previews a date range and shows planned operating minutes, intervals and unconfigured intervals. "Not configured" is different from a configured schedule with zero planned minutes.
* **Availability:** the **Preview** in the **Operating schedule** section of the equipment page also shows availability for the selected range - planned operating minutes minus the recorded downtime periods that fall inside planned operating time, as a percentage of planned operating minutes. The result has four states: **calculated** (a percentage plus the planned, downtime and available minutes), **not configured** (no calendar assignment covers the range), **partially configured** (no percentage is calculated; the known planned/downtime minutes and the unconfigured periods are shown instead), and **no planned time** (the range is fully configured but has zero planned minutes, so there is no percentage).

---

## 3. Administrator Profile (Operations Director)
The focus of this profile is access management, intelligent dispatching, analytical control and strategic decision-making.

* **User and Security Management (Exclusive):**
    * Holds absolute control over the company's credentials and human resources. Public self-registration is disabled; the creation of new accounts and the assignment of profiles (*Roles*) is carried out exclusively through the restricted Backoffice menu.
* **AI-Assisted Dispatch:**
    * When triaging an incident, the Administrator is supported by the Artificial Intelligence assistant (`AIService`). The engine processes free text (NLP), categorizes the failure and suggests the ideal technician based on skills and current workload volume, allowing official allocation with just 1 click.
* **Inventory and Asset Management:**
    * Full backoffice control to manage (Create, Edit, Deactivate or apply Soft Delete) the tree of rooms, pavilions, brands and factory equipment.
* **Budget Management:**
    * Reviews the financial requisitions submitted by technicians for complex repairs, holding the power to approve or reject budgets.
* **Preventive Maintenance:**
    * Proactively schedules periodic interventions on equipment before a failure occurs, injecting planned work orders directly into the technician's calendar.
* **Analytical Dashboard and Audit:**
    * Monitors KPI charts in real time (MTTR, costs and team performance) updated via WebSockets and consults immutable audit logs to track any change made to the system.

---

## Usage Tips
* **Real-Time Notifications:** The system alerts you instantly on screen (via Laravel Echo) whenever a ticket changes status or receives a comment.
* **Advanced Search:** In any listing, use the search bar combined with filters to quickly isolate records by ID, serial number, priority or date range.
