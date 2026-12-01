# Implementation Roadmap & Pending Tasks

TR2.3 follow-up covers the optional concern-to-complaint draft handoff and its resident intake regression checks. The existing task ownership and filing workflow apply.

Active, outcome-driven roadmap governed by [**`docs/BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md`**](BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md) (`2026-11-28`).

> [!IMPORTANT]
> **Authoritative Roadmap Rules**:
> - Preserve the `TR1–TR9` task structure, identifiers, dependencies, and approval gates in [`docs/BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md`](BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md).
> - Preserve the continuous 4-member allocation (`Member 1: TR3`, `Member 2: TR4–TR5`, `Member 3: TR6–TR7`, `Member 4: TR8–TR9`).
> - TR3 was accepted by the user under Decision D-4 on 2026-11-29; preserve that accepted status and its caveats.
> - Do not mark TR4–TR9 complete based on historical implementation reports. See the Verified Dev Audit Register in the Master Specification, based on `dev` at `60ed46c` (2026-11-30).

## Historical verified audit status (2026-11-30; baseline `60ed46c`)

The latest audit found TR1 verified, TR2 prototype with official GIS externally pending, TR3 accepted under D-4, TR4 implemented with a critical resident-tracking authorization finding, TR5 partial with D-6 unenforced on legacy paths, TR6 partial with role and GIS activation findings, TR7 partial with referral lifecycle guards missing, TR8 partial with provisional metrics, and TR9 incomplete.

At that audit baseline, the isolated full suite reported 648 passed, 10 failed, and 4,373 assertions. Pint reported 14 files. Browser checks were limited to public-page capture, with the home page timing out. These remain historical audit evidence and do not describe the focused FC1.1 checks below.

## Current functional correction status (2026-11-30; `dev` baseline `b0ed10b`)

FC1.1 reproduced and corrected the resident tracking authorization exposure in the working tree. Public references no longer authorize private tracking or resident actions; new submissions receive a separate private access key. See the FC1.1 implementation record in the Master Specification and the focused test evidence in [TESTING.md](TESTING.md). Existing historical reports remain preserved but require a verified staff-assisted key reissue before self-service tracking can be restored.

## Immediate Functional Completion Plan

The FC1–FC7 groupings in the Master Specification provide near-term functional sequencing across the original TR roadmap. They do not replace TR IDs, owners, dependencies, or D-1–D-7.

1. **FC1 Resident Portal (TR2, TR9)** — FC1.1 resident tracking authorization correction implemented; continue verification of concern submission, advisory AI, voice prototype, GIS/manual location, photos, consent/anonymity, online complaints, and remaining resident journeys.
2. **FC2 Concern Intake and Concern Management (TR3, TR4)** — preserve D-4 acceptance, retain working review/assignment/progress/resolution functions, and verify handoffs without automatic record creation.
   - [x] **Community Concern Duplicate & Linked-Report Handling (`2026-12-01`)**: Implemented non-destructive linked-report model (`report_links` as single source of truth, `primary_report_id` query cache). Replaced `merged` lifecycle status with presentation-time status mirroring. Enforced single-primary hierarchy and chain prevention. Added `is_sensitive` on categories to skip VAWC/child protection. Queued AI semantic scoring job. Review UI includes side-by-side compare modal, primary selector, linked child read-only locking, combined evidence gallery, and actions for recurring/reopening. Resident tracking mirrors public updates without leaking reporter PII. Verified with 16 automated tests (`CommunityConcernDuplicateWorkflowTest`, `DuplicateDecisionTest`).
   - [x] **Assignments Navigation, Flexible Update Types & Unified Resolution Confirmation (`2026-12-01`)**: Ensured internal assignees land on `/assignments/dashboard` upon login with only Dashboard active in the sidebar. In `assignments/show.blade.php`: added bottom margin to "Acknowledge assignment" block; enhanced Update Type to retain dropdown while adding an "Other / Type custom update..." input allowing free typing. Updated resolution business rules: Kagawad resolve moves report to `awaiting_confirmation` (For Verification); final confirmation is performed by the assigning official (`sent_by`), reviewing officer (`reviewed_by`), or admin (Verify & close / Return for rework); retained resident freedom on tracking portal (`track.show`) to confirm resolution with feedback ratings or reopen the report. Verified with 3 automated tests in `AssignmentsWorkflowAndResolutionTest.php`. Pint clean.
   - [x] **Review Report Step 1 Footer Outcomes & State-Aware Header Actions (`2026-12-01`)**: Refactored the admin concern review workspace. Step 1 footer now houses "Other outcomes" dropdown (Record in Blotter, Endorse to Complaint Intake, Take No Action requiring reason modal). Triage pathway items stay enabled while review validation fields are pending. Replaced Endorse with View Intake when already linked. Cleaned up header "Other actions" menu: removed triage pathway items, fixed duplicate endorsement include bug, hid Ask Reporter while Step 1 is editable, added Withdraw Routing for routed/in-progress concerns (reverting to `under_review`, clearing assignment, and logging timeline entry). Centralized model methods on `Report` and enforced server-side guards (422/redirect). Verified with 7 automated tests in `ReportReviewOutcomesAndHeaderActionsTest.php` and regression suites (14 tests, 131 assertions). Pint clean.
   - [x] **Assignment sidebar active state (`2026-12-01`)**: Sync the persistent sidebar with incoming route-based active links so only Dashboard is highlighted at `/assignments/dashboard` and Reports is highlighted on the list and detail pages.
