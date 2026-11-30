# Current Implementation State & Code Gap Analysis

Concern submission no longer starts Gemini screening automatically. Staff can select Start AI Analysis in the review workspace for pending reports, or review manually; duplicate detection still runs after submission. Previously completed AI results remain available. Automatic AI emergency and photo mismatch screening now occurs only after staff initiate analysis, while resident-declared emergency handling remains in place. This change supersedes earlier descriptions of automatic AI processing and needs master-specification reconciliation.

The concern review Route & Assign interface uses committee wording for internal destinations. Its assignee selector filters active staff by the selected internal committee and suggests its active default assignee; the review service checks membership and retains reassignment reason and history controls. External referral follow-up owners remain separate. The behavior has not yet been verified in a browser.

At the user's request, the concern review form no longer asks for an AI classification override reason or a staff jurisdiction assessment. Classification overrides can be saved without a reason; existing review audit logging and previously recorded jurisdiction assessments are retained. The jurisdiction assessment is no longer editable from this form. This changes the earlier FC2.1 safeguards and leaves a discrepancy with the master specification's jurisdiction and reason requirements pending reconciliation.

The blotter, complaint, case, party, personnel, and referral directories use compact filter toolbars; the Partner Agencies KPI cards were removed while its status tabs remain. Browser layout verification is pending.

Concern Intake uses a shared card for stage navigation, a compact search and quick-filter toolbar, bulk controls, and the queue table. Search submits after a short pause; detailed filters remain available in the popover. The phone report and full review workspace still open as pages; the requested phone modal and review drawer remain outstanding.

Fresh demo seeding creates at most ten concerns: four intake examples, up to four referral examples, and two concerns linked to complaint/blotter demonstrations. Existing records are not removed when seeders are rerun; the additional staff and resident lifecycle demo scenarios are no longer seeded.

The admin dashboard no longer displays the report filter form. Existing dashboard query parameters can still filter concern figures when supplied in the URL; formal case figures remain all-time visible cases.

The admin dashboard now groups filtered concern counts and all-time visible formal case counts into four executive cards, with explicit record-type and filter-scope labels. The attention count combines the existing deduplicated concern count with overdue cases; case priority is not classified. A compact status list and action queue replace the previous KPI cards. These totals count records, including linked concerns and cases separately; the settlement average remains the formal-case average. Dashboard feature verification currently has three failing assertions after the layout change; browser verification remains outstanding.

Concern Intake no longer displays the Active Workload summary above the report queue.

The shared barangay dashboard route resolves staff content before running admin analytics. Permission priority is Intake Desk, Lupon Case Desk, Oversight, Office Staff, then a minimal dashboard. Office dashboard queries use the signed-in user's office, and Oversight presents totals and status charts without write actions.

Barangay login and the sidebar brand use the permission-filtered navigation configuration to choose a landing page. Staff with dashboard access share the staff dashboard, and agency users land in the referral inbox. Intended module URLs are accepted only when they match an allowed navigation destination. Record-specific links fall back to the portal landing page. Standalone concern, Blotter, and case CSV exports require the existing export permission.

The staff review map shows the original resident pin over the same provisional Calarian outline and Purok boundaries used on the resident form. Location & Jurisdiction displays the GIS result alongside the staff assessment. Outside or uncertain staff assessments require justification.

FC2.1 simplifies the staff Review & Triage panel. The two-column Evidence and review layout remains, with one AI analysis summary and a Location & Jurisdiction section. The classification reason appears for changes to concrete AI recommendations, and the jurisdiction justification appears for outside or uncertain assessments. Server validation and audit behavior remain authoritative.

Admin concern review checks for queued Gemini results with a bounded polling loop. If analysis is still pending when the polling budget expires, the spinner gives way to manual review guidance. Reloading checks for results again. Database queue deployments need a running Laravel queue worker to process report screening.

Admin navigation uses a progress bar in the header during Turbo page visits. Turbo form submissions from the main admin content show a loading overlay confined to that content; the header and sidebar remain outside the overlay. This does not cover asynchronous button actions that do not submit a Turbo form.

Admin layout containment work started on `dev` at `9f18d56` (2026-11-30): staff content now reserves space when the desktop sidebar expands, admin pages use a light canvas, content children can shrink within the shell, and shared tables scroll inside their card wrappers. Concern Intake has a minimum desktop table width with fixed action space; user actions use a consistent Edit plus More menu. Settings, numbering, fiscal-year and response-template pages use the available content width, and native dialogs are centered and viewport-bounded. The legacy response-template seeder populated `name` but not nullable `title`; the list and edit form fall back to `name` for existing rows, while new seeded rows receive a title.

