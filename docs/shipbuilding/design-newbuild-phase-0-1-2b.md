# Shipbuilding extension — design for newbuilding (Phases 0–5)

Status: **draft for review** · Scope: newbuilding first, repair later · Applies to small and large vessels

> The file name still says "phase-0-1-2b" because other notes link to it; the
> document now covers Phases 0 to 5.

This document specifies how OpenMES is adapted to ship construction:

- **Phase 0 — platform readiness**: paginated lists for large tables, the shipbuilding module skeleton, and the workforce foundation (trades and qualifications).
- **Phase 1 — shared core**: projects, vessels, milestones, docks and other facilities, work packages with dependencies and man-hour progress. Used by newbuilding now and by repair later.
- **Phase 2B — newbuild product structure**: configurable hull breakdown (blocks), parts, steel traceability, nesting and remnants, erection sequence, drawing change impact.
- **Phase 3 — welding and quality**: WPS/PQR, welder qualifications, weld joints and weld records, NDT, dimensional control, inspection and test plans with class and owner witness points.
- **Phase 4 — outfitting and installation**: zones, systems, equipment, pipe spools and cables, quantity-based installation progress.
- **Phase 5 — commissioning and delivery**: test procedures and records, punch lists, system completion, sea trials, delivery dossier.

Still out of scope: permits to work, subcontractor portal, repair specifics, CAD/ERP adapters and offline tablets. The model leaves room for them.

### Requirement coverage

| Functional area | Already in OpenMES core | Added by |
|---|---|---|
| Project management | customers, work orders, scheduling | Phase 1 |
| Engineering integration | engineering documents with revision and release lifecycle, product revisions, BOM | Phase 2B (parts, drawing register, change impact) |
| Material management | material lots with quarantine and hold, warehouses, stock documents, incoming inspection, traceability page | Phase 2B (steel), Phase 4 (equipment, spools) |
| Production planning | scheduler, line capacity, shifts | Phase 1 (work packages, critical path, facilities, trade loading) |
| Fabrication | routings, steps, operator screens, step output values, tools | Phase 2B (nesting, cutting station, forming) |
| Block assembly | — | Phase 2B (hull tree, erection sequence) |
| Welding management | — | Phase 0 (qualifications), Phase 3 |
| Quality management | issues with disposition and corrective actions, NCR report, in-process quality checks, incoming inspection plans, tool calibration | Phase 3 (NDT, dimensional control, ITP) |
| Installation | — | Phase 4 |
| Progress tracking | labor hours per work order (`employee_activities`) | Phase 1 (EV/PV/AC), Phase 4 (quantity progress) |
| Commissioning | — | Phase 5 |

---

## 1. Design principles

1. **Reuse the execution layer, add a project layer above it.** A shipbuilding *work package* is executed as an ordinary `WorkOrder` (steps, operator screens, labor booking, issues, change control, scheduling). Shipbuilding attributes live in a 1:1 extension table, so the meaning of existing `work_orders` columns does not change.
2. **Fork-friendly layout.** All new code sits in its own namespace and folders, and new tables use the `sb_` prefix, so upstream merges rarely touch it and future upstream tables (e.g. a generic `projects`) cannot collide:
   - `backend/app/Shipbuilding/{Models,Services,Http/Controllers,Http/Requests,Importers,Policies}`
   - `backend/database/migrations/shipbuilding/` (loaded by a `ShipbuildingServiceProvider`)
   - `backend/routes/shipbuilding.php` (registered by the same provider)
   - `backend/resources/js/Pages/shipbuilding/...`
3. **Additive migrations only.** Changes to existing tables are limited to new nullable columns. No renames, no type changes (CLAUDE.md hard rule 4).
4. **Follow the house conventions** (CLAUDE.md):
   - every tenant-owned model uses `HasTenant` and has `tenant_id`;
   - every deletable entity uses `SoftDeletesWithAudit`, is registered in `SoftDeleteRegistry::MODELS`, and every unique index is partial (`WHERE deleted_at IS NULL`);
   - validation in Form Requests only; no raw SQL with user input;
   - new pages are React/Inertia, built on `ResourceTable` / `ResourceForm` where they fit;
   - every UI string goes into both `lang/en.json` and `lang/pl.json`;
   - tests for every endpoint: happy path, 422, guest, wrong role, domain edge cases.
5. **Big tables are never live-synced.** Anything that can reach thousands of rows per hull (parts, nests, hull units, work packages) is served by paginated, filtered server queries. Live sync (`ShapeRegistry`) is kept for small dictionaries.
6. **Size-neutral.** Nothing assumes a fixed number of breakdown levels or a fixed schedule granularity, so a 20 m tug and a 300 m bulk carrier use the same model.

---

## 2. Phase 0 — platform readiness

### 2.1 Large lists: paginated server-side queries

**Problem.** `GET /api/collections/{name}` returns the whole table (`CollectionController::index` → `$query->get()`, no limit). `work_orders_all`, `material_lots` and `issues_all` include all history. One large hull produces thousands of work packages (= work orders), tens of thousands of parts and many material lots, which would turn every list page into a multi-megabyte download.

**Change.**