3. **FC3 Formal Records (TR5)** — preserve three modules and KP functionality, enforce D-6 across case creation, preserve D-7, strengthen complaint transitions, duplicate prevention, and explicit links.
   - **Complaint AI suggestion review**. Reuse the Concern Intake comparison actions. Keep analysis in the existing AI columns, with additive metadata and original-field snapshots. Use `cases.edit` for analyze, retry, and save. Stage staff choices in the form and persist their audit trail only with a successful Save Complaint Particulars. Track analysis, review, and verification separately.
   - [x] **Formal Complaint Relationships, Counterclaims & Shared Referrals (`2026-12-01`)**: Implemented non-destructive relationship model (`record_links`) across Complaints (`CMP-…`), Blotters, and Cases (`BC-…`). Handled: duplicate (closes child, blocks docketing, chain-prevention re-pointing, unlink restores `pending`), cross-complaint (both active; reversed parties), related (same respondent/incident), supplemental (append-only addenda via `complaint_intakes.supplements` without modifying narrative), and recurring. Added `case_claims` consolidation supporting primary claims and counterclaims under a single case, with KP eligibility evaluation and Certificate to Bar Counterclaim issuance. Built polymorphic `referrals` supporting Complaints, Blotters, and Cases with structured channel, contact person, information shared checkboxes, resident informed metadata, linked-record referral warning, and referral return complaint reopening. Verified with 11 tests in `ComplaintRelationshipAndReferralTest`. Pint code styling clean.
4. **FC4 Agency Referrals (TR7)** — enforce transmission and lifecycle access, update, outcome, parent synchronization, and office-isolation rules.
   - [x] **Agency detail alignment (2026-12-01)**: Match the assignment detail tab layout, action order, and update and photo controls. Use Return to Barangay and retain the agency-specific acknowledgement, hold, and resident visibility controls.
5. **FC5 Essential Administration (TR6)** — apply least privilege and complete account, Purok, GIS, category, office, routing, numbering, and agency configuration.
6. **FC6 Monitoring and Reports (TR8)** — reconcile distinct record counts, approved filters/metrics, privacy, and export authorization.
7. **FC7 End-to-End Verification (TR9)** — verify resident, staff, admin, and agency workflows and record test/browser/UAT evidence.

**FC1 scope:** resident concern and complaint entry; pre-submission advisory AI; existing record-and-transcribe voice prototype; GPS, pin, Purok detection, and manual location; photo/contact/anonymity/consent; submission and receipt; secure tracking, clarification, confirmation, and reopening; public map/nearby payload privacy; 375 px browser checks and failure cases where available. Official GIS data and human/policy acceptance remain external. No formal record may be auto-created from a concern.

**FC1 status:** Fully implemented and verified across FC1.1 (resident tracking security), FC1.2 (AI assistance & simulated voice session with spoken consent recognition), FC1.3 (location detection & 3-step wizard alignment; map pin reference resolved so draggable marker renders on map click/purok/gps), and FC1.4 (submission verification, private access key generation, duplicate prevention). Focused suites passed: 44 voice tests (230 assertions), 10 resident voice/ai/submission tests (62 assertions), and 29 location tests (378 assertions). Pint code styling clean. Wider browser/UAT coverage, historical key reissue, and whether staff-entered phone reports need a resident key remain open.

**FC5 scope:** Administrators can manage personnel, accounts, roles, permissions, categories, offices, routing rules, numbering schemes, Purok records, and GIS boundary datasets. Provides setup wizard background alignment and a collapsible floating setup guide widget for walking administrators through unconfirmed baseline items while retaining the full confirmation register.