**Layout regression verification (2026-11-30):** Focused suites passed for Concern Intake (8 tests / 57 assertions), fiscal years (8 / 22), personnel, party directory and legacy imports combined (14 / 136), the response-template-specific test (1 / 11), and NumberingService/AdminSettings (12 / 120). The report queue suite also passed its load/index coverage. The user and settings management groups had 3 unrelated failures among 20 tests: one password-change redirect assertion expects `/admin` while current portal navigation redirects to `/`, and two numbering assertions disagree with current numbering values/validation. These were not changed as part of this layout task. Full Pint reported 16 existing style violations outside the changed seeder; the seeder-specific Pint check passed. `node --check resources/js/app.js` and `git diff --check` passed. No browser automation package or browser control tool is available, so none of the requested viewport screenshots or visual assertions were performed. See [TESTING.md](TESTING.md) for command-level detail.

## Verified Dev Audit Snapshot (2026-11-30)

The latest comprehensive implementation and integration audit was conducted on `dev` at `60ed46caa7a508bfcda2e4e3583847543db39da1`. At audit start the working tree was clean; after fetch, local `dev` matched `origin/dev` at 0 ahead / 0 behind. The detailed status matrix, confirmed defects, severity, remaining acceptance criteria, and proposed correction sequence are in the **Verified Dev Audit Register** in the Master Specification.

Assessment at the audit baseline: TR1 verified; TR2 prototype with official GIS externally pending; TR3 remains accepted under D-4; TR4 core lifecycle present with critical tracking-authority follow-up; TR5 partial with D-6 enforcement incomplete; TR6 partial with authorization and boundary concerns; TR7 partial with referral lifecycle gaps; TR8 partial with provisional definitions; TR9 incomplete.

Fresh verification produced 648 passed, 10 failed, and 4,373 assertions in an isolated full PHPUnit run. The standard Artisan runner reached PHP's 128 MB limit. Pint identified 14 files. Browser capture was limited to three public pages at a requested 375 px width, with home-page capture timing out. See [TESTING.md](TESTING.md) for detailed classification and caveats.

Historical snapshots and implementation evidence below are retained as dated records and must not be read as current acceptance results.

## FC1.1 Resident Tracking Security (2026-11-30; working tree based on `dev` at `b0ed10b`)

The audited public tracking-code exposure was reproduced and corrected. Public map and nearby responses no longer include a tracking code or resident access credential. The public `BRG-XXXXXX` identifier is now a staff reference only. New web submissions receive a random 256-bit private key; its SHA-256 hash is used for lookup and the encrypted value is available to secure notification links. A valid key authorizes that report in the resident session; tracking details, proof photos, clarification, feedback, confirmation, and reopening require that session. The submission receipt is session-protected and provides the key to guest and anonymous residents. Tracking pages send `Referrer-Policy: no-referrer`.

Historical report rows and status history are preserved, but existing public codes are revoked as credentials and no private keys are backfilled without a safe delivery channel. These residents require verified staff-assisted reissue; a controlled self-service recovery flow remains unimplemented. Staff-entered phone reports are also staff-managed and do not currently issue a resident key. Focused regression results: tracking authorization 5/5 tests (47 assertions), resident lifecycle 14/14 (113), staff pages 9/9 (111), report privacy 27/27 (165), and notification workflow 17/17 (77). Targeted Pint passed; full Pint still reports 14 unrelated files. Full TR9 browser/UAT verification remains open.

This document records a code-verified implementation snapshot against the authoritative master specification [**`docs/BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md`**](BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md). Its original baseline was `dev` at `29b038d` (`2026-11-28`); the branch subsequently advanced to `ae365cd` on `2026-11-29`. A limited Member 4 read-only verification of the latter is recorded in § 7 and is not a full system re-audit.

> [!IMPORTANT]
> **Authority & Current Roadmap Position (`2026-11-28`)**:
> - **Intended Behavior**: [`docs/BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md`](BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md) is the source of truth for intended workflows, terminology, task ownership, dependencies, and approval gates.
> - **Codebase Reality**: Application code on `dev` (`29b038d`) defines what currently exists.
> - **Current `TR1–TR9` Status**:
>   - `TR1`: Complete.
>   - `TR2`: Prototype complete (resident-side only; provisional `calarian_simplified.geojson` and simulated mock Puroks; official Barangay Calarian GIS data remains pending).
>   - `TR3` (Member 1 — Concern Intake & Classification): **Reopened (`TR3.1-R1` through `TR3.8-R1`)**. Member 1's redo implementation (`PR #11`, commit `29b038d`) is merged into `dev`, **pending formal user acceptance of the `TR3` redo exit criteria** (do not describe `TR3` as complete until accepted by the user).
>   - `TR4` (Member 2 — Concern Management): **Gated on `TR3` redo approval**. Existing `TR4.1` and `TR4.2` work is preserved for reconciliation after `TR3` acceptance.
>   - `TR5` (Member 2 — Blotter, Complaint, and Barangay Case Management): Gated on `TR5.1 [AUDIT FIRST]` before schema or workflow changes.
>   - `TR6–TR7` (Member 3) & `TR8–TR9` (Member 4): Follow dependencies and `[AUDIT FIRST]` / `[CONFIRM WITH BARANGAY]` gates in the Master Specification.

