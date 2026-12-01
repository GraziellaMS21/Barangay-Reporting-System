# Current Implementation State & Code Gap Analysis

External agency users land on the Dashboard with metrics and charts for their office’s dispatched referrals. Its Blade view lives at `agency/referrals/dashboard.blade.php`. Agency Reports and internal Reports share the `assignments/index.blade.php` list layout, with separate search queries, result rows, and role scopes.

The blotter, complaint, hearing, referral, user account, and partner agency directories share report queue components for headings, filters, tables, empty results, and pagination. Hearings can be searched by docket, title, or venue. Partner agencies can be searched by office name or code, and registration records by office or representative.

Eligible internal assignees land on `/assignments/dashboard`. Their Reports link opens `/assignments`. Dashboard metrics, charts, and attention rows include only the signed-in user’s assignments even when committee-wide listing visibility is enabled. Weekly and monthly assignment counts use recorded dispatch dates. Average resolution time uses completed reports with both dispatch and resolution timestamps. The internal and agency dashboards share their cards, chart markup, and tables.

Agency referral detail shows a four-stage delivery and resolution pipeline above a sticky Evidence, Timeline, and Messages dossier and a separate tabbed Agency Actions workspace. Evidence shows the referral endorsement and authorized attachments. Timeline includes referral updates and correspondence. Agency Actions follows the assignment action order: Post Update, Mark Resolved, and Return to Barangay, with Place on Hold as an additional action. Both workspaces share their update type and photo inputs. Agency progress and proof photos are private referral attachments in Evidence. Mark Resolved requires a proof photo or a reason, which is recorded in the referral timeline for internal review.

Agency and staff Reports use the admin concern queue’s table, toolbar, mobile row, and pagination styles through a shared Blade layout. Agency results are scoped to the receiving office. Staff Reports lists only the current user’s assignments.

Assigned to me shows the assigned category, committee, urgency, and Purok in the left Evidence tab. It shares the staff incident description and photo and location layout, using assignee-scoped photo URLs. Reporter contact details, restricted recordings, and staff jurisdiction controls remain in staff intake.

Internal assignment history records dispatch, acknowledgement, first progress, resolution proposal, and assignment end. Current assignees can acknowledge from Assigned to me. Acknowledgement is internal, and the assignee work endpoints require current ownership.

Review report Step 3 uses a read-only internal assignment pipeline and assignee feed. The view polls its staff-only monitor for updates and exposes reassignment and verification controls. **Message assignee** opens the coordination thread in the left column. In Assigned to me, **Ask Reporter for More Info** appears in a dedicated resident communication section above the work forms. Resolution proposals require a proof photo or a reason.

The resident AI complaint hint can copy the description, Purok, landmark, and a matching category into the guest session. The complaint form shows the copied narrative and any matching type suggestion, and clears the draft after successful submission. Photos, coordinates, and AI-generated text are outside the handoff.

The Complaints detail page uses the Concern Intake comparison actions for five factual fields. Online complaints keep their existing automatic analysis. Staff can request analysis or retry from any editable intake with enough narrative text. Analysis writes suggestion metadata only. Save Complaint Particulars preserves the original narrative and relief and records final values, staff sources, and draft choices in the audit trail.

The concern review stepper opens from persisted status and review completion. Completed panels are read only. Staff can correct reviewed information with a reason on an open concern, and routing is editable again after Return to staff. For internal routing, **Confirm and continue to Work & Resolve** is available in Route & Assign for eligible concerns, including reviewed concerns awaiting resident clarification. The staff timeline labels private notes separately from public updates.


Internal assignments and external referrals use the agency portal layout and list/detail entry views. Internal concerns retain user-level access and agencies retain office-level referral access, including case referrals. Staff and the current internal assignee can use the private coordination thread with image attachments, unread markers, and a reassignment system entry.


Resident tracking explains the private key and shows recent reports from authorized views in the current session. Older browser-stored public references no longer appear in the lookup form.


Internal committee and Lupon assignees with report access now land in Assigned to me. The workspace scopes report access by assignee and exposes only progress, resolution proposal, and return-to-staff actions. Staff intake and agency access continue through their existing portals. Kagawad Peace and Order retains the case reviewer oversight profile.


General Settings lets administrators select the audited `closure_mode`. The default retains resident confirmation. Staff verification mode exposes staff verification, rework, and direct resolution actions and rejects resident closure actions. Step 2 instructions and Step 3 internal notes are stored separately in the staff timeline. The staff mode reuses `awaiting_confirmation` for For Verification, so switching modes also changes how reports already waiting for confirmation are handled. The staff bell lists recent targeted activity and the Concern Intake queue shows follow-up flags. Resident closure and public updates appear in tracking history. Barangay Secretary policy confirmation remains pending.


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

### Admin Concern Review: Step 1 Footer Outcomes & State-Aware Header Actions (2026-12-01)
- **Step 1 Footer "Other outcomes" Dropdown**:
  - Placed between "Ask Reporter for More Info" and "Continue to Route & Assign". The menu opens above its button.
  - Contains pathway actions: "Record in Blotter", "Endorse to Complaint Intake", and "Take No Action".
  - Remains enabled while Category and Urgency remain incomplete; only "Continue to Route & Assign" is gated by review validation.
  - When a complaint intake is already linked (`source_report_id`), "Endorse to Complaint Intake" is replaced with "View Complaint: {number}", preventing duplicate endorsements.