**FC5 status:** Implemented across FC5.1 (accounts, roles/permissions), FC5.2 (categories, partner-agency routing, distinct fixed number formats `BLOT-{YEAR}-{SEQ:4}` / `CMP-{YEAR}-{SEQ:4}` / `CASE-{YEAR}-{SEQ:5}` / `SUM-{YEAR}-{SEQ:4}` / `REF-{YEAR}-{SEQ:4}` marked unconfirmed with the barangay, and fiscal year rollover safeguards), FC5.3 (Purok and GIS administration), FC5.4-UI (setup wizard layout with confirmed-on-save `barangay.*` settings in Step 3), and FC5.4 (9-step post-setup Setup Guide at `/admin/setup-guide` with data-derived readiness levels, shrunk floating readiness widget, and updated pending register). Targeted suites passed: `SetupGuideTest` + `SetupWizardTest` + `SetupMiddlewareTest` (16 passed, 137 assertions), `NumberingServiceTest` + `ComplaintToCaseDocketingTest` + `FormalRecordsEndToEndLifecycleTest` (20 passed, 175 assertions), and `FiscalYearRolloverTest` + `FiscalYearManagementTest` (7 passed, 43 assertions). Pint code styling clean.

**FC6 scope:** Accurate dashboard statistics, reliable statutory Reports Center (printable and exportable official reports with signature blocks and "DRAFT: Unconfirmed" badges), and a new visual Analytics tab providing 6 core views (volume over time, categories & status, Purok distribution with explicit unknown location handling, resolution performance, referral follow-up, and personnel workload) with CSV and print export.

**FC6 status:** Fully implemented and verified across FC6.1 (dashboard statistics & metric reconciliation), FC6.2 (Reports Center 11-report catalog & filters), FC6.3 (exports in CSV, XLSX, PDF, Print with formula injection prevention and history logging), and FC6.4 (new Visual Analytics tab with 6 visual views, matching query definitions, export pipeline, advisory labels, and role authorization). Test suites passed: 6 Monitoring and Reports Center Analytics tests (57 assertions), 8 Reports Center tests (118 assertions), 11 Dashboard tests (74 assertions), 5 Staff/Secretary dashboard tests (58 assertions), and 73 Admin feature tests (371 assertions). Pint code styling clean.

---

## 1. Summary of Completed Baseline Milestones

Foundation and pre-`TR3` baseline modules integrated on `dev`:

- [x] **TR1 — System Stabilization & Queue Reliability**: Complete (`ProcessNewReport` queued via `ShouldQueue`, duplicate-suggestion unique index, notification after-commit reliability).
- [x] **TR2 — Resident-Side Concern Intake, Pre-Submission AI & Provisional GIS (`TR2.1–TR2.6`)**: Prototype complete (`Report a Concern` resident wording, `POST /report/analyze-concern`, `BoundaryService` Point-in-Polygon engine, `POST /api/detect-location`, `GET /api/purok-boundaries`, provisional `calarian_simplified.geojson` and simulated `mock-purok-1`–`7` boundaries). **Official Barangay Calarian and Purok GIS boundaries remain pending external barangay data.** *(Note: `TR2` is resident-side only; staff geographic verification belongs to `TR3.4`).*
- [x] **Tasks 1–6 & Phase 0 / 0.5 Foundation**: Canonical 12 concern statuses, `no_action` with mandatory reason codes, `ReportStatusService::canTransition()`, recovery transitions (`merged -> under_review`), foundation schema, and working-days engine (`App\Support\WorkingDays`).
- [x] **WS1: Setup, Fiscal Years & Settings**: 5-step onboarding wizard (`/setup`), fiscal year lifecycle (`active`, `closed`, `locked`), numbering configuration (`{MM}` token), calendar holidays, automated backups (`app:backup`), and multi-year global search.
- [x] **WS2: People, Access & Reports Center**: Personnel directory, positions, signatory matrix (`SignatoryResolver`), 22 permission slugs in `RequiredDataSeeder.php`, 6 presets in `config/permission_presets.php` (`staff_full`: 19, `case_encoder`: 5, `reports_analyst`: 3, `case_reviewer`: 5, `vaw_focal`: 5, `minor_kagawad`: 3), and DILG compliance reports (`/admin/reports-center`).
- [x] **WS3 & WS4 (Legacy Case Baseline)**: Initial `cases` (`record_type`: blotter vs complaint) + `complaint_intakes` implementation, party directory, sequential summons, hearings, settlements, and CFA printables. *(Subject to `TR5.1 [AUDIT FIRST]` and 3-record reconciliation in `TR5`).*
- [x] **WS5: Agency Portal & Referrals Baseline**: Partner agency self-registration, admin verification, isolated Agency Portal (`/agency/referrals`), referral attachments, and 3-day follow-up tracking. *(Subject to `TR7.1 [AUDIT FIRST]`).*
- [x] **WS6 (Stretch): Legacy File Import**: Historical Excel/CSV import wizard (`/admin/imports`) without AI/OCR, with preview and batch rollback.
- [x] **WS7: Voice Reporting Prototype**: Record-and-transcribe intake for residents and hotline desk officers without telephony (`Decisions 77–80`).
- [x] **Users, Roles, Positions & Seeders Rework**: Canonical access tiers (`admin`, `staff`, `agency` via `App\Support\UserRole`), `User::position()` via `Personnel`, `RequiredDataSeeder` reference isolation, and `DemoDataSeeder`.