---

## 1. Branch Divergence & Integration Status

The project codebase integrates active work on **`dev`** (`29b038d`):

| Branch | State | What is Merged | Snapshot / Suite Notes | Routes |
| :--- | :---: | :--- | :---: | :---: |
| **`dev`** (`29b038d`, Active Integration Baseline) | **Active Baseline** | Phase 0, Phase 0.5, `WS1–WS7`, Users/Roles/Seeders Rework, Resident Portal & Complaint Intake, `TR1`, `TR2` (`TR2.1–TR2.6`), Member 1 `TR3` redo merge (`PR #11`, pending user acceptance), and preserved `TR4.2` assignment foundation. | `306` routes in [`docs/ROUTES.snapshot.json`](ROUTES.snapshot.json); `22` permission slugs; `6` role presets | **306** (snapshot) |
| **`feature/member-2/tr4-tr5-concern-management-formal-records`** | **Member 2 Working Branch** | Branched cleanly from `dev` (`29b038d`) for documentation reconciliation and `TR4–TR5` work. | Matches `dev` (`29b038d`) application code | **306** (snapshot) |
| **`feature/resident-portal-and-complaints`** | **Historical Feature Branch** | Earlier feature branch holding unmerged onboarding audit notes (`docs/ADMIN_FIRST_RUN_GUIDE.md`, `docs/FIRST_RUN_FINDINGS.md`, `docs/ACADEMIC_DOCS_UPDATE.md` — on `feature/resident-portal-and-complaints`; not yet on `dev`). | Historical run: `380 tests` (`378 passed, 2 failed`) | 302 (at branch point) |
| **`main`** (Deployment Baseline) | **Behind `dev`** | **Phase 0, Phase 0.5, and WS1 only** (last merge: `1919a6e`). | 184 tests, 1,374 assertions | 244 |

> [!IMPORTANT]
> **Branch Divergence Detail**:
> The following deliverables are completed on **`dev`**, awaiting final release verification (`TR9`) before merging into **`main`**:
> - **WS2**: Official personnel directory, positions, signatory matrix with `SignatoryResolver`, granular permission presets, and official DILG/KP compliance reports.
> - **WS3**: Legacy Katarungang Pambarangay case docketing (`cases.record_type`: blotter vs complaint, plus `complaint_intakes`), party directory with residency verification, duplicate party warnings, and party merging (scheduled for 3-record reconciliation in `TR5`).
> - **WS4**: Sequential summons without artificial caps, 15-working-day mediation/conciliation countdown (`OverdueService` + `WorkingDays`), hearings calendar, settlement agreement upload, and CFA generation.
> - **WS5**: Partner agency self-registration, admin review/approval, isolated Agency Portal (`/agency/referrals`), private disk file streaming, and referral case attachments (subject to `TR7.1 [AUDIT FIRST]`).
> - **WS6**: Legacy CSV/Excel file import wizard for historical blotter/case records (last 4 years) with column mapping, chunked commit, and batch rollback.
> - **Users/Roles Rework**: Canonical `users.role` restricted strictly to `admin`, `staff`, and `agency` (`personnel` deprecated as a role); `User::position()` relation via `Personnel`; `RequiredDataSeeder` reference isolation (0 users, 0 reports seeded in production); official demo dataset in `DemoDataSeeder`.

---

## 2. Feature Implementation Matrix