- **State-Aware Header "Other actions" Menu**:
  - Removed "Record in Blotter", "Endorse to Complaint Intake", and "Take No Action" from the header menu (triage pathway belongs in Step 1).
  - Fixed duplicate rendering of "Endorse to Complaint Intake" caused by redundant partial inclusion and manual markup.
  - "Ask Reporter for More Info" is suppressed from the header while Step 1 is editable, appearing only once the concern advances past Step 1 or is locked.
  - Added "Withdraw routing" action when a concern is in `routed`, `in_progress`, or `on_hold` status.
  - Header "Other actions" menu button is completely hidden when no actions are available (`$report->hasHeaderActions()`).
- **Centralized Rules & Server-Side Enforcement**:
  - `Report` model defines canonical rules: `canRecordInBlotter()`, `canEndorseToIntake()`, `canTakeNoAction()`, `canFlagEmergency()`, `canWithdrawRouting()`, `canOpenInfoChat()`, `canOpenInfoChatInHeader()`, `hasHeaderActions()`.
  - `ReportController::withdrawRouting` enforces authorization (staff/admin), validates mandatory reason (min 5 chars), resets `assigned_to`, `office_id`, and `reviewed_at`, reverts status to `under_review`, and logs timeline `status_logs` and `AuditLog`.
  - `ComplaintController` and `BlotterController` enforce server-side validation against `canEndorseToIntake()` and `canRecordInBlotter()`, reject duplicate complaint endorsements with error, and write timeline entries to `sourceReport` upon creation.
- **Verification**: `tests/Feature/Admin/ReportReviewOutcomesAndHeaderActionsTest.php` passed (7 tests, 49 assertions). Total suite regression check (`ReportReviewStepperTest`, `NoActionStatusWorkflowTest`, `ReportReviewOutcomesAndHeaderActionsTest`) passed (14 tests, 131 assertions). Pint coding style passed.

The latest comprehensive implementation and integration audit was conducted on `dev` at `60ed46caa7a508bfcda2e4e3583847543db39da1`. At audit start the working tree was clean; after fetch, local `dev` matched `origin/dev` at 0 ahead / 0 behind. The detailed status matrix, confirmed defects, severity, remaining acceptance criteria, and proposed correction sequence are in the **Verified Dev Audit Register** in the Master Specification.

Assessment at the audit baseline: TR1 verified; TR2 prototype with official GIS externally pending; TR3 remains accepted under D-4; TR4 core lifecycle present with critical tracking-authority follow-up; TR5 partial with D-6 enforcement incomplete; TR6 partial with authorization and boundary concerns; TR7 partial with referral lifecycle gaps; TR8 partial with provisional definitions; TR9 incomplete.

Fresh verification produced 648 passed, 10 failed, and 4,373 assertions in an isolated full PHPUnit run. The standard Artisan runner reached PHP's 128 MB limit. Pint identified 14 files. Browser capture was limited to three public pages at a requested 375 px width, with home-page capture timing out. See [TESTING.md](TESTING.md) for detailed classification and caveats.

Historical snapshots and implementation evidence below are retained as dated records and must not be read as current acceptance results.

## FC1.1 Resident Tracking Security (2026-11-30; working tree based on `dev` at `b0ed10b`)

The audited public tracking-code exposure was reproduced and corrected. Public map and nearby responses no longer include a tracking code or resident access credential. The public `BRG-XXXXXX` identifier is now a staff reference only. New web submissions receive a random 256-bit private key; its SHA-256 hash is used for lookup and the encrypted value is available to secure notification links. A valid key authorizes that report in the resident session; tracking details, proof photos, clarification, feedback, confirmation, and reopening require that session. The submission receipt is session-protected and provides the key to guest and anonymous residents. Tracking pages send `Referrer-Policy: no-referrer`.

Historical report rows and status history are preserved, but existing public codes are revoked as credentials and no private keys are backfilled without a safe delivery channel. These residents require verified staff-assisted reissue; a controlled self-service recovery flow remains unimplemented. Staff-entered phone reports are also staff-managed and do not currently issue a resident key. Focused regression results: tracking authorization 5/5 tests (47 assertions), resident lifecycle 14/14 (113), staff pages 9/9 (111), report privacy 27/27 (165), and notification workflow 17/17 (77). Targeted Pint passed; full Pint still reports 14 unrelated files. Full TR9 browser/UAT verification remains open.

## FC1.2 – FC1.4 Resident Portal Completion (2026-11-30; branch `feature/fc1-resident-portal`)

- **FC1.2 AI Assistance & Voice Reporting**:
  - Reordered Step 1 layout: Voice Reporting Assistant strip → Description with character count → Optional Category chips → AI Assistance ("Here's what we understood") → Predefined Category Questions → Emergency Indicator → Navigation controls.
  - Redesigned Voice Reporting Assistant modal as a simulated calling session: multi-stage visual prompter, Web Speech API speech synthesis toggle ("Voice guide: ON/OFF"), audio start chime, Web Speech API spoken consent recognition ("Yes"/"No" in EN, Tagalog, Bisaya, Spanish) with prominent manual consent fallback buttons. Safeguards ensure recording only begins after explicit affirmative consent.
  - Implemented deterministic prefill of supported category questions from explicit transcription/description keywords without inventing answers.
  - Integrated Shared AI Assistance: voice analysis outputs populate the resident AI assistance card directly without triggering redundant Gemini API calls. Outdated AI suggestions are automatically invalidated if the description is modified.
  - Hidden numerical confidence percentages on resident UI. Manual reporting remains completely unblocked if AI services are down.