---

## 2. Active `TR3–TR9` Roadmap by Continuous Member Allocation

Per [`docs/BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md`](BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md) § 3.2, active implementation and verification are assigned across four continuous ranges:

### Member 1: `TR3` — Staff Intake & Classification (**Accepted under D-4; maintain and correct verified regressions**)
- **Scope**: `TR3.1-R1` through `TR3.8-R1` (reopen, re-audit, correct confirmed gaps, and re-verify **Concern Intake**: staff triage, AI override reason logging, `TR3.4` staff geographic/jurisdiction verification, `TR3.5` reporter/incident verification, duplicate-review & emergency safeguards, and initial disposition).
- **Current Position**:
  - `TR3.1-R1` is the immediate implementation-roadmap task in the Master Specification; Member 1 merged redo changes and recorded a 15-file regression report (`138 tests, 887 assertions`) in `PR #11` (`29b038d`).
  - **Acceptance record**: Decision D-4 records user acceptance of TR3 on 2026-11-29. The current audit's stale Gemini override test is test evidence to reconcile against the approved reason requirement; it does not reverse D-4.

### Member 2: `TR4–TR5` — Concern Management & Formal Records (**Current audit follow-up; original task IDs retained**)
- **`TR4` — Concern Management (`TR4.1–TR4.7`)**:
  - TR3 is accepted under D-4. Address TR4 findings identified in the current audit register while preserving approved workflows.
  - Assigned to me provides scoped work actions, acknowledgement, and per-assignment milestone history. Review report Step 3 provides the live staff monitor and verification controls. See the assignment workspace feature test for seeded accounts.
  - Preserve existing `TR4.1` and `TR4.2` (`ReportAssignmentService`, `reports.assign`, `WorkloadService`) work and address current TR4 findings, then complete any remaining `TR4.3–TR4.7` acceptance criteria.
- **`TR5` — Complaint, Blotter, and Barangay Case Management (`TR5.1–TR5.9`)**:
  - The TR5.1 code inventory has been performed in the current audit. Correct confirmed findings against D-1, D-6, and D-7 and retain historical records.
  - Keep **Blotter Entry**, **Complaint**, and **Barangay Case** explicit as three distinct official records across `TR5.2–TR5.9` (no automatic creation from a concern; Complaint acceptance/docketing timing follows confirmed procedure; `[CONFIRM WITH BARANGAY]` rules remain explicit; AI strictly advisory).

### Member 3: `TR6–TR7` — System Administration & Agency Workflow
- **`TR6` (`TR6.1–TR6.8`)**: Categories, offices/routing eligibility, permissions/roles, GIS boundary administration (official Barangay Calarian & Purok GeoJSON import when available), numbering, fiscal years, and settings confirmation register.
- **`TR7` (`TR7.1–TR7.7`)**: The current audit has inventoried existing referrals and agency portal behavior. Correct confirmed lifecycle and authorization findings, then complete remaining account governance, handoff/attachments, follow-up, and barangay-verification acceptance criteria.

