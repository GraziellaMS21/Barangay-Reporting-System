# Current Implementation State & Code Gap Analysis

This document provides a code-verified audit of what is currently implemented, partially built, and pending in the repository against the authoritative master specification [**`docs/BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md`**](BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md) (`2026-11-28`).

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

### Verification notes from the adoption session (not the TR6.1 audit deliverable; TR6.1 has not been started)

> [!NOTE]
> The following items were verified during the Member 3 Step 2–4 adoption session on `feature/member-3/tr6-tr7-system-administration-agency-workflow` (HEAD `6598f66`). This is not a TR6.1 audit deliverable. The TR6.1 audit (`[AUDIT FIRST]` gate) has not been started.

- **Permission slugs (Confirmed, commit `6598f66`):** 22 permission slugs confirmed in `RequiredDataSeeder.php` L33–L54 (`$permissions` array).
- **Role presets (Confirmed, commit `6598f66`):** 6 presets confirmed in `config/permission_presets.php`: `staff_full` (19 permissions), `case_encoder` (5), `reports_analyst` (3), `case_reviewer` (5), `vaw_focal` (5, identical slugs to `case_reviewer`), `minor_kagawad` (3).
- **Referral follow-up interval (Confirmed, commit `6598f66`):** `config/reports.php` L16: `'follow_up_days' => 3`. Decision 67 (C5, `2026-11-22`, `docs/DECISIONS.md` L251–255) records the deliberate change from 7 to 3 days.
- **Referral transition (Confirmed, commit `6598f66`):** `ReferralService::close()` transitions parent concern `referred -> in_progress` when `outcome === 'resolved'` (guarded by `canTransition()`). `Agency\ReferralController@update` L146 delegates to `ReferralService::close()`; the controller does not independently transition the `Report`. Consistent with the description in `CURRENT-STATE.md` TR3.6 (L184), which states that the closure delegates to `ReferralService::close()` and transitions the concern to `in_progress`.
- **Agency role and `office_id` (Confirmed, commit `6598f66`):** `'agency'` defined as `UserRole::AGENCY` constant at `app/Support/UserRole.php` L11. `users.office_id` added as a nullable FK to `offices` at `database/migrations/2026_11_22_000101_update_users_table_for_phase0.php` L15.
- **AI/PII — open TR6.1 audit item (Partially confirmed):** `GeminiService.php` L155–171 (read this session): sends `$report->description` and category `answers` to the Gemini API in the report triage path; no sanitization confirmed in the read range. `VoiceAnalyzeService::analyze()` sends audio bytes at `VoiceAnalyzeService.php` L127; other call sites not reviewed (`VoiceAnalyzeService.php` L200–553 unread). `GeminiService.php` beyond L171 unread. This is listed as an open finding for the TR6.1 audit, not a conclusion.

---

## 8. Documentation Reconciliation Changelog

- **`2026-11-28` (Master Specification Adoption & Reconciliation)**:
  - Established [`docs/BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md`](BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md) as the authoritative master specification across root and `docs/` files while keeping instructions tool-independent.
  - Corrected `TR2.5` vs `TR3.4` geographic verification attribution, restored `TR3` roadmap status to **Reopened — Pending User Acceptance**, repaired control-character corruption in the `TR4.2` section above, annotated branch-only onboarding docs, and recorded verified code-vs-spec formal-record and navigation discrepancies without modifying application code.

- **`2026-11-28` (TR6–TR7 Step 4 Documentation Reconciliation — Member 3, branch `feature/member-3/tr6-tr7-system-administration-agency-workflow`, HEAD `6598f66`)**:
  - `docs/PROJECT.md`: Corrected stale `ReferralService::close transitions referred -> resolved` (L275) to `referred -> in_progress [IMPLEMENTED]` with `canTransition()` guard note. Updated `21 Granular Permissions & 4 Presets` (L85) to `22 Granular Permissions & 6 Presets`. Evidence: `ReferralService.php` L229–238; `RequiredDataSeeder.php` L33–L54; `config/permission_presets.php`.
  - `docs/TEAM_WORKSTREAMS.md`: Annotated `21 built slugs` (L207) as `(historical; currently 22)` and preset list as `(historical list of 4; currently 6 presets, adding vaw_focal and minor_kagawad)`. Removed stale per-preset permission counts.
  - `docs/DECISIONS.md`: Added `[!NOTE]` block after the 2026-11-18 summary table annotating two superseded items: follow-up default (7 → 3 days per Decision 67, `docs/DECISIONS.md` L251–255) and "agencies have no accounts" (superseded; evidence: `app/Support/UserRole.php` L11, `database/migrations/2026_11_22_000101_update_users_table_for_phase0.php` L15).
  - `docs/CURRENT-STATE.md`: Added adoption-session verification notes to § 7 (not a TR6.1 audit deliverable; TR6.1 has not been started).
  - No application code, migrations, seeders, config, or the master specification were modified.