| Item | Change |
|---|---|
| Shipbuilding lists | Never registered in `ShapeRegistry`. Served as JSON pages by `App\Support\ServerTable\ServerTableQuery` (offset pages with a total, because the table's pager shows page numbers) with search, multi-column sort and the filter-row shapes applied in SQL through a per-endpoint column allowlist. |
| `work_orders_all` | Keep for non-project orders; add a server-side filtered list for project work packages. Evaluate adding `where` to the shape to exclude `sb_work_packages` rows, so the generic admin list stays small. |
| `material_lots` | Same treatment once steel lots grow: paginated list for lots with steel details. |
| Shared list component | **Built in Phase 0b:** `ResourceTable` takes an `endpoint` prop instead of `shape`; the same column, filter, action and selection API, but the browser holds one page (`lib/useServerRows.js`). `DataTable` gained a `server` mode (`{ rowCount, onStateChange }`) using TanStack's manual paging, sorting and filtering. Client-side lists are unchanged. |
| Live updates for large lists | Optional: subscribe to a per-project channel that only signals "page is stale", and refetch the current page. |

### 2.2 Offline capture — decision needed

The web app is online-only. Steel blocks and tanks block Wi-Fi and LTE. Phase 1 and 2B work only with **fixed kiosks or tablets at block entrances and shop stations**. Real offline capture (queue writes on the tablet, sync on reconnect) is evaluated separately, with the existing React Native app in `mobile/` as the candidate.

### 2.3 Workforce foundation: trades and qualifications

Skills, personnel classes, crews and certifications are **not in this copy of the code**. Upstream ships them as an optional module: `workers.crew_id` and `workers.personnel_class_id` exist, but migration `2026_09_12_140000_decouple_org_and_workforce_lookups` dropped their foreign keys, and `Worker` deliberately declares no relation to them.

**Decision:** the shipyard builds only what it needs, in its own namespace, so it never collides with the upstream module if that is installed later (`crews`, `skills` stay free):

**`sb_trades`** — welder, fitter, pipe fitter, electrician, painter, rigger, crane operator, NDT inspector, …

| Column | Type | Notes |
|---|---|---|
| `code`, `name` | string | `code` partial unique |
| `is_active` | bool | |

**`sb_worker_profiles`** — 1:1 shipyard extension of `workers`

| Column | Type | Notes |
|---|---|---|
| `worker_id` | FK `workers`, partial unique | |
| `trade_id` | FK `sb_trades` nullable | primary trade, used by trade loading (Phase 1) |
| `contractor_company_id` | FK `companies` nullable | subcontractor personnel |
| `badge_no` | string nullable | yard ID card, scanned at kiosks |

This replaces the earlier plan to add `workers.contractor_company_id` to the core table.

**`sb_qualification_types`** — what can be certified

| Column | Type | Notes |
|---|---|---|
| `code`, `name` | string | `code` partial unique, e.g. `WELDER`, `NDT_UT2`, `RIGGER`, `CRANE_OP`, `CONFINED_SPACE`, `FIRE_WATCH` |
| `category` | enum `welding`, `ndt`, `lifting`, `safety`, `other` | Phase 3 adds a scope table for `welding` |
| `default_validity_months` | int nullable | pre-fills `expires_at` |
| `warning_days` | int | default 30; "expiring soon" threshold |
| `requires_document` | bool | certificate scan required before the qualification counts as valid |

**`sb_worker_qualifications`**

| Column | Type | Notes |
|---|---|---|
| `worker_id` | FK `workers` | |
| `qualification_type_id` | FK | |
| `certificate_no` | string nullable | |
| `issued_by` | string nullable | class society, training centre |
| `issued_at` | date | |
| `expires_at` | date nullable | null = does not expire |
| `notes` | text nullable | |

Status is derived, never stored: `expired` (before today), `missing_document` (type requires a scan, none attached), `expiring` (within the type's `warning_days`), otherwise `valid` — checked in that order. `WorkerQualification::status()` answers it in PHP and `scopeWhereStatus()` in SQL (one date range per type, no driver-specific date arithmetic); a test asserts the two agree on every edge case. The certificate scan is an `Attachment`, referenced from `sb_worker_qualifications.certificate_attachment_id` so "missing document" is a NULL check; uploading a new scan soft-deletes the previous one.

Pages (**built in Phase 0c**): **Trades** and **Qualification types** (small dictionaries delivered as props), **Workforce** (server-paginated workers with trade, subcontractor, badge and qualification counts per status; profile edited in a drawer), **Qualifications** (server-paginated; filters: worker, trade, type, status, scan on file, dates; certificate upload and download; `?worker=<id>` deep link from the workforce list).

Follow-up, not in 0c: an expiry alert on the admin dashboard. Until then the status filter on **Qualifications** ("Expiring", "Expired") is the review list.

### 2.4 Shipbuilding module skeleton

- `App\Shipbuilding\ShipbuildingServiceProvider` (registered in `bootstrap/providers.php`) loads `database/migrations/shipbuilding/`, `routes/shipbuilding.php`, and registers the `shipbuilding` tab in `TabRegistry` and the admin menu group **Shipbuilding**.
- `/admin/shipbuilding` landing page: links to every shipbuilding page the user's tabs allow.
- Menu: a **Shipbuilding** group in `resources/js/layouts/adminNav.js` (tab-gated), the one core frontend file the area touches.
- **Optional module, off by default.** `shipbuilding` is also registered as an optional module (`modules.optional` filter) with `'default' => false`, a flag `ModuleRegistry` gained for industry-specific areas: with no saved selection every core module stays on, but Shipbuilding stays off. While it is off the menu group is hidden and every `/admin/shipbuilding` route answers 404. It is switched on in **Settings → Modules**, or by installing the **Commercial shipyard** example company (`modules` key in `DemoDatasetRegistry`); installing another example company switches it off again. An upgrade migration keeps it on for installations that had already loaded the shipyard.
- Permissions: Admin gets `tab:shipbuilding` (seeder, plus an upgrade migration for existing databases); supervisors get it like any other admin tab, granted in **Settings → Access**; operators never see the admin area (job card extensions only).

### 2.5 Fork policy

- Branch: a long-lived `shipbuilding` branch, rebased or merged from upstream `develop` on a fixed cadence.
- Generic improvements (server-paginated `ResourceTable`, work-order dependencies) should be offered upstream to reduce the fork's size.
- `docs/isa95.md` describes `Site`, `Area`, `Skill`, `PersonnelClass` models that do not exist in this copy; correct it or note the module dependency.

---

## 3. Phase 1 — shared core

### 3.1 Entity overview

```mermaid
erDiagram
    sb_vessel_types ||--o{ sb_vessels : classifies
    companies ||--o{ sb_vessels : "owns (owner)"
    sb_vessels ||--o{ sb_projects : "built or repaired in"
    customers ||--o{ sb_projects : orders
    sb_projects ||--o{ sb_milestones : has
    sb_projects ||--o{ sb_work_packages : contains
    work_orders ||--|| sb_work_packages : "executes"
    sb_work_packages ||--o{ sb_wp_dependencies : "predecessor of"
    companies ||--o{ sb_work_packages : "subcontracted to"
    sb_facilities ||--o{ sb_facility_reservations : booked
    sb_projects ||--o{ sb_facility_reservations : books
    work_orders ||--o{ employee_activities : "hours booked on"
    sb_projects ||--o{ sb_progress_snapshots : "weekly progress"
```

### 3.2 Tables

Common columns not repeated below: `id`, `tenant_id`, `custom_fields` (where admins should be able to extend), `created_at`, `updated_at`, `deleted_at`, `deleted_by_id`.

**`sb_vessel_types`** — dictionary (bulk carrier, tanker, container ship, ferry, tug, fishing vessel, yacht, offshore, …)

| Column | Type | Notes |
|---|---|---|
| `code` | string(50) | partial unique |
| `name` | string | |
| `is_active` | bool | |

**`sb_vessels`** — vessel registry, independent of projects (a repaired ship returns many times)

| Column | Type | Notes |
|---|---|---|
| `name` | string | may be empty until named |
| `hull_no` | string(50) nullable | yard hull number, partial unique |
| `imo_no` | string(7) nullable | partial unique; validated with the IMO check digit |
| `vessel_type_id` | FK `sb_vessel_types` | |
| `owner_company_id` | FK `companies` nullable | ship owner |
| `class_society` | string nullable | DNV, ABS, LR, BV, ClassNK, KR, … (dictionary in Phase 3) |
| `class_notation` | string nullable | |
| `flag` | string(2) nullable | ISO 3166 country code |
| `loa_m`, `beam_m`, `depth_m`, `design_draft_m` | decimal(8,2) nullable | used for dock fit checks |
| `lightship_t`, `dwt_t` | decimal(12,2) nullable | |
| `gt` | integer nullable | |
| `built_by_us` | bool | |
| `delivered_at` | date nullable | |

**`sb_projects`** — a newbuild, repair or conversion contract

| Column | Type | Notes |
|---|---|---|
| `code` | string(50) | partial unique, e.g. `NB-1042` |
| `name` | string | |
| `type` | enum `newbuild` / `repair` / `conversion` | drives which pages and tabs show |
| `vessel_id` | FK `sb_vessels` | |
| `customer_id` | FK `customers` nullable | contracting party |
| `series_code` | string nullable | groups sister ships |
| `status` | enum `planning` / `active` / `on_hold` / `completed` / `cancelled` | |
| `contract_signed_at` | date nullable | |
| `planned_start_date`, `planned_end_date` | date | |
| `budget_hours` | decimal(12,1) nullable | total man-hour budget |
| `project_manager_id` | FK `users` nullable | |
| `notes` | text nullable | |

**`sb_milestones`**

| Column | Type | Notes |
|---|---|---|
| `project_id` | FK | cascade on soft delete |
| `type` | enum `contract`, `steel_cutting`, `keel_laying`, `launching`, `sea_trials`, `delivery`, `custom` | |
| `name` | string | defaults from type |
| `planned_date`, `forecast_date`, `actual_date` | date nullable | |
| `is_contractual` | bool | contractual milestones show penalty risk on the dashboard |
| `sort_order` | int | |

**`sb_facilities`** — docks, berths, slipways, quays, assembly areas, cranes, shiplifts

| Column | Type | Notes |
|---|---|---|
| `code`, `name` | string | `code` partial unique |
| `kind` | enum `dry_dock`, `floating_dock`, `slipway`, `building_berth`, `quay`, `assembly_area`, `crane`, `shiplift` | |
| `max_length_m`, `max_beam_m`, `max_draft_m` | decimal nullable | vessel fit |
| `lift_capacity_t` | decimal nullable | cranes, shiplifts, floating docks |
| `floor_area_m2` | decimal nullable | assembly areas (shared capacity) |
| `line_id` | FK `lines` nullable | ties a shop area to an existing production line |
| `is_active` | bool | |

**`sb_facility_reservations`**

| Column | Type | Notes |
|---|---|---|
| `facility_id` | FK | |
| `project_id` | FK | |
| `hull_unit_id` | FK nullable | Phase 2B: reserve area or crane for one block |
| `starts_at`, `ends_at` | datetime | |
| `status` | enum `tentative` / `confirmed` / `released` | |
| `area_m2` | decimal nullable | share of an assembly area |
| `purpose`, `notes` | string / text | |

Rules (Form Request + service):
- docks, berths, slipways, quays: the vessel must fit (`loa ≤ max_length`, `beam ≤ max_beam`, `draft ≤ max_draft`), and confirmed reservations may not overlap;
- assembly areas: overlapping reservations are allowed while the summed `area_m2` stays within `floor_area_m2`;
- cranes and shiplifts: a lift of a hull unit is rejected if its gross weight exceeds `lift_capacity_t`.

**`sb_work_packages`** — 1:1 extension of `work_orders`

| Column | Type | Notes |
|---|---|---|
| `work_order_id` | FK `work_orders`, unique | the executable order; holds status, planned dates, line, steps |
| `project_id` | FK `sb_projects` | |
| `hull_unit_id` | FK nullable | filled from Phase 2B |
| `stage` | enum `fabrication`, `sub_assembly`, `block_assembly`, `pre_outfitting`, `erection`, `outfitting`, `painting`, `testing`, `other` | |
| `discipline` | enum `hull`, `machinery`, `piping`, `electrical`, `hvac`, `accommodation`, `painting`, `other` | |
| `contractor_company_id` | FK `companies` nullable | subcontracted package (portal comes later) |
| `budget_hours` | decimal(10,1) | |
| `steel_weight_t` | decimal(10,3) nullable | for tonnes-based KPIs |
| `progress_method` | enum `steps` / `manual` / `milestone` | how `progress_pct` is derived |
| `progress_pct` | decimal(5,2) | 0–100 |
| `actual_start_at`, `actual_finish_at` | datetime nullable | |

The work order's `planned_qty` is `1` for a package; `planned_start_at` / `planned_end_at` stay the planned dates, so the existing scheduler and planner keep working. Creating a package creates its work order in one transaction (service `WorkPackageService`).

**`sb_wp_dependencies`**

| Column | Type | Notes |
|---|---|---|
| `predecessor_id`, `successor_id` | FK `sb_work_packages` | unique pair; same project only |
| `type` | enum `FS` / `SS` / `FF` / `SF` | finish-to-start is the default |
| `lag_days` | decimal(6,1) | may be negative (lead) |

Cycles are rejected on save (graph check in the service).

**`sb_progress_snapshots`** — weekly, written by a scheduled command, so S-curves stay fast and history does not change when budgets are revised

| Column | Type | Notes |
|---|---|---|
| `project_id` | FK | |
| `week_start` | date | unique with `project_id` |
| `planned_hours` (PV), `earned_hours` (EV), `actual_hours` (AC) | decimal | cumulative |
| `steel_erected_t` | decimal | Phase 2B |

Subcontractor personnel are marked by `sb_worker_profiles.contractor_company_id` (Phase 0), so Phase 1 changes no core table.

**Additions to the tables above** (agreed in the gap review):

| Table | Column | Notes |
|---|---|---|
| `sb_projects` | `contract_value` decimal(16,2) nullable, `currency` string(3) | currency from `CurrencyRegistry` |
| `sb_milestones` | `payment_pct` decimal(5,2) nullable, `invoiced_at` date nullable | payment milestones; the sum per project may not exceed 100 |
| `sb_work_packages` | `progress_method` gains `quantity`; `quantity_unit` (`t`, `m`, `pcs`, `m2`), `planned_quantity`, `done_quantity` decimal nullable | physical progress: metres welded, cable pulled, spools installed |
| `sb_work_packages` | `zone_id`, `system_id` FK nullable | filled from Phase 4 |

**`sb_work_package_trade_hours`** — budget split by trade

| Column | Type | Notes |
|---|---|---|
| `work_package_id` | FK | cascade on soft delete |
| `trade_id` | FK `sb_trades` | unique with `work_package_id` |
| `budget_hours` | decimal(10,1) | the sum may differ from the package budget; the page shows the gap |

### 3.3 Calculations

| Figure | Source |
|---|---|
| Actual hours per package | sum of `employee_activities` durations where `work_order_id` = the package's work order |
| Progress (`steps` method) | completed step durations ÷ total estimated step durations of the work order's batch |
| Earned hours | `budget_hours × progress_pct / 100` |
| Planned hours at a date | `budget_hours` spread linearly over planned start–end (configurable curve later) |
| SPI / CPI | `EV / PV`, `EV / AC` per project and per stage |
| Critical path | forward and backward pass over `sb_wp_dependencies` in calendar days (service `CriticalPathService`); packages with zero float are flagged |
| Progress (`quantity` method) | `done_quantity ÷ planned_quantity`, capped at 100 % |
| Trade demand per week | each package's trade hours spread over its planned dates |
| Trade capacity per week | active workers with that trade × shift hours in the week (absences are ignored until a workforce absence model exists) |

### 3.4 Pages and routes (Phase 1)

All admin pages under `/admin/shipbuilding/...`, gated by a new `TabRegistry` tab `shipbuilding` (and `shipbuilding_planning` for the planners if it needs separate access).

| Page | Route | Notes |
|---|---|---|
| Vessel types | `/admin/shipbuilding/vessel-types` | `ResourceTable` + `ResourceForm`, live-synced (small) |
| Vessels | `/admin/shipbuilding/vessels` | list + detail with project history |
| Projects | `/admin/shipbuilding/projects` | list (status, type, dates, progress %) |
| Project detail | `/admin/shipbuilding/projects/{project}` | tabs: Overview, Milestones, Work packages, Facilities, Progress |
| Project dashboard (Overview tab) | — | milestones with slip vs plan, S-curve (PV/EV/AC), SPI/CPI, hours by stage, open issues |
| Work packages | `/admin/shipbuilding/projects/{project}/work-packages` | server-paginated; filters by stage, discipline, status, contractor, hull unit; bulk import |
| Work package detail | `/admin/shipbuilding/work-packages/{package}` | attributes, dependencies, hours booked, link to the work order |
| Project Gantt | `/admin/shipbuilding/projects/{project}/gantt` | packages, dependencies, milestones, critical path; day/week/month zoom |
| Facilities | `/admin/shipbuilding/facilities` | dictionary with dimensions and capacities |
| Facility planner | `/admin/shipbuilding/facility-planner` | timeline per facility; fit and capacity warnings |
| Trade loading | `/admin/shipbuilding/resource-loading` | weekly demand vs capacity per trade, for one project or the whole yard; overloaded weeks highlighted |
| Operator job card | existing operator work order page | extended through the `display.operator.work_order.sections` hook: project, block, drawings, budget vs booked hours |

**Built in Phase 1a:** vessel types, vessels (server-paginated register with IMO check-digit validation; delete refused while projects reference the vessel), projects (server-paginated list, `?vessel=` deep link) and the project page with its milestones (slip in days against actual, else forecast; payment shares capped at 100 % per project; "Add standard milestones" creates the six newbuild milestones). The Gantt, work packages, facilities and progress tabs follow in Phases 1b–1d. `Project::milestones()` is deliberately unordered — PostgreSQL rejects an `ORDER BY` next to the aggregates run over it — and lists order it where they load it.

**Built in Phase 1b:**

- `WorkPackageService` creates the package and its work order together (`WorkOrderService::createWorkOrder`, quantity 1, the routing chosen as product type). Planned dates are whole days: the work order runs from the start of the first day to the end of the last, so a one-day package still ends after it starts. Line and routing are fixed once the order has started. Deleting is refused once work has started (cancel the work order instead); otherwise the package, its work order and its links are soft-deleted.
- Progress: `manual` stores the typed value, `quantity` derives done ÷ planned (capped at 100 %), `steps` and `milestone` wait for Phase 1d.
- `CriticalPathService`: durations from the planned dates; a package with no predecessors is anchored on its own planned start, every other one as early as its FS/SS/FF/SF links and lags allow; backward pass from the latest early finish; float = LS − ES, critical at zero. `conflict_days` flags a planned start that its own links contradict. Packages without dates are listed as `unscheduled`; a loop (only possible through data edited outside the app) is reported, not computed.
- Pages: project tabs (Overview, Work packages, Gantt) in `components/shipbuilding/ProjectHeader.jsx`; the package list is server-paginated with float, booked hours (from `employee_activities`) and a critical filter; the package page shows the critical-path dates and both sides of its links. The Gantt is drawn with positioned elements and an SVG overlay for the arrows — no chart dependency.
- Job card: a `display.operator.work_order.sections` listener renders a card (project, vessel, stage, discipline, booked of budgeted hours, "over budget") on the operator's work order screen when that order is a work package.

**Built in Phase 1c:**

- `sb_facilities` and `sb_facility_reservations` as specified, plus `load_t` on a booking (the heaviest lift) until hull units exist in Phase 2B; booking dates are whole days.
- `FacilityBookingService` holds the rules. Hard (refused): vessel fit for docks, berths, slipways, quays and shiplifts — a limit or dimension not recorded is not checked; load against capacity for cranes, shiplifts and floating docks — a shiplift with no load stated lifts the vessel's lightship; and, for a **confirmed** booking, no overlap with another confirmed booking of a vessel facility and the peak floor area of an assembly hall within its capacity. Tentative bookings may clash; `warnings()` reports clashes and over-capacity among all non-released bookings for the planner.
- Facility planner: one row per facility, overlapping bookings stacked into lanes, confirmed solid, tentative light, warnings outlined; window of 8–52 weeks with earlier/later/today; `?project=` highlights one project (linked from the project tabs).
- Deleting a facility is refused while bookings are ahead; projects and facilities take their bookings into the trash.

**Built in Phase 1d:**

- `ProgressService`: progress per method — steps by estimated minutes of done or skipped steps (by count when no step has an estimate; 100 % for a finished order without steps), milestone 0 / 50 / 100 by work-order status; PV linear over the planned dates; AC from `employee_activities` ended by the date; SPI and CPI; hours by stage. `refresh()` stores derived progress on steps- and milestone-measured packages.
- `sb_progress_snapshots`, one row per project and week (Monday), overwritten within the week — not user-deletable history. `shipbuilding:snapshot-progress` (registered and scheduled by the provider, Mondays 05:30; open projects only; nothing while the module is off). The curve takes PV from the current plan for every week and EV/AC from snapshots for past weeks, live for the current one.
- Dashboard on the project overview: KPI tiles (SPI/CPI below 0.95 or above 1.05 stated in words with ▼/▲, not colour alone), the S-curve (hand-drawn SVG, palette slots 1–3 validated light and dark, planned dashed, direct end labels, crosshair tooltip, table toggle), hours by stage.
- `sb_work_package_trade_hours` (soft-deleting, one line per trade per package) edited on the package page; `TradeLoadingService` spreads each line evenly over the package's planned days and compares weekly demand with active workers of the trade × hours per worker per week (default 40, adjustable on the page). Absences are not modelled in this copy, so capacity is full headcount.

### 3.5 Imports

Register importers through the existing `import.entities` filter (`AbstractEntityImporter`), so they appear under **Admin → Import** with mapping profiles and sample files — only while the Shipbuilding module is on:

- vessels — **built (1a)**: identified by hull number or IMO number; vessel type and owner matched by code or name
- projects — **built (1a)**: identified by code; vessel matched by hull number, IMO number or name; customer by code or name
- milestones — **built (1a)**: standard milestones matched by project and type, custom ones by project and name; the 100 % payment cap applies
- work packages (with optional predecessor code column) — Phase 1b

The three share `App\Shipbuilding\Importers\ShipbuildingImporter`: each row is validated with the form rules, then inserted, updated or skipped per the chosen strategy in its own transaction, and an unmapped column never blanks a stored value.

### 3.6 Permissions

- Admin: everything.
- Supervisor: read all; edit work packages, progress, reservations.
- Operator: no shipbuilding admin pages; sees the job card extension only.
- A dedicated "Planner" role is proposed for later, once the role model is settled with the yard.

---

## 4. Phase 2B — newbuild product structure

### 4.1 Entity overview

```mermaid
erDiagram
    sb_projects ||--o{ sb_hull_units : "breaks down into"
    sb_unit_levels ||--o{ sb_hull_units : "level of"
    sb_hull_units ||--o{ sb_hull_units : "parent of"
    sb_hull_units ||--o{ sb_parts : contains
    sb_hull_units ||--o{ sb_work_packages : "worked on by"
    materials ||--|| sb_steel_specs : "steel spec"
    material_lots ||--|| sb_steel_lot_details : "heat and certificate"
    sb_nests ||--o{ sb_nest_parts : places
    sb_parts ||--o{ sb_nest_parts : "nested in"
    material_lots ||--o{ sb_nests : "cut from plate"
    sb_nests ||--o{ sb_remnants : leaves
```

### 4.2 Tables

**`sb_unit_levels`** — admin-defined breakdown levels, so small and large vessels share one model

| Column | Type | Notes |
|---|---|---|
| `code`, `name` | string | e.g. `HULL`, `GRAND_BLOCK`, `BLOCK`, `SUB_BLOCK`, `PANEL`, `MODULE` |
| `depth` | int | display order; not enforced on the tree, so levels can be skipped |
| `is_erection_unit` | bool | units at this level are lifted into the dock or berth |

**`sb_hull_units`** — the hull breakdown tree

| Column | Type | Notes |
|---|---|---|
| `project_id` | FK | |
| `parent_id` | FK self, nullable | root = the hull |
| `level_id` | FK `sb_unit_levels` | |
| `code` | string(50) | e.g. `B210`, partial unique per project |
| `name` | string nullable | |
| `path` | string | materialised path (`/1/5/22/`) for fast subtree queries and roll-ups |
| `frame_from`, `frame_to` | string nullable | location along the hull |
| `deck` | string nullable | |
| `side` | enum `P` / `S` / `C` nullable | port, starboard, centre |
| `net_weight_t`, `gross_weight_t` | decimal(10,3) nullable | gross includes outfitting and lifting gear |
| `cog_x_m`, `cog_y_m`, `cog_z_m` | decimal nullable | centre of gravity, for lifting plans |
| `status` | enum `planned`, `in_fabrication`, `assembled`, `outfitted`, `painted`, `erected` | |
| `erected_at` | datetime nullable | drives "tonnes erected" |

Parent and child must belong to the same project. Moving a unit rewrites `path` for its subtree in one transaction. Weight roll-ups (sum of parts, sum of children) are computed by `HullUnitService` and shown next to the entered weight, so discrepancies stand out.

**`sb_parts`** — fabricated parts (large table: paginated, never synced)

| Column | Type | Notes |
|---|---|---|
| `project_id` | FK | |
| `hull_unit_id` | FK | lowest unit the part is assembled into |
| `part_no` | string(80) | partial unique per project |
| `drawing_no`, `drawing_revision` | string nullable | |
| `part_type` | enum `plate`, `profile`, `bracket`, `pipe`, `other` | |
| `material_id` | FK `materials` nullable | the required stock item, e.g. plate AH36 12 mm |
| `thickness_mm`, `length_mm`, `width_mm` | decimal nullable | |
| `net_weight_kg` | decimal(10,2) nullable | |
| `quantity` | int | default 1 |
| `status` | enum `planned`, `nested`, `cut`, `fitted` | updated by nesting and assembly |
| `material_lot_id` | FK `material_lots` nullable | the plate it was actually cut from → heat number |
| `cut_at` | datetime nullable | |

**`sb_steel_specs`** — 1:1 with `materials` (steel stock items)

| Column | Type | Notes |
|---|---|---|
| `material_id` | FK unique | |
| `form` | enum `plate`, `profile`, `pipe`, `bar` | |
| `grade` | string | `A`, `AH36`, `DH36`, `EH36`, `S355`, … |
| `thickness_mm` | decimal nullable | |
| `std_width_mm`, `std_length_mm` | decimal nullable | |
| `profile_designation` | string nullable | e.g. `HP 200x10`, `L 150x90x10` |

**`sb_steel_lot_details`** — 1:1 with `material_lots` (one plate or one bundle)

| Column | Type | Notes |
|---|---|---|
| `material_lot_id` | FK unique | |
| `heat_no` | string | indexed |
| `certificate_type` | enum `2.2`, `3.1`, `3.2` | EN 10204 |
| `certificate_no` | string nullable | the certificate file itself is an `EngineeringDocument` or `Attachment` on the lot |
| `class_stamp` | string nullable | class society approval marking |
| `actual_thickness_mm`, `actual_width_mm`, `actual_length_mm` | decimal nullable | |
| `plate_no` | string nullable | mill plate identification |

Receiving uses the existing material lot flow and inbound `Inspection` with disposition. The lot form gains a "Steel details" section for steel materials, and a lot cannot be released without a heat number and certificate for grades that require one.

**`sb_nests`** — cutting plans (usually imported from nesting software)

| Column | Type | Notes |
|---|---|---|
| `project_id` | FK | |
| `nest_no` | string | partial unique per project |
| `material_id` | FK `materials` | required plate spec |
| `material_lot_id` | FK nullable | actual plate, assigned at the machine by scan |
| `workstation_id` | FK `workstations` nullable | cutting machine |
| `plate_length_mm`, `plate_width_mm` | decimal | |
| `utilisation_pct` | decimal(5,2) nullable | |
| `program_ref` | string nullable | CNC program name; file as `Attachment` |
| `status` | enum `planned`, `released`, `cut`, `cancelled` | |
| `cut_at`, `cut_by_id` | datetime / FK `users` nullable | |

**`sb_nest_parts`**: `nest_id`, `part_id`, `quantity`.

**`sb_remnants`** — usable offcuts that keep the heat traceability of their plate

| Column | Type | Notes |
|---|---|---|
| `nest_id` | FK | origin |
| `material_lot_id` | FK | parent plate (heat inherited) |
| `remnant_no` | string | partial unique; printed on a label |
| `length_mm`, `width_mm`, `area_m2` | decimal | |
| `warehouse_id` | FK nullable | storage location |
| `status` | enum `available`, `used`, `scrapped` | |
| `used_in_nest_id` | FK nullable | |

`MaterialSublot` (`parent_lot_id`, `quantity`, `status`) was considered for remnants. It has no dimensions or origin nest, and extending it would change a core table's meaning, so remnants get their own table that references the parent lot.

**Built in Phase 2B-a:**

- `sb_unit_levels`, `sb_hull_units`, `sb_parts` as specified (parts already carry `needs_forming`, the `formed` status and `revision_flag_at` from §4.8), and `sb_work_packages.hull_unit_id`. Unit codes and part numbers are unique per project (partial indexes).
- `HullUnitService` sets `path` on create and rewrites the subtree on move, refusing a parent in another project or inside the unit's own subtree; weights compare the entered net weight with the subtree's parts (kg × quantity) and the direct children's entered weights. Units cascade their sub-units and parts on soft delete; projects cascade their units.
- Hull tab: lazy tree (`/projects/{project}/hull/children?parent=`), detail panel with breadcrumb, weights (difference over 10 % flagged), linked work packages and the way into the unit's parts. Parts tab: server-paginated with a `unit` filter on the subtree path (`?unit=` from the explorer).
- Imports: hull units (project + code; parents must come first in the file or exist; a changed parent moves the unit) and parts (project + part no.; unit and material by code; 500 rows per chunk).
- The tree's move uses a parent picker of the units already loaded in the explorer rather than drag and drop.

**Built in Phase 2B-b:**

- `sb_steel_specs` (one live spec per material, soft-deleting) gained `required_certificate` — the weakest EN 10204 document a lot may be released with (2.2 < 3.1 < 3.2; null: none). `sb_steel_lot_details` is the 1:1 lot extension, with `certificate_attachment_id` for the mill certificate scan.
- **Changed from the plan:** instead of extra sections on the core Material and Material-lot forms, the shipbuilding area has its own **Steel grades** and **Steel lots** pages (each lot links to its core page), so no core page changes.
- The release rule (`SteelReleaseGuard`) is a `MaterialLot::saving` listener registered by the provider: releasing a lot — or creating one released — of a grade with a required certificate needs a heat number and a certificate that meets it, or a validation error on `status` is raised. That covers the lot form, its Release action, inspection dispositions, the API and imports. Materials without a spec, grades requiring nothing, and installations with the module off are untouched.
- Steel lots list: server-paginated over lots whose material has a live spec, search includes the heat number, and a "ready to release" column shows what the rule would say. Import of heat and certificate details by lot number.

**Built in Phase 2B-c:**

- `sb_nests`, `sb_nest_parts` and `sb_remnants` as specified, plus `sb_nests.released_at` and `sb_nests.source_remnant_id` (the remnant a nest was cut from; its lot is copied to `material_lot_id`, so the heat reaches the parts either way). Nest numbers are unique per project, remnant numbers per tenant. Remnants are yard stock, not project stock; `nest_id` is nullable for offcuts from before go-live, `material_lot_id` is required.
- `NestingService` owns the rules. A part goes onto a **planned** nest only if it is of the nest's material (or has none), and only up to the pieces not already on another live nest. Its status follows: `nested` while any piece is on a nest, `cut` once every piece is cut, and back to `planned` when it leaves every nest. Formed and fitted parts, and parts marked cut by hand without a nest, are left alone.
- Nest life cycle: planned → released (needs at least one part) → cut, with "back to planning" from released and cancel from planned or released. Only a planned nest is edited, imported over, or has parts changed. A cut nest cannot be cancelled or deleted, because it records which plate its parts came from.
- **The cut** (`checkPlate` / `cut`). The scanned label is a remnant number or a lot number. The cut is refused when:
  - the nest isn't released;
  - the label is unknown;
  - the lot isn't released (a remnant's lot may also be consumed, since the remnant is what is left of it);
  - the remnant isn't available, or is too small for the nest plate either way round;
  - the plate's material is different and doesn't have the same steel grade and nominal thickness;
  - a full plate's lot doesn't have enough left.

  Every problem is listed at once. On a cut, the parts get the plate's lot and `cut_at`. A full plate's weight (length × width × nominal thickness × 7.85 t/m³) is booked off the lot when its unit is t or kg; one piece is booked when the unit is pcs. A remnant is marked used instead, and the lot is not booked again.
- **Changed from the plan:** the cutting station is a page in the shipbuilding area (`/admin/shipbuilding/cutting-station`) rather than a core operator screen. It works scan-first with large targets: nest, then plate, then cut, then register remnants and print labels. It stays on one page and talks JSON.
- Remnants are registered after the cut. One can't be bigger than its plate (or its source remnant), and the number is generated as `R-<project>-<nest>-<n>`. Labels are a 100 × 50 mm PDF with a CODE 128 barcode and a QR of the remnant number, using the core `LabelGenerator`. Remnants stock page: server-paginated, with grade, thickness and `>=` size filters. Only an available remnant is edited or scrapped, and a used one is never deleted.
- Forming: only a cut part that needs forming can be marked formed, and the part form refuses `formed` for a part that doesn't need it. The **Forming** page is the forming station's queue across projects, showing each part's heat.
- Nest import: one row per part on a nest, with the nest columns repeated on each row (project, nest no., plate material, plate size, utilisation, CNC program, machine, part no., quantity). A released or cut nest is reported and left unchanged.
- Demo data: NB-119 has six nests cut from three heats. One offcut was nested again for brackets and two are still in stock. N-2104 is released and waiting at the plasma cutter (scan lot `HEAT-AH36-7A2291`), N-2105 is planned, and the turn-of-the-bilge plate waits for forming.

### 4.3 Traceability chain

```
hull (sb_hull_units root)
 └─ block B210
     └─ panel P210-03
         └─ part 210-03-017 ── cut in nest N-4471 ── from plate lot L-88213
                                                     └─ heat 7A2291, EN 10204 3.2 cert, DNV stamp
```

Queries provided by `SteelTraceabilityService`:
- **forward**: heat number → plates → nests → parts → hull units (which blocks contain steel from a suspect heat);
- **backward**: hull unit → all heats and certificates in its subtree (certificate package for the class surveyor).

The hull tree is the primary structure. The existing `SerialUnit` genealogy is tied to work-order output and packing and is not used for the hull.

### 4.4 Shop-floor flows

| Flow | Where | Steps |
|---|---|---|
| Cut a nest | cutting station (operator) | scan nest → scan plate label → system checks the plate matches the nest's spec (grade, thickness) and is released → mark cut → parts become `cut` and get the plate's lot → register remnants and print their labels |
| Assemble a unit | assembly work package (operator job card) | parts list of the unit with status → mark parts fitted → complete steps → unit status advances |
| Erect a block | erection work package | crane check against gross weight → mark erected → `erected_at` set → tonnes erected KPI updates |

### 4.5 Pages and routes (Phase 2B)

| Page | Route | Notes |
|---|---|---|
| Unit levels | `/admin/shipbuilding/unit-levels` | small dictionary, live-synced |
| Hull breakdown explorer | `/admin/shipbuilding/projects/{project}/hull` | lazy-loaded tree (children fetched on expand); per-node status, weight, progress; drag to re-parent |
| Hull unit detail | `/admin/shipbuilding/hull-units/{unit}` | tabs: Parts, Work packages, Documents, Weights, Steel certificates |
| Parts | `/admin/shipbuilding/projects/{project}/parts` | server-paginated; filters by unit subtree, status, grade, thickness, drawing |
| Steel specs | section on the existing material form | shown when the material type is marked as steel |
| Steel lot details | section on the existing material lot form | heat no., certificate type and file, actual dimensions |
| Nests | `/admin/shipbuilding/projects/{project}/nests` | list and detail; release, assign plate, mark cut |
| Remnants | `/admin/shipbuilding/remnants` | stock of offcuts; search by grade, thickness, minimum size |
| Steel traceability | `/admin/shipbuilding/traceability` | search by heat number, plate, part or unit; forward and backward views; export certificate package |
| Cutting station | operator view | the cut-a-nest flow above, scan-first, large touch targets |

### 4.6 Imports (Phase 2B)

All through `import.entities`, each with a sample file:

- hull units (code, parent code, level, weights, frames)
- parts (part no., unit code, drawing, material code, dimensions, weight)
- nests and nest parts
- steel lot details for received plates (heat no., certificate no.)

These neutral CSV and Excel templates are the integration point until a CAD system (AVEVA, Cadmatic, ShipConstructor) and nesting software are chosen.

### 4.7 KPIs added in Phase 2B

- steel tonnes fabricated and erected per week (from parts `cut`/`fitted` and units `erected`)
- man-hours per tonne, by stage and by hull unit
- nest utilisation and remnant reuse rate
- blocks behind plan (unit status vs dependent package dates)

### 4.8 Additions from the gap review

**Erection sequence.** `sb_hull_units` gains `erection_seq` (int nullable) and `erection_facility_id` (FK `sb_facilities` nullable). The **Erection sequence** page (`/admin/shipbuilding/projects/{project}/erection`) lists erection units in order per berth or dock, with planned and actual erection dates, gross weight against the crane, and status. Reordering writes `erection_seq`. Marking a unit erected is rejected when a unit it depends on (through work-package dependencies) is not erected yet.

**Drawing register.** `EngineeringDocument` is already polymorphic (`entity_type`, `entity_id`) and carries `revision`, `lifecycle_status` and `released_at`, so drawings attach directly to `sb_hull_units` and `sb_projects` with no new table. The **Drawings** page (`/admin/shipbuilding/projects/{project}/drawings`) lists every drawing in the project's hull tree with its current revision and lifecycle, server-paginated.

**Drawing change impact.** When a drawing revision is released (`DrawingChangeService`, listening for the document's release):

1. parts with that `drawing_no` and an older `drawing_revision` get `sb_parts.revision_flag_at` set;
2. parts already `cut` or `fitted` raise a `DRAWING_REV` issue on the hull unit's open work package — blocking, because cut steel may have to be scrapped or modified;
3. the hull unit page shows flagged parts until an engineer clears them (re-import with the new revision, or confirm "no change for this part").

**Forming.** `sb_parts` gains `needs_forming` (bool), and `status` gains `formed` between `cut` and `fitted`. Curved shell plates and bent profiles go through the plate-forming station before assembly.

### 4.9 Built in Phase 2B-d

**Steel traceability** (`SteelTraceabilityService`, page `/admin/shipbuilding/traceability`):
- A part's lots are the lots of the cut nests it was placed on, plus the lot on the part itself. So a part split over two plates shows both heats.
- **Forward**, from a heat number or a plate lot number, it lists:
  - the plates, with certificate type, number and class stamp;
  - the hull units that contain the steel, with the path above each (`HULL › R3 › B210 › P210-02`) and the parts and weight per unit;
  - the nests cut from the plates (including those cut from a remnant), the parts, and the remnants still in stock.
- **Backward**, from a hull unit (its whole subtree) or a part, it gives:
  - every heat, with its certificate, plates, parts and weight;
  - a count of parts not traced to a plate yet, naming the ones already cut without a recorded plate.
- **Certificate package:** `/hull-units/{unit}/certificates` downloads a ZIP with `index.csv` (heat, lot, material, certificate type and number, class stamp, plate no.) and the mill certificate scans on file.

**Erection sequence** (§4.8; `ErectionService`, project tab **Erection**):
- **Changed from the plan:** `sb_hull_units` gains `erection_crane_id` as well as `erection_seq` and `erection_facility_id`. The crane is a lifting facility (crane, shiplift, floating dock), and the berth is a vessel facility.
- **Erection units:** a unit is one when its level is marked as an erection unit.
- **Waits for:** the erection units that build the predecessors of the unit's packages, through work-package dependencies. Units inside the unit's own subtree don't count, since its blocks are assembled into it, not erected.
- **Mark erected** is refused when the unit isn't an erection unit, a unit it waits for isn't erected, or its crane can't lift its gross weight (net weight when no gross is entered). The hull unit form enforces the same rule when the status is set to erected by hand. Assigning a crane that can't lift the unit is refused too.
- `erected_at` follows the status: it is set when a unit is erected and cleared when the status is changed away from erected.
- **The page:** units grouped per berth with their planned window (from their erection packages), lift weight against the crane, what they wait for and any problems. Units are reordered with up/down buttons, which renumber the berth 1..n and swap.

**Drawing register** (`sb_drawings`, `DrawingChangeService`, project tab **Drawings**):
- **Changed from the plan:** the register is its own table. Core `EngineeringDocument` attaches only to a fixed list of core owners, through a constant, and has no drawing number, so it would have needed a core change. Each register row is one revision of a drawing number (unique per project), optionally tied to a hull unit, with its file as an `Attachment`. It goes draft → released → superseded; only drafts are edited or deleted.
- **Releasing a revision:**
  1. it supersedes the earlier released revision;
  2. it clears stale flags on parts already at the new revision;
  3. it flags the parts of that drawing number on an older revision, or on none (`revision_flag_at`, `revision_flag_rev`). Revisions compare in natural order, so A < B < C and 01 < 02, and a part already on a later revision isn't flagged;
  4. for flagged parts already cut, formed or fitted, it raises one blocking `DRAWING_REV` issue per hull unit, on the unit's earliest open work package (or the nearest unit above it with one). The issue blocks that package's work order. The issue type is created when an installation doesn't have it.
- **Clearing a flag:** the flag clears when the part reaches the flagged revision, by re-import or edit, or when an engineer uses **Confirm no change** on the Parts page. The Parts list filters flagged parts (`?flagged=1`), and the hull explorer shows a unit's flagged parts.

**Production KPIs** (§4.7; `ProductionKpiService`, project tab **Production**):
- **Steel tonnes per week**, over 12 weeks: tonnes cut (parts by `cut_at`, net weight × quantity) and tonnes erected (erection units by `erected_at`, net weight, so blocks inside a ring are not counted twice). It's a two-series bar chart with a table view.
- **Man-hours per tonne:**
  - by stage: booked hours over the packages' `steel_weight_t`;
  - by erection unit: booked hours of every package in the unit's subtree over the unit's net weight.
- **Nest utilisation:** across the cut nests, weighted by plate area.
- **Remnant reuse:** the area of the project's offcuts nested again, over all the offcut area registered.
- **Units behind plan:** units with a linked package past its planned end and not finished.
- **Changed from the plan:** "fabricated" is measured as cut, because parts have no fitted timestamp.

**Demo data:**
- Both hulls are sequenced on BERTH-1 (R1–R4 and BOW). The rings go on a 600 t floating crane, added to the demo because they weigh more than the 300 t gantry can lift; the bow goes on the gantry.
- NB-118 has R1 and R2 erected, with R3 next.
- Packages that build a unit carry its steel weight.
- The double-bottom drawings are released at rev C (NB-118's H-210-01 came through rev B). NB-119's H-210-02 rev D waits as a draft; releasing it flags the two cut plates and blocks the B210 assembly package.

---

## 5. Phase 3 — welding and quality

Depends on Phase 0 (qualifications) and Phase 2B (hull units, parts).

### 5.1 Entity overview

```mermaid
erDiagram
    sb_pqrs ||--o{ sb_wps : qualifies
    sb_worker_qualifications ||--o| sb_welder_scopes : "welding scope"
    sb_hull_units ||--o{ sb_weld_joints : contains
    sb_wps ||--o{ sb_weld_joints : "assigned to"
    sb_weld_joints ||--o{ sb_weld_records : "welded by"
    workers ||--o{ sb_weld_records : welds
    material_lots ||--o{ sb_weld_records : "consumable lot"
    sb_ndt_requests ||--o{ sb_ndt_results : reports
    sb_weld_joints ||--o{ sb_ndt_results : examined
    sb_hull_units ||--o{ sb_dimensional_checks : measured
    sb_dimensional_checks ||--o{ sb_dimensional_points : records
    sb_itp_templates ||--o{ sb_itp_items : lists
    sb_itp_items ||--o{ sb_inspection_requests : "called for"
```

### 5.2 Tables

**`sb_pqrs`** — procedure qualification records

| Column | Type | Notes |
|---|---|---|
| `code` | string | partial unique |
| `standard` | string | e.g. `ISO 15614-1`, `AWS D1.1`, class rules |
| `tested_at` | date | |
| `witnessed_by` | string nullable | class society and surveyor |
| `notes` | text nullable | report as `Attachment` |

**`sb_wps`** — welding procedure specifications

| Column | Type | Notes |
|---|---|---|
| `code`, `revision` | string | `code` + `revision` partial unique |
| `pqr_id` | FK nullable | |
| `standard` | string | |
| `process` | string | ISO 4063 number: `111` SMAW, `121` SAW, `135` MAG, `136` FCAW, `141` TIG |
| `joint_type` | enum `BW` / `FW` | butt / fillet |
| `material_group` | string | ISO/TR 15608, e.g. `1.2` |
| `thickness_min_mm`, `thickness_max_mm` | decimal | qualified range |
| `positions` | json array | ISO 6947 (`PA`, `PB`, `PC`, `PD`, `PE`, `PF`, `PG`, `H-L045`, `J-L045`) |
| `consumable_classification` | string nullable | e.g. `ISO 17632-A T 46 3 P M 1 H5` |
| `consumable_material_id` | FK `materials` nullable | the stock item |
| `preheat_min_c`, `interpass_max_c` | int nullable | |
| `heat_input_min`, `heat_input_max` | decimal nullable | kJ/mm |
| `shielding_gas` | string nullable | |
| `class_approval` | string nullable | |
| `status` | enum `draft`, `approved`, `withdrawn` | only `approved` can be assigned or used |

**`sb_welder_scopes`** — 1:1 with a `sb_worker_qualifications` row of category `welding` (ISO 9606-1 or equivalent)

| Column | Type | Notes |
|---|---|---|
| `worker_qualification_id` | FK unique | |
| `standard` | string | `ISO 9606-1`, `AWS D1.1`, … |
| `process` | string | ISO 4063 |
| `joint_type` | enum `BW` / `FW` | |
| `material_group` | string | |
| `thickness_min_mm`, `thickness_max_mm` | decimal | |
| `outside_diameter_min_mm` | decimal nullable | pipe qualifications |
| `positions` | json array | |
| `last_continuity_at` | date | ISO 9606-1 §9.2: confirmed every 6 months by the welding coordinator |

The qualification counts as valid only while `expires_at` is in the future **and** `last_continuity_at` is within 6 months. **Confirm continuity** on the welder's page sets the date and records who confirmed it.

**`sb_weld_joints`** — weld map per hull unit (large table: paginated)

| Column | Type | Notes |
|---|---|---|
| `project_id`, `hull_unit_id` | FK | |
| `spool_id` | FK nullable | Phase 4: welds on pipe spools |
| `joint_no` | string(80) | partial unique per project |
| `drawing_no`, `drawing_revision` | string nullable | |
| `joint_type` | enum `BW` / `FW` | |
| `part_a_id`, `part_b_id` | FK `sb_parts` nullable | material group and thickness are derived from the parts when set |
| `thickness_mm`, `length_mm` | decimal | |
| `position` | string | ISO 6947 |
| `wps_id` | FK nullable | assigned WPS |
| `ndt_requirements` | json | e.g. `[{"method":"UT","extent_pct":10},{"method":"VT","extent_pct":100}]` |
| `status` | enum `planned`, `fitted`, `welded`, `vt_accepted`, `ndt_pending`, `accepted`, `repair` | |
| `repair_count` | int | R1, R2, … |

**`sb_weld_records`** — who welded what, with what

| Column | Type | Notes |
|---|---|---|
| `weld_joint_id` | FK | |
| `worker_id` | FK `workers` | the welder |
| `wps_id` | FK | |
| `consumable_lot_id` | FK `material_lots` nullable | |
| `work_order_id` | FK nullable | the work package being executed |
| `welded_at` | datetime | |
| `length_mm` | decimal nullable | segment, when several welders share a joint |
| `preheat_measured_c` | int nullable | |
| `is_repair` | bool | |
| `recorded_by_id` | FK `users` | |

**Qualification check (enforced in the Form Request and the service).** A weld record is rejected with a 422 that names the reason when:

- the WPS is not `approved`, or its process, joint type, material group, thickness range or positions do not cover the joint;
- the welder has no valid welding qualification (in date, continuity confirmed, document present if required) whose scope covers the WPS process, joint type, material group, thickness and position;
- the consumable lot is on hold, in quarantine or not the WPS consumable.

**`sb_ndt_requests`**

| Column | Type | Notes |
|---|---|---|
| `project_id` | FK | |
| `request_no` | string | partial unique per project |
| `method` | enum `VT`, `MT`, `PT`, `UT`, `PAUT`, `RT` | |
| `requested_by_id`, `requested_at` | FK / datetime | |
| `ndt_company_id` | FK `companies` nullable | external NDT contractor |
| `status` | enum `requested`, `in_progress`, `reported` | |

**`sb_ndt_request_joints`**: `ndt_request_id`, `weld_joint_id`, `extent` (`full` or the length examined).

**`sb_ndt_results`**

| Column | Type | Notes |
|---|---|---|
| `ndt_request_id`, `weld_joint_id` | FK | |
| `inspector_worker_id` | FK `workers` | must hold a valid NDT qualification for the method (e.g. `NDT_UT2`) |
| `result` | enum `accepted`, `rejected` | |
| `defect_code` | string nullable | ISO 6520-1 (e.g. `2011` porosity, `401` lack of fusion) |
| `defect_position_mm`, `defect_length_mm` | decimal nullable | |
| `report_no` | string nullable | report as `Attachment` |
| `examined_at` | datetime | |

A rejected result sets the joint to `repair`, increments `repair_count` and raises a blocking `WELD_DEFECT` issue on the open work package. When the joint was examined by sampling (extent below 100 %), a **sampling extension** is proposed: two further joints by the same welder on the same WPS are added to a new request. The rule is configurable per project, because class rules differ.

**`sb_dimensional_checks`** and **`sb_dimensional_points`**

| Column | Type | Notes |
|---|---|---|
| `hull_unit_id` | FK | |
| `stage` | enum `panel`, `block`, `pre_erection`, `erected` | |
| `measured_at`, `measured_by_worker_id` | datetime / FK | |
| `tool_id` | FK `tools` nullable | total station or tape; must not be overdue for calibration |
| `result` | enum `accepted`, `rejected` | derived: rejected if any point is out of tolerance |
| `report_ref` | string nullable | measurement file as `Attachment` |

Points: `name` (e.g. `FR112-DK2-P`), `nominal_mm`, `measured_mm`, `tolerance_minus_mm`, `tolerance_plus_mm`, `deviation_mm` (derived), `is_within`. A rejected check raises a `DIM_DEVIATION` issue that blocks the unit's erection work package. Points can be imported from the total-station export (CSV).

**Non-conformance** reuses the existing `Issue` model: its disposition, corrective actions (`IssueAction`) and the NCR report page already exist. `sb_issue_links` (`issue_id` unique, `hull_unit_id`, `weld_joint_id`, `system_id`, all nullable) ties an issue to the hull, a joint or a system, so the hull unit page lists its non-conformances.

**`sb_itp_templates`** and **`sb_itp_items`** — inspection and test plans

| Column | Type | Notes |
|---|---|---|
| `code`, `name` | string | per stage and discipline, e.g. `ITP-HULL-BLOCK` |
| `stage`, `discipline` | enum | same values as work packages |

Items: `sort_order`, `activity` (e.g. "Fit-up of block butt", "UT of erection butts"), `reference` (rule or standard), `acceptance_criteria`, `yard_qc`, `owner`, `class` — each one of `H` (hold), `W` (witness), `R` (document review), `S` (surveillance) or none — and `notice_hours` (default 24).

**`sb_inspection_requests`** — inspection calls to class and owner

| Column | Type | Notes |
|---|---|---|
| `project_id` | FK | |
| `request_no` | string | partial unique per project |
| `itp_item_id` | FK | |
| `hull_unit_id`, `system_id`, `weld_joint_id` | FK nullable | scope |
| `location` | string | |
| `requested_for` | datetime | rejected if inside the item's `notice_hours` |
| `status` | enum `requested`, `confirmed`, `postponed`, `inspected`, `cancelled` | |

Per party (`sb_inspection_request_parties`): `party` (`yard_qc`, `owner`, `class`), `result` (`accepted`, `accepted_with_comments`, `rejected`, `waived`), `comments`, `signed_by_id`, `signed_at`.

**Hold points.** When a work package reaches a step mapped to an ITP item with `H` for any party, the system raises a blocking `HOLD_POINT` issue on the package. The issue closes automatically when every hold party has accepted the request.

**External parties.** New roles **Surveyor** (class) and **Owner representative**. They see only projects they are members of (`sb_project_members`: `project_id`, `user_id`, `party`), and can only read documents and inspection results and sign their own party's result. No other admin page is visible to them.

### 5.3 Pages and routes (Phase 3)

| Page | Route | Notes |
|---|---|---|
| WPS and PQR registers | `/admin/shipbuilding/wps`, `/admin/shipbuilding/pqrs` | approve, withdraw, new revision |
| Welders | `/admin/shipbuilding/welders` | qualified welders with scope, expiry, continuity due; confirm continuity; repair rate per welder |
| Weld map | `/admin/shipbuilding/hull-units/{unit}/welds` | joints with status, WPS, welders, NDT; bulk import |
| Record weld | operator job card section | scan joint, scan badge, pick WPS (filtered to valid ones), scan consumable lot; immediate qualification check |
| NDT requests | `/admin/shipbuilding/projects/{project}/ndt` | create from joints due, enter results, sampling extension |
| Dimensional control | `/admin/shipbuilding/hull-units/{unit}/dimensional` | checks, points, import |
| ITP templates | `/admin/shipbuilding/itp-templates` | |
| Inspection requests | `/admin/shipbuilding/projects/{project}/inspections` | calendar and list; sign-off; surveyor view |

### 5.4 KPIs (Phase 3)

- weld repair rate (by length and by joint), per welder, WPS, process and hull unit
- NDT backlog: joints welded but not examined, by method
- first-time acceptance rate of inspection requests, per party
- qualifications expiring in the next 30 days; continuity overdue

### 5.5 Built in Phase 3

**Phase 3a — WPS, PQR, welder scopes, continuity**

- `sb_pqrs`, `sb_wps`, `sb_welder_scopes` as specified, plus:
  - on PQRs: the qualified process, joint type, material group and coupon thickness, and the report as an `Attachment`;
  - on WPS: `approved_at` and `approved_by_id`;
  - on welder scopes: `continuity_confirmed_by_id`;
  - `sb_welder_continuity`, a log with one row per confirmation, so earlier confirmations are kept.
- PQR codes are unique per tenant, and WPS `code` + `revision` too.
- **WPS life cycle:** draft → approved → withdrawn.
  - Approval needs a PQR **or** a class approval reference, which covers standard WPS without a yard PQR.
  - Approving a revision withdraws the code's earlier approved revision, so each code has one current revision.
  - Approved and withdrawn revisions are never edited; **New revision** copies one into a draft.
  - Only drafts are deleted, and a PQR still behind a draft or approved WPS isn't deleted.
- **When a welder may weld (`WeldingService::welderProblems`):**
  - the qualification is not expired (expiring still counts);
  - its scan is on file when the type requires one;
  - its scope is recorded;
  - continuity was confirmed within the last 6 months. It shows as "due" in the last 30 days.
- **Confirm continuity:** dated today or an earlier date, never before the previous confirmation, and not for an expired certificate.
- **Decision — strict scope matching:** a welder's scope or a WPS covers a weld only with the same ISO 4063 process, joint type (BW/FW) and ISO/TR 15608 group, with the thickness in range and the position listed. ISO 9606-1's wider qualification ranges (a BW test qualifying fillets, group 1.2 covering 1.1, …) depend on test details only the certificate states, so the coordinator records the scope **as stated on the certificate**. Automatic range expansion can be added later per standard.
- Against a WPS, a welder's scope must match process, joint type and group, and overlap the thickness range and positions. Each weld is then checked exactly in Phase 3b.
- **Pages:**
  - **WPS register:** approve, withdraw, new revision, and a qualified-welders count per approved WPS;
  - **PQR register:** with report upload;
  - **Welders:** scope drawer, Confirm continuity, the approved WPS each welder may weld to, and tiles for may weld today, expiring in 30 days, continuity due and continuity overdue (the Phase 3 KPI).
- **Demo data:** four PQRs and six WPS revisions (approved, withdrawn and draft). The 135 and 136 welders cover every state: in scope, certificate expiring, continuity lapsed, certificate expired, scan missing, continuity due. Nobody holds the SAW (121) panel-line qualification, so that WPS shows 0 qualified welders.

**Phase 3b — weld map, weld records with the qualification check**

- `sb_weld_joints` and `sb_weld_records` as specified, plus:
  - joints: `material_group`, `fitted_at`, `accepted_at`;
  - records: `worker_qualification_id`, the qualification the weld was made under.
- `spool_id` is added with the spools in Phase 4. Joint numbers are unique per project.
- **Derived values:**
  - **Material group:** entered, or the higher ISO/TR 15608 group of the two parts' steel grades. `SteelSpec::GRADE_GROUPS` maps the grades: A/B/D/E and S235 → 1.1, AH/DH/EH/FH32–36 and S355 → 1.2, …40 → 1.3.
  - **Thickness:** entered, or the thinner part.
  - **NDT requirements:** a list of `{method, extent_pct}`. Forms and imports write them as `UT 10, VT 100`.
- **Joint life cycle:** planned → fitted → welded → VT accepted (`vt_accepted` when NDT is still due, `accepted` when only VT is required). VT rejected → `repair`, `repair_count` + 1, and a blocking `WELD_DEFECT` issue on the unit's open work package. A repair weld (`is_repair`) takes the joint back to welded.
- **The check (`WeldRecordService::check`, also run in `WeldRecordRequest::after`, so a refusal is a 422 naming the field):** the weld is refused when
  - the joint isn't fitted, or is already examined;
  - the WPS isn't approved, isn't the joint's WPS code, or doesn't cover the joint's type, group, thickness or position;
  - none of the welder's qualifications is valid today **and** covers the WPS process and the joint (each qualification's reasons are named);
  - the consumable lot isn't released, has expired, or isn't the WPS's stock item. A lot is required when the WPS names one;
  - the measured preheat is below the WPS minimum.
- A record entered by mistake is removed only while the joint isn't examined. The joint returns to repair, fitted or welded to match the remaining records.
- `PackageIssues` is the shared helper for "a blocking issue on the unit's open work package". It now also backs the 2B-d drawing change and the later NDT, dimensional and hold-point issues.
- **Changed from the plan:** "Record weld" is a **Weld station** page in the shipbuilding area rather than a field on the core operator screen.
  - It works in four steps: scan the joint (or open it from the weld map), scan the badge (`badge_no` or worker code), pick from the WPS the welder may use on that joint (only valid ones are offered; with none, it says why), then scan the lot.
  - The operator job card shows the weld state of the package's unit: "Welds of B210: 6 of 15 welded, 1 in repair".
- **Weld map:** a project tab, also `/hull-units/{unit}/welds`. It's server-paginated with a subtree filter, and offers mark fitted, record weld, VT accept/reject (with the ISO 6520-1 imperfection), records per joint, and a weld list import (`WeldJointImporter`).
- **Welders page:** repair rate per qualification, by joints and by length (the Phase 3 KPI per welder).
- **Demo data:** B210's three panels have 15 joints, recorded through the real check:
  - Adam welds the 12 mm butts and Marek the fillets;
  - the 15 mm bottom-shell butts need 136 FCAW, which nobody may weld today, so they wait fitted;
  - W-210-03-B1 failed VT (undercut), blocked the B210 package, and was repaired and accepted again.

**Phase 3c — NDT, dimensional control, issue links**

- **Tables:**
  - `sb_ndt_requests`, `sb_ndt_request_joints` (with `extent_mm`) and `sb_ndt_results` as specified;
  - results also record the inspector's qualification and are never edited or deleted;
  - a request records `extension_of_id`;
  - `sb_dimensional_checks` and `sb_dimensional_points`, with `completed_at` on checks;
  - `sb_issue_links`, where `system_id` gets its FK in Phase 4;
  - `sb_projects.ndt_extension_joints` (default 2).
- **Decision — NDT extent is a share of the joint's length.** UT 10 % of a 6 m butt is a 600 mm request, the default the yard can change per joint. A joint examined over less than its full length counts as **sampled**.
- **Due for a method:** the joint passed VT, its requirements name the method, it has no accepted result for the method *after its last weld* (so a repair is examined again), and it isn't on an open request. The project's **NDT** tab shows this backlog per method (the Phase 3 KPI) and creates a request from the joints the yard ticks.
- **Inspector:** must hold a valid NDT-category qualification whose type code or name names the method. `NDT_UT2` names UT, and PAUT does not count as UT.
- **Results:**
  - **Accepted:** the joint is accepted once every required non-VT method is.
  - **Rejected:** needs the ISO 6520-1 imperfection number. The joint goes to repair, and a blocking `WELD_DEFECT` issue is linked to the unit and joint.
  - A request is in progress after its first result and reported when every joint has one. One without results can be withdrawn, and its joints go back to waiting.
- **Decision 11 — sampling extension:** when a *sampled* joint is rejected, `ndt_extension_joints` further joints are put on a new request (`extension_of_id`). They are welded by the same welder(s) on the same WPS and not yet examined by that method. The number is set on the NDT tab, and 0 switches the extension off.
- **Dimensional control** (`/hull-units/{unit}/dimensional`, linked from the hull explorer):
  - A check is refused with an instrument that is out of service or past its next calibration date (core `Tool.next_service_at`) on the measuring day.
  - Points are typed in or pasted from the total-station export, one per line as `name;nominal;measured;tol-;tol+`. Header lines are skipped and decimal commas accepted. Deviation and "within" are derived on save, with tolerances as magnitudes.
  - **Complete check** derives the result. A rejected check raises `DIM_DEVIATION` on the unit's **erection** package, walking up to the ring the block goes into, or else on its open package. A completed check is locked.
- **Issue links:** every issue a shipbuilding rule raises (DRAWING_REV, WELD_DEFECT, DIM_DEVIATION, and HOLD_POINT in 3d) gets an `sb_issue_links` row. The hull explorer lists the non-conformances of a unit and its subtree, open first, each linking to the core issue and corrective-action page.
- **Demo data:**
  - `NDT-UT-001` sampled two butts. W-210-02-B2 was rejected for porosity (2011), went to repair, blocked the package, and created the extension request `NDT-UT-002`.
  - `NDT-MT-001` cleared the panel 02 fillets.
  - Panel P210-02 is within tolerance. Block B210 has a point 9 mm out, which blocks ring R3's erection package.

**Phase 3d — ITPs, inspection requests, hold points, surveyor and owner access**

- **Tables:**
  - `sb_itp_templates` and `sb_itp_items` as specified, plus `step_name`, the routing step a hold point stops;
  - `sb_inspection_requests`, with `work_package_id` and `hold_issue_id`; `system_id` gets its FK in Phase 4;
  - `sb_inspection_request_parties`, with `involvement` copied from the item and `signed_on_behalf`;
  - `sb_project_members` (soft-deleting, unique per project and user).
- The migration creates the **Surveyor** and **Owner representative** roles. They have no permissions and no admin tab.
- **Requests:**
  - Only the parties an item calls get a row: those marked H, W or R. S (surveillance) is unannounced.
  - A request for a time inside the item's `notice_hours` is refused with the earliest allowed time, and so is a postponement.
  - A request can be cancelled only before anyone signs.
  - A request is inspected once every called party has signed. A rejection, or an acceptance with comments, needs a comment.
- **Hold points:**
  - Core `BatchStep` going to `IN_PROGRESS` triggers the check. The provider listens, and a failure is reported without breaking the step change.
  - When the step's name matches `step_name` on a hold item of an active ITP with the package's stage and discipline, a request is raised at the earliest notice time, plus a blocking `HOLD_POINT` issue linked to the unit.
  - The issue resolves itself, through core `IssueService::resolveIssue`, which unblocks the work order, when every **H** party has accepted, accepted with comments, or waived. Witness parties don't hold.
  - A rejection keeps the hold. The re-inspection request for the same item and package carries the open hold issue on.
- **Portal (decision 9):**
  - `/shipbuilding-portal` sits outside `/admin`, behind its own `PortalAccess` middleware: role, module enabled, and project membership.
  - Members see their projects, the inspections their party is called to (signing **only** their own party), and the released drawings, with downloads.
  - **Core seam:** `AuthController::dashboardUrl` now runs the `auth.landing_url` filter. The shipbuilding provider uses it to land portal roles in the portal.
- **Yard side:**
  - **ITP templates:** a list and a template page with H/W/R/S per party and the held step.
  - **Inspections tab:** call, confirm, postpone and cancel requests; sign yard QC, or the owner's or class's result on their behalf; manage owner and class members.
  - **First-time acceptance per party (Phase 3 KPI):** inspections asked for (an ITP item on a package, unit, joint or system), and the share the party accepted on the first request.
- **Demo data:**
  - **ITPs:** `ITP-HULL-BLOCK` (its last item holds "Blasting to Sa 2½") and `ITP-HULL-ERECT`.
  - **Portal users:** `jens.hansen` (Surveyor, class) and `maria.lund` (Owner representative), password `Portal1!`, members of NB-118 and NB-119.
  - **NB-119 inspections:** the B210 fit-up (accepted, the owner with a comment), the B210 NDT review waiting for the class surveyor, the B210 hold point stopping its package, and the B321 fit-up rejected by the owner and accepted on re-inspection (owner first-time 2 of 3).

---

## 6. Phase 4 — outfitting and installation

Depends on Phase 1 (work packages) and Phase 3 (weld joints for spools).

### 6.1 Tables

**`sb_zones`** — spatial breakdown, separate from the hull (product) tree

| Column | Type | Notes |
|---|---|---|
| `project_id`, `parent_id` | FK | tree: zone → compartment → room or tank |
| `code`, `name` | string | `code` partial unique per project, e.g. `ER`, `ER-FL2`, `ACC-D3-012` |
| `kind` | enum `zone`, `compartment`, `room`, `tank`, `void` | |
| `deck`, `frame_from`, `frame_to` | string nullable | |

`sb_zone_hull_units` (`zone_id`, `hull_unit_id`) records which blocks a zone spans, so pre-outfitting in a block can be planned per zone.

**`sb_systems`** — functional breakdown

| Column | Type | Notes |
|---|---|---|
| `project_id`, `parent_id` | FK | system → subsystem |
| `code`, `name` | string | e.g. SFI `721` "Fuel oil transfer system" |
| `discipline` | enum | as work packages |
| `commissioning_order` | int nullable | |

**`sb_equipment`** — tagged equipment

| Column | Type | Notes |
|---|---|---|
| `project_id` | FK | |
| `tag_no` | string | partial unique per project, e.g. `P-721-01` |
| `name` | string | |
| `system_id`, `zone_id`, `hull_unit_id` | FK nullable | where it belongs and where it is installed |
| `material_id` | FK `materials` nullable | catalogue item |
| `supplier_company_id` | FK `companies` nullable | |
| `purchase_ref`, `serial_no` | string nullable | |
| `owner_supplied` | bool | owner-furnished equipment |
| `weight_kg` | decimal nullable | |
| `status` | enum `ordered`, `received`, `in_store`, `issued`, `installed`, `aligned`, `connected`, `commissioned` | |
| `preservation_interval_days` | int nullable | e.g. turn shaft every 30 days while in store |
| `last_preserved_at` | date nullable | overdue preservation is listed on the equipment page |

Vendor documents and certificates are `EngineeringDocument` rows on the equipment.

**`sb_pipe_spools`**

| Column | Type | Notes |
|---|---|---|
| `project_id` | FK | |
| `spool_no` | string | partial unique per project |
| `system_id`, `zone_id`, `hull_unit_id` | FK nullable | `hull_unit_id` set when pre-outfitted in a block |
| `iso_drawing_no`, `iso_revision` | string nullable | |
| `line_class` | string nullable | piping class |
| `material_id` | FK nullable | pipe spec |
| `nominal_diameter` | string | DN |
| `length_m`, `weight_kg` | decimal nullable | |
| `test_pressure_bar` | decimal nullable | |
| `coating_spec` | string nullable | e.g. galvanised, painted |
| `status` | enum `planned`, `fabricated`, `welded`, `ndt_accepted`, `pressure_tested`, `coated`, `delivered`, `installed`, `system_tested` | `ndt_accepted` requires all its weld joints accepted |
| `location` | string nullable | current storage place |

**`sb_cables`**

| Column | Type | Notes |
|---|---|---|
| `project_id` | FK | |
| `cable_no` | string | partial unique per project |
| `cable_type` | string | e.g. `MGCG 3x2.5` |
| `material_id` | FK nullable | drum stock |
| `system_id` | FK nullable | |
| `from_equipment_id`, `to_equipment_id` | FK nullable | or free text in `from_location`, `to_location` |
| `design_length_m`, `pulled_length_m` | decimal | |
| `route` | json nullable | ordered zone codes |
| `status` | enum `planned`, `pulled`, `terminated_from`, `terminated_to`, `insulation_tested`, `connected` | |
| `insulation_resistance_mohm` | decimal nullable | recorded at test |
| `pulled_at`, `terminated_at`, `tested_at` | datetime nullable | |

### 6.2 Progress and work packages

Installation work packages use the `quantity` progress method from Phase 1, fed automatically:

| Package scope | Quantity | Source |
|---|---|---|
| pipe installation per zone/system | spools | `installed` spools whose zone and system match |
| cable pulling per zone | metres | `pulled_length_m` of pulled cables routed through the zone |
| cable termination per system | cable ends | `terminated_from` + `terminated_to` |
| equipment installation | pieces | equipment `installed` or beyond |

### 6.3 Pages and operator flows (Phase 4)

| Page | Route |
|---|---|
| Zones and systems trees | `/admin/shipbuilding/projects/{project}/zones`, `.../systems` |
| Equipment | `/admin/shipbuilding/projects/{project}/equipment` |
| Pipe spools | `/admin/shipbuilding/projects/{project}/spools` |
| Cables | `/admin/shipbuilding/projects/{project}/cables` |
| System completion overview | `/admin/shipbuilding/projects/{project}/systems/{system}` — spools, cables, equipment and their status |

Operator flows: scan a spool tag to install it (zone check against the plan); a cable pulling list per zone with metres entered on completion; an equipment installation checklist (foundation, alignment values, connections).

### 6.4 KPIs (Phase 4)

- spools installed and cable metres pulled per week, per zone and system
- pre-outfitting ratio: share of spools and equipment installed in blocks before erection (cheaper than after)
- equipment overdue for preservation

### 6.5 Imports (Phase 4)

Zones, systems, equipment list, spool list (from the piping isometrics), cable schedule — all through `import.entities` with sample files.

### 6.6 Built in Phase 4

**Phase 4a — zones, systems, equipment with preservation**

- **Tables:**
  - `sb_zones` with the `sb_zone_hull_units` pivot, `sb_systems` and `sb_equipment` as specified;
  - equipment also records `installed_at`, set the first time it reaches installed, and `preservation_task`, the round to do;
  - `sb_equipment_preservations` logs every preservation round;
  - codes are unique per project.
- The system model is `ShipSystem`, because `System` collides too easily. The `system_id` columns from Phase 3 (issue links, inspection requests) stay plain indexed columns: adding a foreign key to an existing column isn't portable across PostgreSQL and SQLite.
- **Trees:** zones and systems are small trees, sent whole in depth-first order. A parent can't be the node itself or below it, and deleting a node soft-deletes its subtree.
- **Preservation:** due every `preservation_interval_days` from the last round. Equipment that has arrived but was never preserved is due on its arrival day. Nothing is due while ordered or once commissioned, and the **Equipment** tab counts what is overdue (the Phase 4 KPI).
- **Changed from the plan:** vendor documents and certificates are **attachments** on the equipment, not `EngineeringDocument` rows. That model only attaches to a fixed list of core owners, so using it would need a core change.
- **Pages:**
  - project tabs **Zones**, **Systems** and **Equipment**: server-paginated, with next status, preservation rounds, and documents;
  - the **system page** (`/systems/{system}`), the completion overview: subsystems and the equipment of the whole subtree with installed progress. Phase 4b adds spools and cables.
- **Imports:** zones (parents first; `units` lists the hull units a zone spans), systems, and the equipment list.
- **Demo data:**
  - NB-118 is in outfitting: engine room, holds and tanks spanning their blocks, and SFI systems 60/72/80/87 with their subsystems.
  - Its 11 pieces of equipment are spread from ordered to connected. The main engine and both ballast pumps are overdue for preservation, and the ballast water treatment system is owner-supplied and still on order.
  - NB-119 has the same systems, with its long-lead equipment ordered.

**Phase 4b — pipe spools, cables, installation checklist, quantity-fed progress**

- **Tables:**
  - `sb_pipe_spools` and `sb_cables` as specified; numbers are unique per project (partial indexes).
  - Spools also record `pressure_tested_at`, `installed_at` and `installed_by_id`.
  - Cables time each step: `pulled_at`, then `from_terminated_at` and `to_terminated_at` (the plan's single `terminated_at` is split by end), `tested_at`, `connected_at`.
  - `sb_weld_joints.spool_id` links pipe welds to their spool.
  - `sb_work_packages` gains `quantity_source`, `quantity_auto_planned`, `zone_id` and `system_id`.
  - `sb_equipment.install_checklist` (json) holds the installation checklist.
- **Spool rules** (`SpoolService`): one status at a time, each with its check.
  - **NDT accepted** needs every weld joint of the spool accepted, and at least one joint. A spool with no welds recorded is missing data, not weld-free.
  - **Pressure tested** needs a test pressure.
  - **Installed** only from delivered, in the planned zone or a compartment below it.
  - A joint that leaves "accepted" (a rejected examination, a new joint) sends an NDT-accepted spool back to welded and clears its pressure test, unless the spool is already installed.
  - **Decision:** pipe welds stay on the weld map of a hull unit, so `hull_unit_id` stays required on weld joints. A spool's welds are recorded on the unit it is pre-outfitted in, or the unit of its zone, and linked by `spool_id`. That keeps NDT selection, the welder checks and the 3c reports unchanged.
- **Cable rules** (`CableService`):
  - The pulled length can be re-entered until the first end is terminated.
  - The ends are terminated one at a time. `terminated_from` means one end is done, whichever it is; `terminated_to` means both.
  - The insulation test needs both ends terminated and at least 1 MΩ. A lower reading is refused and nothing is stored; the fault is found and the cable is tested again.
  - Connected needs a passed test.
- **Equipment installation checklist** (`EquipmentInstallService`):
  - **foundation** opens "installed", **alignment** opens "aligned" (its measured values are required), and **connection** opens "connected".
  - Each entry records who did it and when, and can be cleared.
  - **Decision:** the check guards the yard's "next status" step. A planner editing the record, or an import, sets the status as given, so data can still be corrected.
- **Quantity-fed packages** (`QuantityFeedService`, §6.2):
  - A package measured by quantity can name a source: spools installed, cable metres pulled, cable ends terminated or equipment installed. It is scoped to a zone and/or system, each with its subtree.
  - Saving a spool, cable or equipment record refreshes the fed packages of its project. The unit is set by the source.
  - Left empty, the planned quantity is the whole scope (`quantity_auto_planned`) and keeps following it as records are added.
  - **Decision:** a cable's pulled metres count fully in every zone on its route. The zone's planned metres are counted the same way, so the percentage stays honest.
  - A source on a package not measured by quantity is dropped.
- **Pages:**
  - project tabs **Spools** (with `?system=` for a system's subtree), **Cables** and **Outfitting**;
  - the **cable pulling list** per zone (`/cables/pulling?zone=`), listing cables routed through the zone or a compartment below it, still to pull first, with metres entered on the line;
  - the **spool station** (`/spool-station`): scan the spool, then the zone. A number used in two projects offers a choice;
  - the equipment panel gains the checklist;
  - the system page gains its spools and cables;
  - the weld map gains a spool column and field.
- **Outfitting KPIs:**
  - spools installed and cable metres pulled per week over the last twelve weeks, as two single-series charts (counts and metres don't share an axis);
  - spools, cable metres, cable ends and equipment per zone and per system;
  - the **pre-outfitting ratio**: of the spools and equipment installed in a hull unit, the share installed before that unit was erected (or while it still isn't);
  - preservation overdue;
  - the fed work packages.
- **Imports:**
  - the spool list;
  - the cable schedule. Each end is an equipment tag when one matches, otherwise a free-text location; the route is zone codes separated by `>` or commas, each one checked;
  - the weld joint import gains a `spool` column.
- **Demo data (NB-118):**
  - **Spools:** fuel oil and ballast spools, three of them pre-outfitted in B110 before it was erected and more installed on board since. 721-FO-001-S03 is delivered and waiting at the spool station for zone ER-FL2. 801-BW-001-S04 is held at "welded" by a weld still waiting for UT. The bilge spools are still in the shop.
  - **Cables:** the generator cables are tested and connected, the pump cables are pulled or terminated, and the rest are on the ER-FL2 and ER-TT pulling lists.
  - **Equipment:** installed equipment has its checklist filled in.
  - **Fed packages:** pipe installation and cable pulling in the engine room, and cable termination for system 87.

---

## 7. Phase 5 — commissioning and delivery

Depends on Phase 4 (systems, equipment, spools, cables) and Phase 3 (inspection requests and parties).

### 7.1 Tables

**`sb_test_procedures`** and **`sb_test_procedure_items`**

| Column | Type | Notes |
|---|---|---|
| `code`, `revision`, `title` | string | |
| `stage` | enum `mc_check`, `harbour_test`, `dock_trial`, `sea_trial`, `inclining` | |
| `system_kind` | string nullable | e.g. "Fuel oil transfer"; suggests the procedure for matching systems |

Items: `sort_order`, `description`, `acceptance_criteria`, `value_type` (`boolean`, `number`, `text`), `unit`, `min`, `max`, `witness_owner`, `witness_class` (bool).

**`sb_tests`** and **`sb_test_results`**

| Column | Type | Notes |
|---|---|---|
| `project_id`, `system_id` | FK | |
| `procedure_id`, `procedure_revision` | FK / string | frozen at creation |
| `campaign_id` | FK nullable | dock or sea trial campaign |
| `planned_at`, `started_at`, `finished_at` | datetime nullable | |
| `status` | enum `planned`, `ready`, `in_progress`, `passed`, `passed_with_punch`, `failed` | |
| `inspection_request_id` | FK nullable | witnessing by class/owner through the Phase 3 request flow |

Results, one per item: `value`, `is_passed`, `comment`, `recorded_by_id`, `recorded_at`.

**Readiness rule.** A test can move to `ready` only when its system has no open category-A punch items, every spool is `pressure_tested` or beyond, every cable is `insulation_tested` or beyond, and every equipment item is `connected` or beyond. The page lists exactly what is still missing.

**`sb_punch_items`**

| Column | Type | Notes |
|---|---|---|
| `project_id` | FK | |
| `punch_no` | string | partial unique per project |
| `system_id`, `zone_id`, `test_id` | FK nullable | |
| `category` | enum `A`, `B`, `C` | A: before test or mechanical completion; B: before delivery; C: may stay open at delivery with owner agreement |
| `description` | text | photos as `Attachment` |
| `raised_by_party` | enum `yard_qc`, `owner`, `class` | |
| `responsible_trade_id`, `contractor_company_id` | FK nullable | |
| `due_date` | date nullable | |
| `status` | enum `open`, `cleared`, `verified`, `closed` | cleared by the yard, verified by the raising party |

**`sb_system_completions`**

| Column | Type | Notes |
|---|---|---|
| `system_id` | FK | |
| `stage` | enum `mechanical_completion`, `commissioned`, `handed_over` | unique with `system_id` |
| `signed_yard_by_id`, `signed_owner_by_id` | FK nullable | |
| `signed_at` | datetime | |

Mechanical completion requires no open category-A punch items for the system. Commissioned requires every test of the system `passed` or `passed_with_punch`.

**`sb_trial_campaigns`** — dock trial and sea trials: `project_id`, `kind` (`dock`, `sea`), `planned_start`, `planned_end`, `actual_start`, `actual_end`, `notes`. Its tests are the trial items (speed trial, endurance, crash stop, turning circle, anchoring, steering gear, noise and vibration).

### 7.2 Delivery dossier

`DeliveryDossierService` builds a ZIP with an index PDF (dompdf, already a dependency) and these sections:

1. steel certificates per hull unit (Phase 2B backward traceability)
2. WPS list, welder list with qualification scopes, NDT summary and reports (Phase 3)
3. dimensional control reports (Phase 3)
4. inspection requests with every party's sign-off (Phase 3)
5. equipment list with serial numbers and vendor certificates (Phase 4)
6. test records and system completion certificates (Phase 5)
7. punch list at delivery (open category-C items with owner agreement)

Setting the project's `delivery` milestone `actual_date` requires every system `handed_over` and no open A or B punch items.

### 7.3 Pages (Phase 5)

| Page | Route |
|---|---|
| Test procedures | `/admin/shipbuilding/test-procedures` |
| Commissioning board | `/admin/shipbuilding/projects/{project}/commissioning` — systems × stages matrix with readiness |
| Test execution | `/admin/shipbuilding/tests/{test}` — tablet-friendly item entry, witness sign-off |
| Punch list | `/admin/shipbuilding/projects/{project}/punch` — walk-down capture with photos, filters by category, system, party |
| Trials | `/admin/shipbuilding/projects/{project}/trials` |
| Delivery dossier | `/admin/shipbuilding/projects/{project}/dossier` — section completeness and download |

### 7.4 Built in Phase 5

**Phase 5a — test procedures, system tests, readiness, punch list**

- **Tables:**
  - `sb_test_procedures` (code + revision unique, partial) and `sb_test_procedure_items` as specified;
  - `sb_tests` and `sb_test_results`, `sb_punch_items`;
  - the trial campaigns (`campaign_id`) come with Phase 5b.
- **Test model:** `SystemTest`, so it can't be confused with test-framework classes.
- **Frozen procedures:** creating a test copies the procedure's code, revision, title and stage, and **every item** into its results.
  - Editing a procedure never changes a test already planned or run.
  - "New revision" copies the procedure into the next revision (A → B, 1 → 2) and retires the old one.
- **Witnessing (decision):** a procedure may name an **ITP item**; "Call witnesses" then raises a Phase 3 inspection request for the system.
  - The request uses the ITP item's parties and notice period, the test's planned time (or the earliest the notice allows), and links back to the test.
  - Witnesses sign through the existing inspection flow, the portal included.
  - The items' owner/class witness flags show where on the test each party is expected; they don't create requests of their own.
- **Readiness rule:** exactly as specified, over the system and its subsystems.
  - The test page lists each missing item (category-A punch item, spool, cable, equipment) with a link.
  - "Make ready" refuses while anything is outstanding.
- **Results:**
  - **Yes/no** passes on yes.
  - **Number** passes within its limits; one limit alone is enough.
  - **Text** passes when the tester says so.
  - Entered one by one on the tablet page, over JSON, so the page never reloads mid-test.
- **Finish:**
  - needs every result, and (when witnesses were called) every called party's signature;
  - **failed** when any item failed or any witness rejected;
  - **passed with punch** when punch items raised on the test are still open;
  - otherwise **passed**.
  - A pass marks the system's installed spools **system tested**.
  - A failed test is repeated as a new test from the procedure's current revision (`retest_of_id`).
- **Punch list:**
  - numbered PL-0001… per project, or given;
  - photos are attachments, and the phone's camera opens from the page;
  - open → cleared (with what was done) → verified → closed. "Send back" returns a cleared item to open with the reason.
  - **Decision:** in the admin anyone with the shipbuilding tab acts for the yard. In the **portal**, owner representatives and class surveyors raise items in their own party's name and verify or send back only what their party raised.
- **Pages:**
  - **Test procedures** (`/test-procedures`) with their items and revisions;
  - project tabs **Tests** (with readiness at a glance) and **Punch list** (filters by category, system subtree, party, status; open-A/B/C, awaiting-verification and overdue counts);
  - the **test execution page** (`/tests/{test}`);
  - the portal project page gains the party's punch items;
  - the Shipbuilding home gains an *Outfitting and commissioning* section (spool station, test procedures).
- **Demo data (NB-118):**
  - **Procedures:** the mechanical completion check, and the harbour tests for fuel oil transfer, generators and shore connection, the last three witnessed through `ITP-COMM`.
  - **Tests:**
    - propeller and shafting passed its check;
    - the new **876 Shore connection** system (box and cable, all connected) failed its harbour test on phase rotation;
    - the retest is in progress, witnesses called and yard QC signed;
    - the generator and fuel oil transfer tests are planned. Their readiness shows generator No. 2 not connected, its open A item, and the pump cables still to test.
  - **Punch items:** six across A/B/C. One is cleared and waiting for the owner (maria.lund) to verify it in the portal, and one is overdue.

**Phase 5b — system completion, trials, delivery dossier**

- **Tables:**
  - `sb_system_completions` (one row per system and stage, partial unique);
  - `sb_trial_campaigns`, and `sb_tests.campaign_id`;
  - `sb_punch_items.owner_agreed_at` / `owner_agreed_by_id`, for category C at delivery.
- **Signatures (decision):** the plan's `signed_yard_by_id`, `signed_owner_by_id`, `signed_at` become a yard signature and an owner countersignature, each with its own time. A stage counts only once both have signed.
  - The owner countersigns in the **portal**, or the yard records the owner's paper signature (`owner_on_behalf`).
  - Withdrawing a stage soft-deletes it. That is refused while a later stage is signed on the system, or on a subsystem relying on it.
- **Coverage (decision):** a stage signed on a system covers its subsystems, and the rules are checked over the subtree. One signature for "72 Fuel oil systems" therefore completes 721 and 722, while each subsystem can still be signed on its own first.
- **Rules:**
  - **Mechanical completion:** no open category-A punch items.
  - **Commissioned:** mechanical completion covered, plus at least one test, every test passed or passed with punch. A failed test that was retested counts by its retest.
  - **Handed over:** commissioned covered.
  - When "commissioned" completes, the system's connected equipment becomes **commissioned**.
- **Trials:** a campaign is a dock trial or the sea trials, with planned and actual dates; its status is planned, under way or completed.
  - Its trial items are ordinary system tests (readiness, results, witnesses, retests), limited to procedures of the matching stage.
  - **Decision:** the inclining test goes with the dock campaign, since it is done at the quay. Ship-level items (speed, crash stop …) run on a system for the whole ship (the demo uses SFI group *1 Ship general*).
- **Delivery rule** (`DeliveryDossierService::deliveryProblems`): every system handed over (or covered), and no open A or B punch items.
  - **Decision:** an open C item also needs the owner's agreement, recorded in the portal or on the punch list. "May stay open with owner agreement" is then on record, not assumed.
  - The rule guards the `delivery` milestone's **actual date** on the model, like the steel-release guard, so it holds for every path that sets it.
- **Delivery dossier:** one ZIP:
  - `00-index.pdf` (dompdf) with a completeness table and the seven sections as tables;
  - `01-steel-certificates/<unit>/`, `02-welding/ndt-reports/` and `05-equipment/<tag>/`.
  - Each section reports its gaps, for example lots without a certificate scan, equipment without a serial number or documents, tests not passed, inspections not signed, and C items without agreement.
- **Pages:**
  - project tabs **Commissioning** (systems × stages, with tests, open A/B/C, and sign / countersign / withdraw), **Trials** and **Dossier** (completeness, delivery blockers, download);
  - the portal gains the owner's completions to countersign and the C items to agree to.
- **Demo data (NB-118):**
  - **Completions:** propeller and shafting is mechanically complete (owner countersigned in the portal). The shore connection waits for the owner's countersignature (maria.lund).
  - **Trials:** the dock trial (main engine, inclining test) and the sea trials (speed, endurance, crash stop, turning circle, anchoring, steering gear, noise and vibration) are planned campaigns with their trial items.
  - **Dossier:** the page lists what is still open.

---

## 8. Testing

Per CLAUDE.md, for every new endpoint and service:

- happy path; validation 422; guest → redirect/401; wrong role → 403; tenant isolation (another tenant's project is invisible);
- soft deletes asserted with `assertSoftDeleted`, including cascades (project → milestones, packages, reservations; hull unit → subtree);
- domain edge cases:
  - dependency cycles rejected; cross-project dependencies rejected;
  - critical path on a small known network (expected float per package);
  - dock fit: vessel too long, too wide, too deep; overlapping confirmed reservations; assembly-area capacity sum;
  - crane lift over capacity;
  - re-parenting a hull unit rewrites the subtree path; a unit cannot become its own descendant;
  - nest cut with a plate of the wrong grade or thickness, or a plate on hold, is rejected;
  - forward and backward heat traceability on seeded data;
  - qualification status: valid, expiring, expired, missing document;
  - erection out of sequence rejected; drawing revision release flags parts and blocks packages with cut parts;
  - weld record rejected for each scope mismatch (process, joint type, material group, thickness, position), for an expired qualification, for lapsed continuity, and for a quarantined consumable lot;
  - NDT reject → joint in repair, blocking issue, sampling extension proposal;
  - dimensional point out of tolerance → blocking issue on the erection package;
  - inspection request inside the notice period rejected; hold-point issue closes only when every hold party accepts; a surveyor cannot see another project;
  - spool cannot reach `ndt_accepted` with an unaccepted joint; quantity progress from installed spools and pulled cables;
  - test readiness lists every missing prerequisite; mechanical completion refused with an open A punch item; delivery refused with open A/B items;
- import tests with the sample files.

The existing **Commercial shipyard** example company (`ShipyardDemoSeeder`) grows with every phase, so each new page has realistic data and the generic demo tests keep covering it.

---

## 9. Open decisions

| # | Decision | Proposed default |
|---|---|---|
| 1 | Offline capture on tablets | Phase 1–2B online kiosks; evaluate `mobile/` offline queue separately |
| 2 | Workforce module (skills, crews, certificates) | **Decided:** trades and qualifications in the shipbuilding namespace (§2.3) |
| 3 | Planner role | Add once the yard's roles are known |
| 4 | Planned-hours curve | Linear spread first; S-shaped curve per stage later |
| 5 | Work packages excluded from `work_orders_all` | Yes, via a `where` on the shape, once the server-paginated list exists |
| 6 | CAD and nesting software | Neutral CSV/Excel imports until chosen |
| 7 | Units for weights | Tonnes for units and packages, kilograms for parts, consistently |
| 8 | Class society and welding standard | **Decided (Phase 3a):** ISO 9606-1 for welders, ISO 15614-1 for PQRs, ISO 15609-1 for WPS, ISO 4063 processes, ISO/TR 15608 material groups, ISO 6947 positions. The class society is free text per PQR and WPS (the demo uses DNV). Scope matching is strict; see §5.5 |
| 9 | Surveyor and owner access | **Decided (Phase 3d): both.** They log in with the Surveyor / Owner representative roles to a separate portal and sign their own party. For parties who sign on paper, the yard records their result on their behalf, flagged as such |
| 10 | Numbering conventions | SFI for systems assumed; weld joint, zone, spool and cable numbers imported as given |
| 11 | NDT sampling extension rule | Two extra joints per reject, same welder and WPS; configurable per project |

---

## 10. Delivery order

1. Phase 0a: `ShipbuildingServiceProvider`, folders, routes file, migrations folder, `shipbuilding` tab, menu group and landing page.
2. Phase 0b: `ServerTable` component and paginated endpoint pattern.
3. Phase 0c: trades, worker profiles, qualification types, worker qualifications, expiry alerts.
4. Phase 1a: vessel types, vessels, projects, milestones (CRUD, pages, tests, imports).
5. Phase 1b: work packages + dependencies + critical path + Gantt; job card hook.
6. Phase 1c: facilities, reservations, facility planner.
7. Phase 1d: progress calculations (incl. quantity method), weekly snapshots, trade loading, project dashboard.
8. Phase 2B-a: unit levels, hull units, explorer, parts, imports.
9. Phase 2B-b: steel specs, steel lot details, receiving rules.
10. Phase 2B-c: nests, nest parts, remnants, cutting station flow, forming.
11. Phase 2B-d: traceability service and page, erection sequence, drawing register and change impact, KPIs.
12. Phase 3a: WPS, PQR, welder scopes, continuity.
13. Phase 3b: weld joints, weld records with qualification check, weld map.
14. Phase 3c: NDT requests and results, dimensional control, issue links.
15. Phase 3d: ITP templates, inspection requests, hold points, surveyor and owner roles.
16. Phase 4a: zones, systems, equipment with preservation.
17. Phase 4b: pipe spools and cables, quantity progress feeds, operator flows.
18. Phase 5a: test procedures, tests, readiness rule, punch list.
19. Phase 5b: system completions, trial campaigns, delivery dossier.

Each step is a separate pull request against the `shipbuilding` branch, with its migrations, Form Requests, tests, translations (en and pl) and a `CHANGELOG.md` entry.