### Member 4: `TR8–TR9` — Monitoring, Reports & Full-System Verification
- **`TR8` (`TR8.1–TR8.8`)**: Dashboards, KPI accuracy, hotspot/spatial analytics, DILG/KP statutory reports, exports, and audit logs.
- **`TR9` (`TR9.1–TR9.9`)**: Coordinate end-to-end cross-module verification, privacy/security audit, responsive UI checks, UAT runbook, and deployment readiness (without taking ownership of fixing defects inside Members 1–3 modules).
- **Current position (`2026-11-29`, Member 4 branch):** A provisional metric dictionary and wireframe exist; scoped dashboard/report accuracy work, focused regression coverage, and a TR9 verification/UAT evidence plan are implemented. Neither `TR8` nor `TR9` is complete. Remaining dependencies include source/status and role approvals, TR3.4 location provenance, TR5.1/TR7.1 audits, official GIS/formula confirmation, reconciliation, full cross-module verification, real-user UAT, backup/restore, and operational sign-off. See [`docs/TR8.1-METRIC-DICTIONARY-DRAFT.md`](TR8.1-METRIC-DICTIONARY-DRAFT.md) and [`docs/TESTING.md`](TESTING.md).

---

## 3. Historical Pre-Consolidation Backlog (`Tasks 1–14` — Reconciled Against `TR1–TR9`)