| Phase / Module | Verified Code State | Summary of Implementation |
| :--- | :---: | :--- |
| **Phase 0: Setup & Foundation** | **Done** (in `main` & `dev`) | Laravel 13, SQLite/MySQL, Vite, Tailwind CSS v4, Leaflet.js, FontAwesome installed. Foundation tables, core services, permission middleware. |
| **Phase 0.5: Foundation Alignment** | **Done** (in `main` & `dev`) | Aligned schema for working days, CFA number, blotter record type, and 3-day referral follow-up. |
| **WS1: Setup, Fiscal Year & Settings** | **Done** (in `main` & `dev`) | 5-step wizard (`/setup`), fiscal year lifecycle (`active`, `closed`, `locked`), settings manager, calendar holidays, automated backups (`app:backup`), global multi-year search. |
| **WS2: People, Access & Reports Center** | **Done** (in `dev`) | Personnel directory (`/admin/personnel`), positions, signatory matrix (`SignatoryResolver`), 22 permission slugs (including `reports.assign`), 6 presets, DILG compliance reports (`/admin/reports-center`). |
| **WS3: Case Intake & Parties** | **Done** (in `dev`, legacy 2-in-1 `cases` model) | Dispute intake (`record_type`: blotter vs complaint in `cases`, plus `complaint_intakes`), party directory, residency verification, duplicate party checks, party merge (`/admin/parties/{id}/merge`). Reconciling into 3 distinct records (Blotter, Complaint, Barangay Case) is scheduled in `TR5`. |
| **WS4: Summons, Hearings & Deadlines** | **Done** (in `dev`) | Sequential summons, working-day deadlines (15-day mediation + 15-day conciliation), hearings scheduler, amicable settlement recording, CFA & endorsement printables, Secretary dashboard. |
| **WS5: Agency Portal & Referrals** | **Done** (in `dev`) | Outside agency registration with ID upload, admin approval, Agency Portal inbox (`/agency/referrals`), referral case dossier attachments, 3-day follow-up tracking. Subject to `TR7.1 [AUDIT FIRST]`. |
| **WS6 (Stretch): Legacy File Import** | **Done** (in `dev`) | Ingestion wizard for historical records (last 4 years) from CSV/Excel without AI, interactive column mapping, chunked commit, and batch rollback (`/admin/imports`). |
| **WS7: Voice Intake Prototype** | **Phase A, B, C & D Done** (in `dev`) | "Record first, AI fills form" intake (`POST /report/voice/analyze`, `POST /admin/reports/phone/analyze`), verbal/in-browser consent gates, staff-only transcript, PII-free form description, optional category on resident form, and `needs_verification` routing block. |
| **Tasks 8–12 & Patch 2: Resident Portal & KP Complaints** | **Done** (in `dev`) | Resident landing screen (`/`), `/complaint` intake & `/complaint/received`, staff "Pending intake" tab & docketing, unified Hearing-Summons-Service chain, KP official printables with `SignatoryResolver`, and legacy `Community reports` / `Cases & Blotter` sidebar labels (to be aligned with Master Spec labels in `TR3–TR5`). |
| **First-Run Simulation & Onboarding Docs** | **Branch-Specific** | Executed on `feature/resident-portal-and-complaints`; `docs/ADMIN_FIRST_RUN_GUIDE.md` and `docs/FIRST_RUN_FINDINGS.md` are `(on feature/resident-portal-and-complaints; not yet on dev)`. |

---

## 2a. Historical Phase 9–12 Gap Closure Log (`2026-11-19` — Historical Record)

