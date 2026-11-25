# Shipbuilding extension — design for Phases 0, 1 and 2B (newbuilding)

Status: **draft for review** · Scope: newbuilding first, repair later · Applies to small and large vessels

This document specifies the first three phases of adapting OpenMES to ship construction:

- **Phase 0 — platform readiness**: changes needed before shipyard data volumes arrive.
- **Phase 1 — shared core**: projects, vessels, milestones, docks and other facilities, work packages with dependencies and man-hour progress. Used by newbuilding now and by repair later.
- **Phase 2B — newbuild product structure**: configurable hull breakdown (blocks), parts, steel traceability, nesting and remnants.

Later phases (welding and qualifications, class inspections, outfitting, commissioning, permits, subcontractor portal, repair specifics, CAD/ERP adapters) are out of scope here, but the model below leaves room for them.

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
| Shipbuilding lists | Never registered in `ShapeRegistry`. Served as Inertia props or JSON with `cursorPaginate()` plus filters (project, hull unit, status, stage, text search). |
| `work_orders_all` | Keep for non-project orders; add a server-side filtered list for project work packages. Evaluate adding `where` to the shape to exclude `sb_work_packages` rows, so the generic admin list stays small. |
| `material_lots` | Same treatment once steel lots grow: paginated list for lots with steel details. |
| Shared list component | A `ServerTable` variant of `ResourceTable` that keeps the same column, filter and selection API but fetches pages from the server. One component, reused by every large list. |
| Live updates for large lists | Optional: subscribe to a per-project channel that only signals "page is stale", and refetch the current page. |

### 2.2 Offline capture — decision needed

The web app is online-only. Steel blocks and tanks block Wi-Fi and LTE. Phase 1 and 2B work only with **fixed kiosks or tablets at block entrances and shop stations**. Real offline capture (queue writes on the tablet, sync on reconnect) is evaluated separately, with the existing React Native app in `mobile/` as the candidate.

### 2.3 Workforce and qualifications

Skills, personnel classes, crews and certifications are **not in this copy of the code**. Their permission tabs (`/admin/skills`, `/admin/crews`, …) exist in `TabRegistry`, but their routes and tables do not. Phases 1 and 2B do not need them. Welder qualifications (Phase 3) do, so before Phase 3 either obtain the upstream workforce module or build qualifications in the shipbuilding namespace.

### 2.4 Fork policy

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

**Change to an existing table** (additive): `workers.contractor_company_id` (FK `companies`, nullable) — marks subcontractor personnel.

### 3.3 Calculations

| Figure | Source |
|---|---|
| Actual hours per package | sum of `employee_activities` durations where `work_order_id` = the package's work order |
| Progress (`steps` method) | completed step durations ÷ total estimated step durations of the work order's batch |
| Earned hours | `budget_hours × progress_pct / 100` |
| Planned hours at a date | `budget_hours` spread linearly over planned start–end (configurable curve later) |
| SPI / CPI | `EV / PV`, `EV / AC` per project and per stage |
| Critical path | forward and backward pass over `sb_wp_dependencies` in calendar days (service `CriticalPathService`); packages with zero float are flagged |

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
| Operator job card | existing operator work order page | extended through the `display.operator.work_order.sections` hook: project, block, drawings, budget vs booked hours |

### 3.5 Imports

Register importers through the existing `import.entities` filter (`AbstractEntityImporter`), so they appear under **Admin → Import** with mapping profiles and sample files:

- vessels
- work packages (with optional predecessor code column)
- milestones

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

---

## 5. Testing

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
- import tests with the sample files.

A `ShipbuildingDemoSeeder` (one small tug and one block-built bulk carrier) gives the pages and tests realistic data, matching the existing demo seeders.

---

## 6. Open decisions

| # | Decision | Proposed default |
|---|---|---|
| 1 | Offline capture on tablets | Phase 1–2B online kiosks; evaluate `mobile/` offline queue separately |
| 2 | Workforce module (skills, crews, certificates) | Needed before Phase 3; obtain upstream module or build in-namespace |
| 3 | Planner role | Add once the yard's roles are known |
| 4 | Planned-hours curve | Linear spread first; S-shaped curve per stage later |
| 5 | Work packages excluded from `work_orders_all` | Yes, via a `where` on the shape, once the server-paginated list exists |
| 6 | CAD and nesting software | Neutral CSV/Excel imports until chosen |
| 7 | Units for weights | Tonnes for units and packages, kilograms for parts, consistently |

---

## 7. Delivery order

1. Phase 0: `ServerTable` component and paginated endpoint pattern; `ShipbuildingServiceProvider`, folders, `shipbuilding` tab.
2. Phase 1a: vessel types, vessels, projects, milestones (CRUD, pages, tests, imports).
3. Phase 1b: work packages + dependencies + critical path + Gantt; job card hook.
4. Phase 1c: facilities, reservations, facility planner.
5. Phase 1d: progress calculations, weekly snapshots, project dashboard.
6. Phase 2B-a: unit levels, hull units, explorer, parts, imports.
7. Phase 2B-b: steel specs, steel lot details, receiving rules.
8. Phase 2B-c: nests, nest parts, remnants, cutting station flow.
9. Phase 2B-d: traceability service and page, KPIs, demo seeder.

Each step is a separate pull request against the `shipbuilding` branch, with its migrations, Form Requests, tests, translations (en and pl) and a `CHANGELOG.md` entry.