- **FC1.3 Location Detection & Three-Step Form Alignment**:
  - Verified Leaflet map, GPS locator, Point-in-Polygon boundary detection, and provisional Calarian GeoJSON.
  - Aligned wizard panels: Step 1 (Issue Details), Step 2 (Location), Step 3 (Photo, Contact & Submit).
  - Fixed resident concern wizard Step 2 map pin rendering: resolved map instance reference in `renderLocationState()` to ensure the draggable pin is placed and updated on map click, purok selection, GPS location, and form initialization.
- **FC1.4 Concern & Complaint Submission Verification**:
  - Verified secure online submission generating 256-bit private resident access key, delivered securely via session to the confirmation receipt.
  - Verified duplicate submission prevention within 20 seconds.
  - Verified dispute complaint workflow routing to separate Complaint Intake without auto-generating barangay cases.
  - Comprehensive automated test verification: 44 voice tests passed (230 assertions), 10 focused resident tests passed (62 assertions), 29 location tests passed (378 assertions). Pint code styling passed.

This document records a code-verified implementation snapshot against the authoritative master specification [**`docs/BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md`**](BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md). Its original baseline was `dev` at `29b038d` (`2026-11-28`); the branch subsequently advanced to `ae365cd` on `2026-11-29`. A limited Member 4 read-only verification of the latter is recorded in § 7 and is not a full system re-audit.

> [!IMPORTANT]
> **Authority & Current Roadmap Position (`2026-11-28`)**:
> - **Intended Behavior**: [`docs/BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md`](BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md) is the source of truth for intended workflows, terminology, task ownership, dependencies, and approval gates.
> - **Codebase Reality**: The original verified snapshot below is `dev` at `29b038d`. `dev` later advanced to `ae365cd` (`2026-11-29`); see the scoped follow-up verification in § 7 rather than treating every older snapshot claim as re-verified.
> - **Current `TR1–TR9` Status**:
>   - `TR1`: Complete.
>   - `TR2`: Prototype complete (resident-side only; provisional `calarian_simplified.geojson` and simulated mock Puroks; official Barangay Calarian GIS data remains pending).
>   - `TR3` (Member 1 — Concern Intake & Classification): **Reopened (`TR3.1-R1` through `TR3.8-R1`)**. Member 1's redo implementation (`PR #11`, commit `29b038d`) is merged into `dev`, **pending formal user acceptance of the `TR3` redo exit criteria** (do not describe `TR3` as complete until accepted by the user).
>   - `TR4` (Member 2 — Concern Management): **Gated on `TR3` redo approval**. Existing `TR4.1` and `TR4.2` work is preserved for reconciliation after `TR3` acceptance.
>   - `TR5` (Member 2 — Blotter, Complaint, and Barangay Case Management): Gated on `TR5.1 [AUDIT FIRST]` before schema or workflow changes.
>   - `TR6–TR7` (Member 3) & `TR8–TR9` (Member 4): Follow dependencies and `[AUDIT FIRST]` / `[CONFIRM WITH BARANGAY]` gates in the Master Specification.

---

## 1. Branch Divergence & Integration Status

> **Historical snapshot warning:** the tables and code claims in Sections 1–7 describe earlier commits and workstream-specific reviews. The current integrated baseline is `dev` at `60ed46c` (2026-11-30), with the fresh verification and cross-module findings recorded above. Do not use historical test counts or completion claims as current acceptance evidence.

> **Snapshot note (`2026-11-28`):** The branch and route-count table below describes the earlier `dev` baseline at `29b038d`; it is retained as historical integration context, not a fully refreshed branch inventory at `ae365cd`.

The project codebase was recorded at **`dev`** (`29b038d`) for this snapshot:

| Branch | State | What is Merged | Snapshot / Suite Notes | Routes |
| :--- | :---: | :--- | :---: | :---: |
| **`dev`** (`29b038d`, Active Integration Baseline) | **Active Baseline** | Phase 0, Phase 0.5, `WS1–WS7`, Users/Roles/Seeders Rework, Resident Portal & Complaint Intake, `TR1`, `TR2` (`TR2.1–TR2.6`), Member 1 `TR3` redo merge (`PR #11`, pending user acceptance), and preserved `TR4.2` assignment foundation. | `306` routes in [`docs/ROUTES.snapshot.json`](ROUTES.snapshot.json); `22` permission slugs; `6` role presets | **306** (snapshot) |
| **`feature/member-2/tr4-tr5-concern-management-formal-records`** | **Member 2 Working Branch** | Branched cleanly from `dev` (`29b038d`) for documentation reconciliation and `TR4–TR5` work. | Matches `dev` (`29b038d`) application code | **306** (snapshot) |
| **`feature/resident-portal-and-complaints`** | **Historical Feature Branch** | Earlier feature branch holding unmerged onboarding audit notes (`docs/ADMIN_FIRST_RUN_GUIDE.md`, `docs/FIRST_RUN_FINDINGS.md`, `docs/ACADEMIC_DOCS_UPDATE.md` — on `feature/resident-portal-and-complaints`; not yet on `dev`). | Historical run: `380 tests` (`378 passed, 2 failed`) | 302 (at branch point) |
| **`main`** (Deployment Baseline) | **Behind `dev`** | **Phase 0, Phase 0.5, and WS1 only** (last merge: `1919a6e`). | 184 tests, 1,374 assertions | 244 |