> [!NOTE]
> **Historical Context (`2026-11-19` to `2026-11-25`)**: Items below are preserved as historical implementation history from before the `2026-11-28` Master Specification consolidation. Where any item below conflicts with [`docs/BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md`](BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md)—specifically **Task 8** (resident label is now **Report a Concern**, and the upfront VAWC screening gate was superseded by Decisions 85/92), **Task 9** ("two numbers, one record" is superseded by `TR5`'s three distinct records: Blotter Entry, Complaint, and Barangay Case), and **Task 12** ("Community reports" / "Cases & Blotter" renames are superseded by **Concern Intake**, **Concern Management**, and distinct formal-record navigation)—the **Master Specification governs**. Remaining engineering items may inform `TR3–TR9` only after review against their current task definitions (`Task 6`, `Task 13`, and `Task 14` were historical inputs to TR5/TR6/TR8). Task 1's release merge is separate from TR9 acceptance and is not an active Master Specification task.

### Task 1: Merge `dev` Branch into `main` (Release PR)
- **Goal**: Bring `main` (currently at Phase 0/WS1) up to parity with `dev` which contains WS1 through WS6, WS7, and the Users/Roles rework.
- **Scope**: Perform release merge or pull request from `dev` into `main`. Ensure CI/CD passes, Pint is clean, and 337 tests are green.

> **Historical release note:** This pre-consolidation merge proposal is not itself a TR9 exit criterion. The Master Specification defines TR9 verification and deployment-readiness evidence; any `dev` to `main` release merge remains a separate release decision.

### Task 2: Staff Review Page Redesign (Review Workspace)
- **Goal**: Streamline the staff review workspace to align with the status-to-action matrix in `docs/WORKFLOW.md` § 11.
- **Scope**:
  - **Status-Driven Action Panel**: Display exactly one clear primary action per lifecycle status (e.g. `Confirm and route` on `submitted`, `Propose resolution` on `in_progress`), moving secondary/override actions into a contextual menu.
  - **Unified Timeline**: Merge the **Activity Timeline** (`status_logs` + `info_requests`) and **Internal Notes** (`internal_notes`) into a single chronologically descending thread.
  - **Comparison Matrix**: Ensure resident input vs. Gemini AI suggestion vs. final value comparison is instantly readable on a 375px viewport without side-by-side overflow.

### Task 3: Staff Queue Redesign (Report Queue)
- **Goal**: Re-architect `/admin/reports` for high operational throughput.
- **Scope**:
  - **Next Action Column**: Replace vague status columns with a clear, imperative "Next Action" indicator (e.g., *"Needs Clarification"*, *"Ready to Route"*, *"Resolution Awaiting Confirmation"*).
  - **Lifecycle-Based Tabs**: Filter queue into intuitive operational tabs (`Needs Action`, `In Progress`, `Referred`, `Archived`).
  - **Emergencies Pinned**: Ensure emergency-flagged incidents always sort to the absolute top of every tab with high-contrast red alert styling.
  - **Queue Columns**: Remove unnecessary reporter contact column (respecting privacy and screen width); replace with Purok badge, Category chip, and relative age timer.

### Task 4: Resident Submission Form Refinement
- **Goal**: Maximize citizen submission completion rate while preventing priority score distortion.
- **Scope**:
  - **Dynamic Category Questions**: Keep dynamic questions strictly optional (`required: false`) with a maximum of 2 observable questions per category.
  - **Unselected Defaults**: Ensure situational toggles under "More details" (`is_ongoing`, `is_recurring`) default to unset (`""`), preventing pre-selected "No" answers from unintentionally depressing priority scores.
  - **Observable Guidance**: Tailor situational placeholders per category (e.g. Streetlight: *"Which pole or nearest landmark is unlit?"*).

### Task 5: Academic Thesis Documentation Alignment *(Historical / Branch-Specific)*
- **Goal**: Sync physical capstone deliverables with the revised software architecture.
- **Scope**:
  - Apply the requirement updates specified in `docs/ACADEMIC_DOCS_UPDATE.md` `(on feature/resident-portal-and-complaints; not yet on dev)` to the Requirements Blueprint (PDF) and Project Proposal (Word).
  - Once verified against the academic submissions, delete `docs/ACADEMIC_DOCS_UPDATE.md`.

### Task 6: Official Physical Forms & Templates Ingestion (3C Partial)
- **Goal**: Replace draft notice layouts and response templates with official Barangay Calarian wording and typography once physical forms are received.
- **Scope**:
  - Ingest the 5 official physical blank forms pending from the Barangay Secretary:
    1. **KP Form No. 7**: Summons notice layout.
    2. **KP Form No. 16**: Amicable Settlement agreement format.
    3. **KP Form No. 20**: Certificate to File Action (CFA).
    4. **Physical Blotter Logbook Page**: Official layout / column format used at barangay hall intake.
    5. **DILG KP Yearly Accomplishment Report**: Specific local reporting variation submitted to DILG.
  - Confirm which blotter document is used at intake (physical logbook vs extract printable).
  - Confirm pending items at `/admin/settings/pending` and update Blade print views to remove `<x-ui.draft-watermark>`.

### Task 7: Voice Reporting Prototype (WS7) — Record-First Intake
- **Goal**: Implement "record first, AI fills the form" intake for residents and hotline desk officers without telephony infrastructure.
- **Phases**:
  - [x] **Phase A: Shared Backend (No UI)**:
    - [x] Inspection & discovery (clarified PII isolation amendment, consent tracking, empty description root cause).
    - [x] Added `consent_recorded_by` nullable foreign key to `reports` table (migration `2026_12_02_800001_add_consent_recorded_by_to_reports_table.php`).
    - [x] Configured settings: `voice.extract_contact_from_audio` (default true), `voice.resident_extract_contact` (default false), `voice.resident_recording_enabled` (default true), `voice.daily_analyze_limit` (default 100), `voice.audio_retention_days` (default 90, counted from report closure for attached audio).
    - [x] Added `GeminiService::analyzeVoice()` single-call multimodal extraction returning transcript, description without PII, and structured form fields in strict JSON with prompt-injection defense.
    - [x] Built `VoiceAnalyzeService` with MIME validation, duration capping (120s), daily limit fallback, Philippine phone normalization (`09XXXXXXXXX`), purok/category/urgency validation, and mock scenarios (`full`, `no_contact`, `partial`, `unclear`, `emergency`).
    - [x] Built endpoints: `POST /report/voice/analyze` (resident) and `POST /admin/reports/phone/analyze` (staff).
    - [x] Updated audio retention purge: attached audio retention counted from report closure date; unattached keeps 24h expiry.
    - [x] Comprehensive test suite: `tests/Feature/Voice/VoiceAnalyzeTest.php` (13 tests, all passing).
    - [x] Regenerated `docs/ROUTES.snapshot.json` and updated documentation suite.
  - [x] **Phase B: Staff "Log phone report" UI**:
    - [x] Record-first intake layout (`resources/views/admin/reports/phone.blade.php`) with secondary "Fill in manually instead" bypass link.
    - [x] Verbal consent gate strictly ABOVE recorder with read-aloud script card; recorder disabled until checked.
    - [x] Staff audio mode support ("Record call (speakerphone) or dictate a summary") without optional labeling.
    - [x] Audio player preview and collapsible staff-only transcript panel ("What was said") with raw transcript.
    - [x] Pre-fill engine with "From recording" badges (dynamic badge removal on input edit), "Not provided" placeholder styling, and preservation of manually typed text across re-recordings.
    - [x] Clarity handling (partial banner and unclear verification banner; unclear sets `needs_verification` with empty fields).
    - [x] Emergency 911 prompt and pre-checked emergency confirmation.
    - [x] Form submission saving `consent_recorded_by = auth()->id()` alongside `consent_at`.
    - [x] Comprehensive test suites: `tests/Feature/Voice/StaffPhoneReportIntakeUiTest.php` (8 tests) and updated `tests/Feature/Voice/PhoneReportIntakeTest.php`.
  - [x] **Phase C: Resident form UI**:
    - [x] "Quick report by voice" strip at top of single-card resident form with secondary "or fill in the form yourself below" link.
    - [x] Explicit consent line directly above the strip's record button ("My recording is processed by AI and seen by barangay staff only") with button label "I agree, start recording" (setting `voice_consent_at`; Data Privacy checkbox never auto-ticked).
    - [x] Category made optional on resident form ("Choose a category (optional)"), nullable validation, and graceful unclassified handling.
    - [x] Dynamic pre-fill engine: PII-free description, category chip selection with deselect ability, emergency checkbox pre-tick with "From recording, please confirm", purok, landmark, and contact inputs.
    - [x] "From recording" badge placement and dynamic removal on user edit.
    - [x] Auto-expanding collapsed contact sections ("More details", "Get updates") when contact details are extracted.
    - [x] Strict anonymity: immediate UI clearing of AI-filled contact inputs and server-side drop when anonymous is checked.
    - [x] Clarity handling (friendly banners for clear, partial, and unclear/failed audio).
    - [x] Provenance JSON and original AI description persistence on `report_audios` (never storing contact values in provenance).
    - [x] Admin review page provenance chips ("From recording", "Edited after recording", "Edited by resident", "Not chosen by resident").
    - [x] Comprehensive test suite: `tests/Feature/Voice/ResidentVoiceIntakeTest.php` (7 tests, all passing) and updated `tests/Feature/Voice/VoiceAnalyzeTest.php`.
  - [x] **Phase D: Review page + final docs pass**:
    - [x] "Not provided" (muted italic: `.review-not-provided`) rendered on review page (`/admin/reports/{report}`) for unstated caller contact (name, phone, email) and location details on voice and phone-log reports.
    - [x] Source badges ("Voice report", "Phone intake") displayed prominently in review page header.
    - [x] End-to-end `needs_verification` flow: prominent amber banner, audio player preview, verification form (`POST /admin/reports/{report}/audio/verify`), unverified draft tag, client-side route button disabling, and server-side transition blocking.
    - [x] Verification action: staff verify audio, update report description, log audit trail, clear unverified draft status, and unblock forward routing.
    - [x] Clean data exports: CSV exports (`/admin/reports/export`, `/admin/cases/export/csv`) and printable tracking slips emit empty strings (`""`) for unstated/missing fields and never output UI placeholder "Not provided".
    - [x] Accuracy-test checklist and benchmark evaluation protocol documented in `docs/ACADEMIC_DOCS_UPDATE.md` `(on feature/resident-portal-and-complaints; not yet on dev)` for Chapter 6 academic evidence.
    - [x] Comprehensive test suite: `tests/Feature/Voice/VoiceReviewAndVerificationTest.php` (7 tests, all passing).
    - [x] Full test suite and Pint linting verification.

### Task 8: Resident Entry Screen (3 buttons), Wrong-Door Notice, Guest/Anonymous Community Reports, and VAWC/BCPC Guidance Screen
- **Goal**: Deliver the resident entry screen guiding citizens between emergencies, community problems, and dispute complaints, while introducing frictionless guest and anonymous community reporting and safety exclusions.
- **Scope**:
  - Refactor `resident/create.blade.php` to display three touch-friendly buttons: Emergency (`--red`), Report a Community Problem, and File a Complaint (no "File a Blotter" button).
  - Add non-blocking wrong-door notice banner on Community Problem form directing interpersonal disputes to the complaint form.
  - Implement guest reporting (no login required) and "Report anonymously" checkbox (clears and disables name/contact; stores no IP/device ID).
  - Add upfront confidential screening question for VAWC and child protection concerns, rendering bilingual emergency hotline guidance (from settings) with a "Leave this page" quick-exit button and zero database persistence.

### Task 9: Resident Complaint Intake and Staff Pending Intake Tab
- **Goal**: Allow residents to submit dispute complaints online as pending intake requests, and provide staff with an operational review queue and one-click docketing.
- **Scope**:
  - Build `GET /complaint`, `POST /complaint`, and `GET /complaint/received` capturing 5Ws, rights violated, relief requested, complainant and respondent free-text info, and RA 10173 consent.
  - Enforce rate limiting (`throttle:3,10`) and honeypot spam protection; ensure acknowledgement reveals no case status or respondent information.
  - Create `complaint_intakes` table (WS3 prefix `2026_12_01_30NNNN_`).
  - Add "Pending intake" tab to Cases Docket (`GET /admin/cases?tab=pending_intake`) with fixed table layout and mobile card stacks.
  - Implement "Docket this" action prefilling the WS3 intake form, confirming parties, generating the case in status `filed`, and logging the blotter entry reference (two numbers, one record).
  - Implement "Redirect / Reject" modal with mandatory outcome reason and written explanation.

### Task 10: Case Pre-Summons Eligibility, First-Meeting Clock Start, and Non-Appearance Handling
- **Goal**: Strengthen statutory Katarungang Pambarangay compliance in case proceedings.
- **Scope**:
  - Implement pre-summons classification step and informational eligibility screening checklist card (same barangay residency, KP legal scope, non-confidentiality, residency verification).
  - Add `first_meeting_on` to cases and start the 15-working-day mediation clock from first meeting before the Punong Barangay (fallback to `filed_on`).
  - Update summons model to track `served_by` ("who delivered it") and service results (`received`, `refused`, `not_found`, `other`).
  - Update hearings to record attendance (`appeared`, `failed_to_appear`).
  - Implement non-appearance procedural safeguards: record respondent absence in minutes, bar connected counterclaims, display extended soft warning when escalating from mediation without Pangkat constitution, and render day-based "Ready for next step: endorse to Pangkat" indicator at 15 working days without settlement.

### Task 11: Printable Templates and Signatory Mapping
- **Goal**: Generate complete, DRAFT-watermarked legal printables for Katarungang Pambarangay proceedings.
- **Scope**:
  - Build printable Blade templates: Blotter certified extract, Formal Complaint form, Summons notice, Conciliation notice of hearing, Amicable Settlement agreement, and Certificate to File Action (CFA).
  - Wire dynamic signatory resolution through `SignatoryResolver::forDocument()` without hardcoded names (PB for summons/notices/referrals, Pangkat Chairman for CFA and conciliation notices, Secretary for blotter extract).
  - Ensure all unconfirmed printables render `<x-ui.draft-watermark>`.
  - Ensure data exports emit empty strings for unstated fields without leaking UI placeholders.

### Task 12: Page Rename (Community reports / Cases & Blotter)
- **Goal**: Standardize page headers and navigation labels to match municipal terminology.
- **Scope**:
  - Update `<x-layout.sidebar>`, page titles, and breadcrumbs: rename "Report Queue" to "Community reports", and "Barangay Cases" to "Cases & Blotter".
  - Ensure all changes are presentation-only: underlying routes, controller endpoints, database tables, and permission slugs remain untouched.

### Task 13: Setup Wizard Staff & Preset Assignment (1D Partial)
- **Goal**: Expand initial setup onboarding to allow user provisioning before system lock, and establish dedicated presets for sensitive case handling.
- **Scope**:
  - Add an optional step (Step 5b: Staff Invitation & Preset Assignment) to `/setup` so the initial administrator can register staff accounts and assign permission presets prior to concluding setup and locking `/setup`.
  - Add dedicated permission presets in `config/permission_presets.php` pending Adviser and Secretary review:
    - `vaw_focal`: VAW Focal Person access (includes `cases.view`, `cases.view_confidential`, `reports.view`, `reports_center.view`, `dashboard.view`).
    - `minor_kagawad`: Kagawad handling disputes with minors (includes `cases.view`, `cases.view_confidential`, `dashboard.view`).
  - Keep current post-setup user assignment at `/admin/users` fully supported.

### Task 14: Numbering & Signatory Fallback Cleanup (Audit Remediation)
- **Goal**: Remediate numbering format alignment and clean up hardcoded signatory titles identified in the codebase audit.
- **Scope**:
  - Fixed distinct number formats in `NumberingService` (`BLOT-{YEAR}-{SEQ:4}`, `CMP-{YEAR}-{SEQ:4}`, `CASE-{YEAR}-{SEQ:5}`, `SUM-{YEAR}-{SEQ:4}`, `REF-{YEAR}-{SEQ:4}`), marked **unconfirmed with the barangay**; existing records retain their historical numbers without renumbering.
  - Refactor `@empty` fallback blocks in `resources/views/admin/reports-center/print.blade.php:137,142` and `resources/views/admin/reports-center/show.blade.php:269,274` to render generic blank lines (`"Authorized Signature"` / `"Barangay Official"`) matching `partials/signatory-block.blade.php`, removing hardcoded "Barangay Secretary" and "Punong Barangay" fallback strings.