The items in Sections 2a through 5 below record historical Phase 9–12 milestones completed on `2026-11-19`–`2026-11-24` (for example, `Batch 1`'s temporary required-category rule was later superseded by Decision 80 / Phase C making resident category selection optional). Refer to [`docs/WORKFLOW.md`](WORKFLOW.md) and [`docs/BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md`](BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md) for current rules:

### Gap 1: Status Enum Discrepancy [Resolved]
- **Status**: Completed in Task 1 (`on_hold` removed) and Task 2 (`out_of_scope` & `closed` merged into `no_action`).
- **In Code**: [`app/Support/ReportStatus.php`](../app/Support/ReportStatus.php) and [`app/Models/Report.php`](../app/Models/Report.php) define the 12 canonical statuses and 6 reason code constants.

### Gap 2: State Machine Integrity & Public `canTransition()` Method [Resolved]
- **Status**: Completed in Task 3.
- **In Code**: [`ReportStatusService::canTransition(string $from, string $to): bool`](../app/Services/ReportStatusService.php) is implemented, used internally by `transition()`, and covered by unit tests in [`tests/Unit/ReportStatusServiceTest.php`](../tests/Unit/ReportStatusServiceTest.php).

### Gap 3: Database Schema & Migration for `no_action_reason` [Resolved]
- **Status**: Completed in Task 2 (`database/migrations/2026_11_19_000002_replace_out_of_scope_and_closed_with_no_action.php`).
- **In Code**: Dedicated indexed column `no_action_reason` exists on `reports` and string column on `status_logs`. Historical data was migrated to `no_action` with respective reason codes.

### Gap 4: Update Types & Progress Updates [Resolved]
- **Status**: Completed in Task 1 (`waiting_materials` -> `in_progress`) and Task 2 (`cannot_resolve` -> `no_action` with `reason: cannot_resolve`).

### Gap 5: UI Badges & Action Modals [Resolved]
- **Status**: Completed in Task 2.
- **In Code**: [`status-badge.blade.php`](../resources/views/components/status-badge.blade.php) renders `no_action`; [`review-workflow.blade.php`](../resources/views/admin/reports/review-workflow.blade.php) has `#no-action-modal` with reason code dropdown and required explanation; [`resident/show.blade.php`](../resources/views/resident/show.blade.php) displays the No Action notice card.

### Gap 6: New Recovery & Direct Transitions [Resolved]
- **Status**: Completed in Task 4.
- **In Code**:
  - Staff-only recovery `merged -> under_review` implemented with required explanation note, duplicate detachment, and `audit_logs` tracking.
  - Staff-only internal emergency resolution `emergency_flagged -> in_progress` implemented with required note and `audit_logs` tracking.
  - Staff-only direct resumption `no_action -> in_progress` and `no_action -> reopened` implemented with required reason, `audit_logs` tracking, and reason reset.
  - Role enforcement (`role:admin,staff`) verified with negative tests.

---

## 3. Historical Task 5 Verification Snapshot (`2026-11-19`)

- **Historical Snapshot**: `132 tests, 132 passed, 1,041 assertions`, `103 routes` at completion of Phase 9–12 Task 5 (`2026-11-19`), zero orphaned status references (`on_hold`, `out_of_scope`, `closed`).

---

## 4. Historical UI/UX Refactor Progress (`2026-11-19` to `2026-11-24`)

### Batch 0: Staff Bugs and Leftover Wording [Completed — Historical]
- **Status**: Completed (2026-11-19)
- **Delivered**:
  - **Queue Kebab Menu `no_action` Reason Code**: Added dynamic `no_action_reason` selection to row kebab status forms in [`index.blade.php`](../resources/views/admin/reports/index.blade.php).
  - **Comprehensive "Take No Action" Availability**: Updated [`review-workflow.blade.php`](../resources/views/admin/reports/review-workflow.blade.php) so the action button and modal are available on all statuses where `ReportStatusService::canTransition($status, 'no_action')` allows it.
  - **Purged Leftover Legacy Wording**: Removed user-facing "out of scope", "closed", and "on hold" phrases from `index.blade.php`, `review-workflow.blade.php`, `resident/show.blade.php`, and `Report.php`.
  - **Reopen Reason Validation**: Enforced minimum 10-character explanation (`min:10`) in [`TrackController.php`](../app/Http/Controllers/TrackController.php) and [`show.blade.php`](../resources/views/resident/show.blade.php).
  - **Documentation Alignment**: Synchronized [`docs/DATABASE.md`](DATABASE.md) and [`docs/API.md`](API.md).

### Batch 1: Resident Screens [Completed — Historical]
- **Status**: Completed (2026-11-19)
- **Delivered**:
  - **Submit Button Loading State & Double-Click Protection** in [`resident/create.blade.php`](../resources/views/resident/create.blade.php) and server-side 20s duplicate guard in [`ReportController.php`](../app/Http/Controllers/ReportController.php).
  - **Touch Target Accessibility (`>= 44px`)**, bilingual confirmation screen & copy feedback in [`resident/success.blade.php`](../resources/views/resident/success.blade.php), keyboard-accessible star rating, "What Happens Next?" banner, and balanced confirm/reopen cards in [`resident/show.blade.php`](../resources/views/resident/show.blade.php).
  - *(Historical Note: Batch 1 temporarily made Category required; this was superseded on `2026-11-24` by Decision 80 / Phase C making Category optional on the resident concern form).*

### Batch 2: Staff Queue and Review Page [Completed — Historical]
- **Status**: Completed (2026-11-19)
- **Delivered**: Status text badges and `.is-emergency-row` styling in [`index.blade.php`](../resources/views/admin/reports/index.blade.php); inline Category/Urgency review gate hints in `review-workflow.blade.php`.

### Batch 3: Admin Screens [Completed — Historical]
- **Status**: Completed (2026-11-19)
- **Delivered**: Keyboard-accessible dashboard rows in [`admin/dashboard.blade.php`](../resources/views/admin/dashboard.blade.php) and structured key-value summaries with collapsible raw JSON in [`admin/audit-log/index.blade.php`](../resources/views/admin/audit-log/index.blade.php).

### Batch 4: Maps [Completed — Historical]
- **Status**: Completed (2026-11-19)
- **Delivered**: Cooperative map gestures (`setupCooperativeMapGestures`) in [`resources/js/app.js`](../resources/js/app.js) across resident, review, staff, and public maps (`scrollWheelZoom: false`, draggable pin preserved).

---

## 5. Historical Resident & Admin UI Milestones (`2026-11-19` to `2026-11-24`)

- **Batch A (Submission & Lookup Flow)**: Live `#description` character counter, accessible dynamic boolean chips, quick-locate button, anonymous mode accessibility, mobile full-width submit button, `BRG-AB12CD` tracking lookup formatting, and Filipino localization on [`resident/track.blade.php`](../resources/views/resident/track.blade.php).
- **Batch B (Tracking & Verification)**: Visual 4-step progress stepper, before-and-after photo comparison gallery, elevated `needs_info` alert, print stylesheet/slip, and `TrackController::show()` hydration.
- **Batch C (Public Map)**: Interactive category filter pills, Purok quick-zoom selector, enriched marker popups, `EN | FIL` toggle on [`resident/map.blade.php`](../resources/views/resident/map.blade.php), and emergency privacy filtering in [`MapController.php`](../app/Http/Controllers/MapController.php).
- **Category Questions Simplification**: Optional passerby-friendly dynamic questions in [`CategoryQuestionSeeder.php`](../database/seeders/CategoryQuestionSeeder.php), category-specific description placeholders, and unset `"More details"` defaults.
- **Admin Dashboard & Staff Pages Redesign (`2026-11-20`)**: Responsive KPI cards, Chart.js resize handling, compact queue columns, segmented referrals tabs, 3-column category cards, natural-language audit log summaries, and split 2-column review workspace.
- **Users, Roles, Positions & Seeders Rework (`2026-11-24`)**: Canonical roles (`admin`, `staff`, `agency`), `User::position()` via `Personnel`, `RequiredDataSeeder` reference isolation, and `DemoDataSeeder`.

---

## 6. Recent Feature & `TR` Deliverables on `dev`

### Voice Reporting Prototype (`WS7` — Phases A–D) [Completed]
- **Phase A (Shared Backend)**: `VoiceAnalyzeService` and `GeminiService::analyzeVoice()`; `POST /report/voice/analyze` and `POST /admin/reports/phone/analyze`; Philippine phone normalization; `consent_recorded_by` migration; canned mock scenarios.
- **Phase B (Staff "Log Phone Report" UI)**: Record-first intake (`resources/views/admin/reports/phone.blade.php`) with mandatory verbal consent gate and read-aloud script above recorder, preview player, staff-only transcript panel, and `"From recording"` / `"Not provided"` badges.
- **Phase C (Resident Form UI)**: `"Quick report by voice"` strip with explicit consent line, optional category (`category_id` nullable), anonymous contact stripping, and provenance JSON (`report_audios.provenance`).
- **Phase D (Review Page & Exports)**: Provenance chips, `needs_verification` routing block (`POST /admin/reports/{report}/audio/verify`), clean CSV exports without `"Not provided"` strings, and benchmark notes in `docs/ACADEMIC_DOCS_UPDATE.md` `(on feature/resident-portal-and-complaints; not yet on dev)`.

### Resident Portal, Complaint Intake, Unified KP Chain & `TR2` (`TR2.1–TR2.6`)
- **Resident Entry Screen (`resident/index.blade.php`)**: Public landing cards for **Emergency / 911**, **Report a Concern** (`/report` — covering community problems and localized incidents), **File a Complaint** (`/complaint` — separate formal dispute intake), and **Track a Report** (`/track`).
- **Resident Complaint Intake & Acknowledgement (`/complaint`, `/complaint/received`)**: Saves to `complaint_intakes` (`status = 'pending'`); `/complaint/received` shows in-person sworn signing instructions without exposing respondent details or case tracking.
- **Staff Pending Intake Queue & Legacy Docketing**: `"Pending intake"` tab (`/admin/cases?tab=pending_intake`) with `"Docket this"` and `"Redirect/Reject"` actions, unified Hearing-Summons-Service chain, 15-working-day mediation clock (`KatarungangPambarangayService`), and `<x-ui.draft-watermark>` printables wired to `SignatoryResolver`.
- **Navigation Labels (Legacy Task 12)**: `config/navigation.php` currently renders `"Community reports"` and `"Cases & Blotter"` (recorded discrepancy vs. Master Spec labels below).
- **`TR2.1–TR2.3` (Resident Concern Terminology & Step 1 Pre-Submission AI)**: Standardized resident-facing **Report a Concern** labels and added stateless `POST /report/analyze-concern` (`GeminiService::classifyConcernText()`) sending concern description/category context only (zero reporter PII).
- **`TR2.4–TR2.6` (Resident-Side GIS Detection & Provisional Boundaries)**:
  1. Added `puroks.code`, `boundary_geometry`, and `is_active` (`2026_12_03_000001`), pure-PHP Ray-Casting `BoundaryService`, `POST /api/detect-location`, `GET /api/purok-boundaries`, provisional `resources/gis/calarian_simplified.geojson` (`psgc_status: fuzzy`), and `MockPurokBoundarySeeder` (`mock-purok-1`..`7` in `local`/`testing`).
  2. Step 2 of `resident/create.blade.php` renders the **Detected Location Information** card, provisional barangay outline, 7 mock Purok polygons, interactive legend, and bilingual prototype disclosure notices.
  3. Coordinate-to-Purok mismatches are non-blocking and preserved alongside immutable submission snapshots (`resident_purok_id`, `resident_landmark`) for backend Point-in-Polygon detection (`TR2.5`) and staff geographic verification (`TR3.4`; note that `TR2` is resident-side only). **Official Barangay Calarian and Purok boundaries remain pending external barangay verification.**

### Historical Branch-Specific Audit Notes (`2026-11-25`)
- **Historical PHPUnit Run (`feature/resident-portal-and-complaints`)**: `380 tests, 2,489 assertions` (`378 passed, 2 failed` on that feature branch).
- **First-Run & Fresh Install Audit (`on feature/resident-portal-and-complaints; not yet on dev`)**:
  - `F-01` (MySQL column ordering): `2026_11_24_222928_add_mediation_started_at_and_summons_superseded.php` references `->after('first_meeting_on')` before `2026_12_01_400002` adds `first_meeting_on` (SQLite succeeds).
  - `F-02`–`F-10`: Recorded in `docs/FIRST_RUN_FINDINGS.md` and `docs/ADMIN_FIRST_RUN_GUIDE.md` `(on feature/resident-portal-and-complaints; not yet on dev)`.

---

### `TR3.4` Jurisdiction Assessment (`dev`)
- Added `jurisdiction_status`, `jurisdiction_note`, `jurisdiction_assessed_by`, `jurisdiction_assessed_at` to `reports` (`2026_11_28_151321_add_jurisdiction_assessment_to_reports_table.php`).
- Supported values: `within`, `outside`, `uncertain`. `outside` and `uncertain` require justification (`jurisdiction_note`).
- Assessor and timestamp recorded on save (`ReportReviewService::save`).
- Original resident coordinates (`lat`, `lng`) and snapshots (`resident_category_id`, `resident_purok_id`, `resident_landmark`) preserved; operational `purok_id` and `landmark` remain staff-correctable.
- Location and jurisdiction changes audited in `audit_logs` (`action: 'staff_review'`).
- GIS remains advisory; provisional boundaries are not official.

### `TR3.5` Reporter and Incident Information Verification (`dev`)
- Reporter information is displayed as submitted; anonymous reports show no contact details.
- Reporter residence is not assumed from incident Purok.
- Incident details, coordinates, photos, audio, and AI summary are presented for staff review.
- Clarification requests use existing `info_requests` workflow; no fabricated residential information.

### `TR3.6` Staff Decisions, Assignment, and Routing (`dev`)
- Agency portal closure (`Agency\ReferralController@update` with `action_type = 'close'`) delegates to `ReferralService::close()`, which transitions a `referred` parent concern to `in_progress` when `outcome === 'resolved'` so barangay staff still verify completion and attach proof before `awaiting_confirmation -> resolved` (agency closure is not equivalent to barangay-verified resolution; full agency lifecycle audit remains gated by `TR7.1 [AUDIT FIRST]`).
- Internal routing, referral preparation, and clarification workflows remain active.

### `TR3` Re-Audit & Regression Report (`TR3.1-R1` through `TR3.8-R1` — Member 1; Status: **REOPENED — Pending User Acceptance**)

> [!WARNING]
> **Approval Gate (`BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md` § 3.4 & `TR3`)**: `TR3` remains **REOPENED** at the roadmap level until the user formally reviews and accepts the `TR3` redo exit report. Do not describe `TR3` as finalized/accepted or advance dependent `TR4` implementation before user acceptance.

- **Member 1 Recorded Audit & Fixes (`PR #11`, commit `29b038d`)**:
  - Re-audited the Staff Intake and Classification workflow against `BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md`.
  - `DuplicateReviewInterfaceTest.php`: Fixed missing pending count `(X pending)`, standardized `% similarity` indicator, rendered candidate timestamp, and restored explicit `<span class="text-xs text-rose-600 font-semibold">Emergency candidate cannot be selected for merge</span>` notice (`6/6` tests passing, 48 assertions in Member 1's run).
  - Member 1 recorded 15-file `TR3` regression run: `138 tests passed, 887 assertions, 0 failures` (`DuplicateReviewInterfaceTest`, `DuplicateDecisionTest`, `DuplicateServiceTest`, `AsyncDuplicateDetectionTest`, `AsyncReportScreeningTest`, `StaffClassificationOverrideReasonTest`, `StaffJurisdictionAssessmentTest`, `StaffPagesTest`, `ReportQueueTest`, `ReportQueueAndInfoThreadTest`, `ReportPrivacyAndValidationTest`, `ReportProgressUpdateTest`, `StaffCaseManagementTest`, `AdminReportAiFailureVisibilityTest`, `ReportStatusServiceTest`).
- **Exit Gate**: Awaiting user acceptance to unlock downstream `TR4` reconciliation by Member 2.

### `TR4.2` Concern Assignment and Responsibility (`dev` — Existing Work Preserved, Awaiting Reconciliation After `TR3` Acceptance)
- Added `reports.assign` permission (seeded in `RequiredDataSeeder.php`, included in `staff_full` preset; `admin` role bypasses).
- Added `ReportAssignmentService` centralizing validation, permission enforcement, mandatory reassignment reason, and audit logging.
- Added `WorkloadService` for derived staff/office/unassigned active counts (closed statuses excluded).
- Assignment audit actions `assign_report` / `reassign_report` include old/new assignee, office context, actor, timestamp, and reason.
- Assignment establishes responsibility only and **does not** change status; acceptance remains `routed` (internal) / `referred` (external).
- Added `Report::responsibilityState()` and UI badges/workload strip, plus assignment history entries in the report activity timeline.

---

## 7. Verified Spec-vs-Code Discrepancy Summary (`2026-11-28`)

| Area | Current Codebase (`dev` @ `29b038d`) | Intended Master Specification (`BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md`) | Governing Task / Gate |
| :--- | :--- | :--- | :--- |
| **Admin Sidebar Labels** | `config/navigation.php` renders `"Community reports"` (`admin.reports.index`) and `"Cases & Blotter"` (`admin.cases.index`). | Distinguish **Concern Intake (`TR3`)** vs **Concern Management (`TR4`)**, and keep **Blotter**, **Complaints**, and **Barangay Cases** distinct (`TR5`) without renaming underlying routes/tables. | `TR3` / `TR4` / `TR5` |
| **Formal Records Model** | `complaint_intakes` stores pending online requests, while Blotter entries and Barangay Cases share `cases` (`record_type = 'blotter' \| 'complaint'`), and `CaseIntakeController@docket` creates a `BarangayCase` directly at `filed`. | **Blotter Entry**, **Complaint**, and **Barangay Case** are three distinct official records; a Complaint undergoes intake and acceptance before endorsement to a Barangay Case. | `TR5.1 [AUDIT FIRST]` -> `TR5.2–TR5.9` |
| **Concern-to-Formal-Record Handoff** | `CaseController@convertFromReport` redirects to `admin.cases.create?source_report_id={id}`; `ReportStatus` includes `no_action` reason `converted_to_case`. | Endorse concern to **Blotter Intake** or **Complaint Intake** (`Flow S6`) with explicit cross-record links; never auto-create a formal record or treat endorsed concerns as ordinary resolved reports. | `TR5.1 [AUDIT FIRST]` / `TR5.6` |
| **Official GIS Boundaries** | Uses provisional `resources/gis/calarian_simplified.geojson` (`psgc_status: fuzzy`) and 7 simulated `mock-purok-*` polygons in `local`/`testing`. | Replace provisional polygons with verified official Barangay Calarian and Purok boundaries once provided by the barangay. | External GIS dependency (`TR2` / `TR6.3`) |

---

## 8. Documentation Reconciliation Changelog

- **`2026-11-28` (Master Specification Adoption & Reconciliation)**:
  - Established [`docs/BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md`](BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md) as the authoritative master specification across root and `docs/` files while keeping instructions tool-independent.
  - Corrected `TR2.5` vs `TR3.4` geographic verification attribution, restored `TR3` roadmap status to **Reopened — Pending User Acceptance**, repaired control-character corruption in the `TR4.2` section above, annotated branch-only onboarding docs, and recorded verified code-vs-spec formal-record and navigation discrepancies without modifying application code.