> [!IMPORTANT]
> **Branch Divergence Detail**:
> The following deliverables were recorded as completed on **`dev`** in this snapshot. Final release verification and any merge into **`main`** are separate release activities; the Master Specification does not make that merge a TR9 exit criterion:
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
| **TR8: Monitoring and Reports** | **In progress; limited Member 4 dashboard/reporting work on this branch** | Dashboard accuracy and stable-source Reports Center improvements are implemented and tested. Metric approval, source/status handoffs, provenance, official formulas, reconciliation, and TR8 exit criteria remain open. |
| **TR9: Full-System Verification and Deployment Readiness** | **In progress; no exit approval recorded** | Focused regression tests and a verification/UAT runbook are evidence inputs only. Full cross-module verification, authorized-role UAT, privacy/security review, backup/restore, rollback, and operational sign-off remain open. |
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

### `TR3` Re-Audit & Regression Report (`TR3.1-R1` through `TR3.8-R1` — Member 1; Status: **Accepted under D-4; historical evidence retained**)

> [!WARNING]
> **Historical note:** This section records the prior TR3 redo report and its test evidence. Decision D-4 subsequently records user acceptance on 2026-11-29. Preserve that acceptance and its caveats. The 2026-11-30 integrated audit is separate follow-up evidence.

- **Member 1 Recorded Audit & Fixes (`PR #11`, commit `29b038d`)**:
  - Re-audited the Staff Intake and Classification workflow against `BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md`.
  - `DuplicateReviewInterfaceTest.php`: Fixed missing pending count `(X pending)`, standardized `% similarity` indicator, rendered candidate timestamp, and restored explicit `<span class="text-xs text-rose-600 font-semibold">Emergency candidate cannot be selected for merge</span>` notice (`6/6` tests passing, 48 assertions in Member 1's run).
  - Member 1 recorded 15-file `TR3` regression run: `138 tests passed, 887 assertions, 0 failures` (`DuplicateReviewInterfaceTest`, `DuplicateDecisionTest`, `DuplicateServiceTest`, `AsyncDuplicateDetectionTest`, `AsyncReportScreeningTest`, `StaffClassificationOverrideReasonTest`, `StaffJurisdictionAssessmentTest`, `StaffPagesTest`, `ReportQueueTest`, `ReportQueueAndInfoThreadTest`, `ReportPrivacyAndValidationTest`, `ReportProgressUpdateTest`, `StaffCaseManagementTest`, `AdminReportAiFailureVisibilityTest`, `ReportStatusServiceTest`).
- **Exit Gate**: Awaiting user acceptance to unlock downstream `TR4` reconciliation by Member 2.

### `TR3.9` Community Concern Duplicate & Linked-Report Architecture (`2026-12-01`)
- **Single Source of Truth**: Migrated relationships to `report_links` table (`concern_id`, `primary_concern_id`, `relationship_type`, `status`, `source`, `score`, `matched_signals`, `decided_by`, `decided_at`, `reason`). The `primary_report_id` column on `reports` serves exclusively as an indexed query cache written by `ReportLinkService`.
- **Zero Data Destruction**: Reports are never deleted, overwritten, or consolidated destructively. Every child report retains its unique tracking code, reporter contact snapshot, description, uploaded photos, location coordinates, and timestamps.
- **Elimination of `merged` Status**: Child reports retain their actual lifecycle status (backfilled from `status_logs`). Status is mirrored at presentation time on resident tracking (`/track/{code}`), dynamically displaying the primary concern's public outcome without exposing the primary tracking code, other residents' names/contact details, or internal notes.
- **Hierarchy & Chain Prevention**: Exactly one confirmed primary concern allowed per child report (no multi-tier chains). Linking a primary under another concern automatically re-points existing children directly to the new root primary. "Promote to Primary" reverses the link and cleanly updates siblings.
- **Sensitive Categories & Detection Safeguards**: Added `is_sensitive` boolean on `categories` (seeded for VAWC, child protection, and confidential incidents). Duplicate detection strictly skips emergencies and sensitive categories. Dismissed suggestions are never recreated on detection re-runs. AI semantic scoring runs as an asynchronous queued job (`ScoreDuplicateCandidatesJob`, timeout 30s, retry 2) sending descriptions only.
- **Staff Review UI**: Review workspace includes potential duplicate suggestions with similarity signals, side-by-side comparison modal, primary selection toggle (defaulting to older or more advanced concern), linked concern alert banner with read-only workflow locking, combined evidence gallery for primary concerns, and actions to mark recurring or reopen closed candidates.
- **Automated Verification**: Verified with `CommunityConcernDuplicateWorkflowTest` (10 passed, 58 assertions) and `DuplicateDecisionTest` (6 passed, 53 assertions).

### `TR4.2` Concern Assignment and Responsibility (`dev` — Existing Work Preserved, Awaiting Reconciliation After `TR3` Acceptance)
- Added `reports.assign` permission (seeded in `RequiredDataSeeder.php`, included in `staff_full` preset; `admin` role bypasses).
- Added `ReportAssignmentService` centralizing validation, permission enforcement, mandatory reassignment reason, and audit logging.
- Added `WorkloadService` for derived staff/office/unassigned active counts (closed statuses excluded).
- Assignment audit actions `assign_report` / `reassign_report` include old/new assignee, office context, actor, timestamp, and reason.
- Assignment establishes responsibility only and **does not** change status; acceptance remains `routed` (internal) / `referred` (external).
- Added `Report::responsibilityState()` and UI badges/workload strip, plus assignment history entries in the report activity timeline.

---

## 7. Verified Spec-vs-Code Discrepancy Summary (`2026-11-28` snapshot)

> The table below preserves findings recorded against `dev` at `29b038d`. The scoped `2026-11-29` follow-up below records evidence from `ae365cd`; older rows are not silently re-certified by that review.

| Area | Current Codebase (`dev` @ `29b038d`) | Intended Master Specification (`BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md`) | Governing Task / Gate |
| :--- | :--- | :--- | :--- |
| **Admin Sidebar Labels** | `config/navigation.php` renders `"Community reports"` (`admin.reports.index`) and `"Cases & Blotter"` (`admin.cases.index`). | Distinguish **Concern Intake (`TR3`)** vs **Concern Management (`TR4`)**, and keep **Blotter**, **Complaints**, and **Barangay Cases** distinct (`TR5`) without renaming underlying routes/tables. | `TR3` / `TR4` / `TR5` |
| **Formal Records Model** | `complaint_intakes` stores pending online requests, while Blotter entries and Barangay Cases share `cases` (`record_type = 'blotter' \| 'complaint'`), and `CaseIntakeController@docket` creates a `BarangayCase` directly at `filed`. | **Blotter Entry**, **Complaint**, and **Barangay Case** are three distinct official records; a Complaint undergoes intake and acceptance before endorsement to a Barangay Case. | `TR5.1 [AUDIT FIRST]` -> `TR5.2–TR5.9` |
| **Concern-to-Formal-Record Handoff** | `CaseController@convertFromReport` redirects to `admin.cases.create?source_report_id={id}`; `ReportStatus` includes `no_action` reason `converted_to_case`. | Endorse concern to **Blotter Intake** or **Complaint Intake** (`Flow S6`) with explicit cross-record links; never auto-create a formal record or treat endorsed concerns as ordinary resolved reports. | `TR5.1 [AUDIT FIRST]` / `TR5.6` |
| **Official GIS Boundaries** | Uses provisional `resources/gis/calarian_simplified.geojson` (`psgc_status: fuzzy`) and 7 simulated `mock-purok-*` polygons in `local`/`testing`. | Replace provisional polygons with verified official Barangay Calarian and Purok boundaries once provided by the barangay. | External GIS dependency (`TR2` / `TR6.3`) |
| **Pre-submission AI input** | `ReportController::analyzeConcern()` passes the optional selected category ID; `GeminiService::classifyConcernText()` adds the selected category and active category descriptions to the Gemini prompt alongside the description. No reporter contact fields are passed in this path. | R2 specifies that pre-submission analysis sends only the concern description. | `TR3` owner review; no behavior change made in this reconciliation |
| **TR8 counting and aggregation** | `ReportGeneratorService::buildPurokCategoryMatrix()` combines report counts and case counts into a `Combined Concerns` total, and the matrix and `buildProblemReportsSummary()` load matching rows into PHP collections. The dashboard previously double-counted concerns meeting both its overdue and high/critical conditions and loaded every resolved report to calculate average resolution time; the needs-attention overlap is now counted once, and the average is calculated in the database. | TR8 requires distinct record counts, explicit metric definitions and location provenance, and database aggregation rather than unbounded in-memory report loading. | `TR8.1`, `TR8.2`, `TR8.5`; metric visibility remains an open approval item |
| **TR8 scope and approval** | No approved TR8 metric dictionary or reconciled sample calculations were found in the reviewed documentation. A provisional design draft is now recorded in [`docs/TR8.1-METRIC-DICTIONARY-DRAFT.md`](TR8.1-METRIC-DICTIONARY-DRAFT.md); its calculations are synthetic and it is not approved. WS2 report templates and dashboard charts are baseline features. | TR8 remains planned until source/status definitions, role visibility, metric definitions, and reconciliation evidence are approved. | `TR8.1` approval gate; do not mark TR8 complete |

### Verification notes from the adoption session (not the TR6.1 audit deliverable; TR6.1 has not been started)

> [!NOTE]
> The following items were verified during the Member 3 Step 2–4 adoption session on `feature/member-3/tr6-tr7-system-administration-agency-workflow` (HEAD `6598f66`). This is not a TR6.1 audit deliverable. The TR6.1 audit (`[AUDIT FIRST]` gate) has not been started.

- **Permission slugs (Confirmed, commit `6598f66`):** 22 permission slugs confirmed in `RequiredDataSeeder.php` L33–L54 (`$permissions` array).
- **Role presets (Confirmed, commit `6598f66`):** 6 presets confirmed in `config/permission_presets.php`: `staff_full` (19 permissions), `case_encoder` (5), `reports_analyst` (3), `case_reviewer` (5), `vaw_focal` (5, identical slugs to `case_reviewer`), `minor_kagawad` (3).
- **Referral follow-up interval (Confirmed, commit `6598f66`):** `config/reports.php` L16: `'follow_up_days' => 3`. Decision 67 (C5, `2026-11-22`, `docs/DECISIONS.md` L251–255) records the deliberate change from 7 to 3 days.
- **Referral transition (Confirmed, commit `6598f66`):** `ReferralService::close()` transitions parent concern `referred -> in_progress` when `outcome === 'resolved'` (guarded by `canTransition()`). `Agency\ReferralController@update` L146 delegates to `ReferralService::close()`; the controller does not independently transition the `Report`. Consistent with the description in `CURRENT-STATE.md` TR3.6 (L184), which states that the closure delegates to `ReferralService::close()` and transitions the concern to `in_progress`.
- **Agency role and `office_id` (Confirmed, commit `6598f66`):** `'agency'` defined as `UserRole::AGENCY` constant at `app/Support/UserRole.php` L11. `users.office_id` added as a nullable FK to `offices` at `database/migrations/2026_11_22_000101_update_users_table_for_phase0.php` L15.
- **AI/PII — open TR6.1 audit item (Partially confirmed):** `GeminiService.php` L155–171 (read this session): sends `$report->description` and category `answers` to the Gemini API in the report triage path; no sanitization confirmed in the read range. `VoiceAnalyzeService::analyze()` sends audio bytes at `VoiceAnalyzeService.php` L127; other call sites not reviewed (`VoiceAnalyzeService.php` L200–553 unread). `GeminiService.php` beyond L171 unread. This is listed as an open finding for the TR6.1 audit, not a conclusion.

### Member 4 scoped read-only verification (`2026-11-29`; `dev` at `ae365cd`)

This is a documentation reconciliation check, not TR8 completion, TR9 sign-off, the formal TR3.8-R1 regression run, or the TR5.1/TR7.1 audit deliverable.

- **Formal records and complaint intake (Partially confirmed):** `ComplaintController::store()` creates a pending `ComplaintIntake` without creating a case or parties. `CaseIntakeController::docket()` later creates a `BarangayCase` and parties directly, marks the intake docketed, and logs the action. The existing model is therefore not the target three-distinct-record workflow; the `TR5.1 [AUDIT FIRST]` gate remains.
- **Concern-to-record handoff (Confirmed as existing behavior):** `CaseController::convertFromReport()` redirects to the case-create form with `source_report_id`; it does not itself create a formal record. The legacy docket action remains a separate path requiring TR5 reconciliation.
- **Referral lifecycle (Confirmed for reviewed path):** `ReferralService::close()` records the referral outcome; when an agency reports resolution and the parent report can transition, it moves the concern from `referred` to `in_progress` for barangay verification and proof. This check is not a substitute for `TR7.1 [AUDIT FIRST]`.
- **Status, location, and jurisdiction review (Confirmed for reviewed path):** `ReportStatusService::transition()` enforces its transition map and writes status logs. `ReportReviewService::save()` preserves resident Purok/landmark snapshots, permits staff Purok/landmark and jurisdiction review, requires a note for `outside`/`uncertain`, and records changes in `AuditLog`; the reviewed method does not overwrite the original `lat`/`lng`.
- **Navigation and duplicate/emergency safeguards (Confirmed as present):** `config/navigation.php` still uses `"Community reports"` and `"Cases & Blotter"`. `DuplicateReviewInterfaceTest` contains checks for emergency merge restrictions and candidate reporter-PII hiding. Tests were inspected, not run in this reconciliation.
- **AI inputs and privacy (Partially confirmed):** The interactive concern path sends the description plus selected-category/category-catalog context, contrary to the Master Specification's "only the description" requirement; reporter contact fields are not included in the reviewed call path. The queued `GeminiService::analyze()` payload uses report text, optional category answers, allowed category descriptions, and an optional photo. Consented voice intake sends audio bytes through `VoiceAnalyzeService`; its prompt directs Gemini to remove personal contact details from the extracted description, and extraction of caller contact is configuration-controlled. This review did not verify every log, retention, or downstream call.
- **Emergency public-map restriction (Confirmed in reviewed query):** `MapController` excludes emergency-flagged reports and selects only map-safe report fields.
- **TR3 regression evidence (Partially confirmed; not rerun):** The prior Member 1 report records 138 tests / 887 assertions and 6 passing `DuplicateReviewInterfaceTest` cases. No tests were run for this documentation change; this note does not replace formal TR3.8-R1 acceptance.
- **TR8 dashboard/reporting gap (Confirmed; limited dashboard fixes now applied):** `DashboardAnalyticsService::chartData()` uses grouped database queries for its chart counts. The dashboard's "Needs attention" total previously double-counted overlap between overdue and high/critical concerns; the overlap is now counted once. Its average-resolution calculation previously loaded all currently resolved reports and is now database-aggregated with the same population and precision. The Reports Center's Purok matrix still labels a sum across community reports and KP cases as `Combined Concerns`, and its Purok grouping uses `purok_id` without showing the required location provenance. These remaining gaps are still open.
- **Role/export/deployment verification (Could not determine in this scoped check):** Route permission middleware and audit logging exist for the Reports Center, but this pass did not establish the full role-by-action/privacy matrix, spreadsheet formula-injection safety, bounded/queued export behavior, production backup/restore, rollback, or UAT sign-off required by TR8.8/TR9.
- **TR8–TR9 follow-up on the Member 4 branch (`2026-11-29`):** The old findings above describe the earlier `dev` snapshot. This branch now separates concern, blotter, complaint-intake, and case counts in the Purok matrix; adds an aggregate complaint-intake summary and a PII-omitting blotter register with incident-date/date-recorded filtering; moves KP and problem-report summaries to database aggregation; and reports the valid resolution-average sample size. CSV/XLSX/print/PDF outputs include definitions, record type, generation time, and filters; CSV/XLSX formula-leading values are neutralized; export and historical download actions are permission-gated and audited. The focused dashboard, report, and permission suites pass. **Still open:** approved source/status maps and role policy, Purok provenance/official GIS, immutable historical export snapshots, bounded/queued large exports, full TR9 scenario execution, UAT, backup/restore, and deployment sign-off.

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

- **`2026-11-29` (Member 4 documentation reconciliation; branch based on `dev` at `ae365cd`)**:
  - Clarified that the old PROJECT priority list and pre-consolidation release-merge task are historical, and that TR9 completion does not by itself authorize a `dev` to `main` merge.
  - Updated the API reference for registered complaint-intake and case-procedure routes, marking the legacy docket behavior as subject to the `TR5.1 [AUDIT FIRST]` gate.
  - Recorded scoped code-vs-spec findings for TR8 metric counting, location provenance, and in-memory aggregation; recorded the pre-submission AI input mismatch for review by the TR3 owner.
  - Clarified that baseline tests and client demonstrations do not constitute TR9 completion or UAT sign-off.
  - No application code, tests, routes, migrations, seeders, database records, or the Master Specification were modified.

- **`2026-11-29` (TR8.1 design started; Member 4 feature branch)**:
  - Added [`docs/TR8.1-METRIC-DICTIONARY-DRAFT.md`](TR8.1-METRIC-DICTIONARY-DRAFT.md) with a provisional metric dictionary, synthetic worked calculations, and a dashboard wireframe.
  - Marked unresolved TR3–TR7 source/status dependencies and Barangay metric-visibility decisions; the draft is not approved and does not authorize implementation.
  - At draft creation, no application behavior or Master Specification decisions were changed; subsequent limited dashboard fixes are recorded below.

- **`2026-11-29` (TR8 dashboard accuracy improvement; Member 4 feature branch)**:
  - Changed the dashboard's "Needs attention" total to count the union of overdue and high/critical concerns, preventing one concern from being counted twice while retaining both component counts.
  - Moved the existing current-resolved average-resolution calculation to a database aggregate for SQLite and MySQL/MariaDB, preserving its population and display precision.
  - This is a limited dashboard improvement; it does not resolve TR8's remaining metric approvals, source dependencies, or exit criteria.

- **`2026-11-29` (TR8 reporting and scoped TR9 regression coverage; Member 4 feature branch)**:
  - Added distinct blotter-register and complaint-intake-summary outputs; separated source record counts in the Purok matrix, retained an explicit unknown/unverified location row, and moved KP/problem-report summaries to database aggregates.
  - Added report filters and record-level access checks; included definitions, record type, generated time, and filter scope in exports; neutralized formula-leading CSV values; and logged generation/download events.
  - Added regression tests in `ReportsCenterTest.php` for data separation, privacy, permissions, date basis, CSV/XLSX safety and context, spreadsheet/PDF/print exports, and download auditing. The focused dashboard, Reports Center, and route-permission suites passed (17 tests, 202 assertions); this is not full TR9 verification or UAT.
  - Updated the provisional metric dictionary and testing guide with implementation evidence and remaining approval gates. No Master Specification, schema, or formal-record workflow was changed.
- **`2026-11-29` (TR8 calculation and query corrections; Member 4 feature branch)**:
  - Excluded negative submission-to-resolution intervals from the dashboard average, marked year-over-year percentages as not applicable when the comparison baseline is zero, and replaced per-case hearing-count queries with an aggregate relationship count.
  - Added regression coverage; the focused dashboard and Reports Center suites passed (14 tests, 133 assertions). TR8 remains provisional and TR9 still requires cross-module and human acceptance evidence.
  - The full suite was attempted: the Artisan runner hit the 128 MB PHP CLI limit, and direct PHPUnit with a 512 MB limit reported 11 failures across existing settings, Gemini extraction, resident entry/voice, seeder, and voice-review suites. These failures are outside the focused TR8 tests and remain to be triaged by their module owners.
- **`2026-11-29` (TR8.6 referral report aggregation; Member 4 feature branch)**:
  - Added database-aggregated referral-row counts by lifecycle status, declined/no-response outcome, and overdue follow-up, applying the report's current filters. Referral records remain distinct from parent concerns.
  - Added regression coverage for all referral statuses, both outcome categories, overdue follow-ups, and selected-status filter behavior. `ReportsCenterTest.php` passed (7 tests, 101 assertions); missing Herd Redis/MongoDB DLL warnings did not prevent the focused tests from passing.
  - Referral response-time measures remain unimplemented because the current source does not establish a consistent acknowledgement timestamp. TR7.1 lifecycle/timestamp approval, remaining TR8 work, full-suite regression, UAT, and TR9 sign-off remain open.
- **`2026-11-29` (TR8.7 workload scope correction; Member 4 feature branch)**:
  - Kept the shared concern lifecycle's `referred` status intact but excluded only `resolved`, `no_action`, and `merged` from active workload, so referred concerns remain visible for barangay follow-up.
  - Scoped staff unassigned workload to their own office; administrators retain organization-wide counts. Added regression coverage for referred, resolved, unassigned, office, and staff/admin scopes.
  - Added a separate read-only count of open referrals with a scheduled follow-up, grouped by assigned follow-up owner; administrators can see unassigned follow-ups while staff see only their own. Closed referrals and referrals without `follow_up_at` are excluded. The queue regression test passed (6 tests, 102 assertions); TR7.1 lifecycle/ownership approval remains open.
  - Combined focused dashboard, queue, and Reports Center tests passed after the follow-up workload addition (25 tests, 296 assertions). This does not constitute workload policy approval or full TR8/TR9 acceptance.
- **`2026-11-29` (TR8.8 audit activity reporting; Member 4 feature branch)**:
  - Added an `audit.view`-guarded audit activity register and CSV/print/PDF/XLSX reuse through the Reports Center. It exposes actor, action, record type/ID, and event timestamp, omits before/after values, and rejects result sets over 5,000 rows with a filter-validation message.
  - Added regression coverage for date filtering, preview/export permission boundaries, and privacy of before/after values in preview and CSV. `ReportsCenterTest.php` passed (8 tests, 118 assertions).
  - This is not a full audit-event inventory or proof of the approved role matrix; remaining TR8 definitions, source reconciliation, and TR9 acceptance remain open.

- **`2026-12-01` (Formal Complaint Relationships, Counterclaims & Shared Referrals)**:
  - Added additive migration `2026_12_11_000002_create_record_links_claims_and_shared_referrals.php` creating polymorphic `record_links`, `case_claims`, and extending `referrals` with polymorphic link columns and structured dispatch metadata.
  - Implemented `RecordLinkService` and `ComplaintDuplicateService` with rule-based candidate detection and asynchronous AI semantic scoring via `ScoreComplaintCandidatesJob` (strictly redacting party and resident PII before sending).
  - Implemented relationships: Duplicate (closes child complaint with `closed_duplicate`, prevents docketing, re-points existing children to prevent chains, unlink restores `pending`), Cross-complaint (both remain active; reversed complainant/respondent roles), Related, Supplemental (appends addenda to `complaint_intakes.supplements`), and Recurring.
  - Implemented consolidated `case_claims` for Barangay Cases, allowing cross-complaints to be added as counterclaims to an existing case under the same case number or split as separate linked cases. Handled KP ineligibility with official issuance of Certificate to Bar Counterclaim.
  - Unified external referrals across Complaints, Blotters, and Concerns via `SharedReferralService` and `<x-shared-referral-modal>`, preserving Blotter's `recorded` status, surfacing warnings when linked records are already referred, and allowing reopening of parent complaints upon referral return/rejection.
  - Verified with 11 automated feature tests in `tests/Feature/ComplaintRelationshipAndReferralTest.php` (62 assertions) and regression tests across community concerns and case docketing (43 tests, 277 assertions). Pint code styling clean.

- **`2026-12-01` (Assignments Navigation, Flexible Update Types & Unified Resolution Confirmation)**:
  - Internal assignees land on `/assignments/dashboard` after login, with only Dashboard active. Reports is active on the assignment list and detail pages. Turbo refreshes the persistent sidebar from the incoming page's route-based active state.
  - In `assignments/show.blade.php`: Added bottom margin and separation to the "Acknowledge assignment" block (`mb-4 pb-2 border-b border-slate-100`); enhanced Update Type to retain predefined dropdown options while adding an "Other / Type custom update..." selection with an editable text input allowing free typing.
  - Updated `StoreReportUpdateRequest` and `ReportController::storeUpdate` to validate and store custom field update strings in `status_logs` and timeline feeds.
  - Updated resolution business rules: When a Kagawad (assignee) marks a report as resolved, the report moves to `awaiting_confirmation` (For Verification); final verification and closure on the staff side is performed by the assigning official (`sent_by`), reviewing officer (`reviewed_by`), or an administrator, who can verify & close or return for rework.
  - Retained the resident portal verification flow: Removed closure-mode restrictions from `TrackController::confirmResolution` and `TrackController::reopen`, ensuring residents always have the freedom to review resolution notes and proof photos, confirm resolution with 1-5 star ratings and feedback comments, or reopen the report if not satisfied. Verified with 3 automated feature tests in `AssignmentsWorkflowAndResolutionTest.php` (34 assertions) and existing regression suites (42 tests, 398 assertions). Pint code styling clean.
