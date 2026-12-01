# Testing Strategy & Verification Guide

## Complaint particulars AI review

`ComplaintAiReviewTest` covers walk-in and blotter sources, safe extraction, the outbound payload, retry after HTTP or malformed responses, on-demand analysis of an unsaved narrative, direct authorization, and atomic particulars and audit saving. `ResidentComplaintAiIntakeTest` covers automatic online analysis and asserts that its suggestion leaves the submitted particulars intact.

The outbound payload has no structured party fields. Tests exercise removal of recorded names and addresses and contact patterns embedded in prose. Free-text redaction can miss an unrecognized identifier. These tests use fake Gemini responses and do not cover live-provider behavior.

| Verification | Result |
| --- | --- |
| Final complaint AI, online intake, complaint workflow, and staff docketing suites | 29 passed, 343 assertions. |
| Clean `33f28ec` baseline with isolated SQLite and PHP memory limit of 768 MB | 798 tests, 5,443 assertions, 51 failures and 5 errors. |
| Full implementation run across six isolated shards before final corrections | 803 tests, 5,610 assertions, 53 failures and 6 errors. All 56 baseline failures and errors matched by test name. They included seven Concern AI failures or errors and two formal-record clarification/referral assertions. |
| Rechecks of the three additional full-run failures | The final targeted run passed the read-only control assertion and restored the docketed retry form's error redirect. The backup download test passed in isolation with 4 assertions after a Windows ZIP rename error in the full run. |
| Style and assets | Pint passed on the changed PHP files. Full Pint reported style issues in 24 other files. The Vite build passed with the native config loader. |

The full suite was run before the last fixes. The final targeted rechecks above cover those changes. The sample walkthrough below has not been run against an actual complaint.

### Manual QA for CMP-2026-0008

1. Open the blotter-sourced complaint on a development copy as an editor. Confirm the initial analysis state, the original narrative and relief, and the available intake actions.
2. Click **Analyze with AI**. Confirm that typing remains possible during analysis, that the badge and confidence update, and that the denominator counts only supported suggestions.
3. Use **Use AI suggestion** and **Accept AI suggestion** on separate fields. Try **Use original** on a field and then **Accept all AI suggestions**. Confirm the final inputs and live reviewed count update. Open the complaint in a second tab to verify that the saved values still match the original record.
4. Edit the narrative manually. Confirm the outdated badge and **Re-analyze**. Save the particulars, reopen the complaint, and confirm the final values, preserved original text, and audit entries for the draft choices and final sources.
5. On the development copy, simulate an unavailable or failed AI response and check **Retry** and manual save. Check that a view-only account can read the suggestions and cannot apply or save them.

`DirectoryQueueLayoutTest` seeds paginated results for the blotter, complaint, hearing, referral, user account, and partner agency registration directories. It verifies that filters and searches survive pagination and that each directory renders the shared empty state. The agency workflow test verifies the office-scoped dashboard at the unchanged `/agency/dashboard` URL using the `agency.referrals.dashboard` view.

Edge comparison used a seeded, isolated development database at 1280 px and 375 px. The six directories and agency dashboard fit the viewport without horizontal page overflow. The six directory toolbars matched the report queue padding. Their mobile cards retain each directory’s own labeled columns. The user actions menu fit within the table at both widths.

Agency and staff Reports queue tests cover search, status filtering, preserved pagination query strings, empty results, detail links, and isolation. The staff list test enables committee detail visibility and confirms that the Reports list still excludes other assignees’ records.

For the agency dashboard, run `php artisan migrate` and `php artisan db:seed --class=DemoDataSeeder` on a development database. Sign in as the seeded CSWDO agency account and open `/agency/dashboard` and `/agency/referrals`. Dispatch referrals to CSWDO and a second agency to check isolation. Use a pending referral with a past follow-up date and a closed referral with a resolved outcome to exercise the overdue and completion metrics. The agency feature test checks office isolation in the recent list, total count, and report search, plus the dashboard login redirect.

Assigned to me uses the shared list toolbar at `/assignments`. The assignment workspace feature test checks that searching for a tracking code returns the current assignee’s matching concern and excludes a concern assigned to another staff member.

For the internal assignee Dashboard, seed `DemoDataSeeder` on a development database and sign in as `kagawad.health@calarian.gov.ph` with the demo password. Login opens `/assignments/dashboard`. The Reports sidebar item opens `/assignments`. Route concerns to that user and a second assignee, give one of the first user’s concerns a past target date, and resolve one through the configured closure flow. `AssignedReportWorkspaceTest` checks access, isolation under committee visibility, all metric values, monthly chart series, overdue ordering, the empty state, and login routing.

The assignment sidebar change passed `AssignmentsWorkflowAndResolutionTest` (3 tests, 34 assertions) and the Vite build. A JavaScript check simulated Turbo's before-render event for Dashboard, Reports, an assignment detail, and a return to Dashboard. It verified both the active class and `aria-current`. The headless browser run did not complete the navigation sequence. The broader `PortalNavigationTest` run reported a separate server-rendered staff preset expectation for the Analytics menu item.

Agency referral detail was checked in headless Edge at 375 px with a seeded, isolated SQLite database. The acknowledged pipeline rendered, the dossier and action tabs switched by mouse and keyboard, and the tested panels fit without horizontal page scroll. Agency feature coverage checks the dispatched, acknowledged, and action-taken views and a closed referral linked only to a Barangay Case.

The December 1 agency layout update passed the combined agency and assignment resolution suites (72 tests, 427 assertions). Coverage includes the action order, progress and proof photo uploads to private referral storage, and the validation error when resolution is submitted without a photo or reason. Headless Edge checked the rendered referral at 375 px and 1280 px frame widths. All tested dossier and action panels fit, the arrow keys switched actions, and a custom update type was included in the form data. The Vite build passed with its native config loader. Pint passed on the changed PHP files; the full Pint check reported 24 style failures in other files.

`AssignedReportWorkspaceTest` verifies assignment milestone backfill, acknowledgement retries, current-assignee authorization, progress, resolution proposal, return reasons, and reassignment resets.

The seeded assignment scenario checks the staff Step 3 pipeline, monitor responses after acknowledgement and progress, and the verification panel after a proposal. A headless Edge run against an isolated seeded SQLite database confirmed that those updates appeared in the already-open staff view without navigation. The combined assignment, concern lifecycle, staff case management, and agency suites passed 103 tests with 638 assertions.

`StaffCaseManagementTest::test_reviewed_concern_awaiting_information_can_continue_to_internal_work` checks that a reviewed concern awaiting clarification offers the internal routing action in step 2 and opens Work & Resolve after staff confirm the route.

The assignment workspace feature suite checks thread privacy, unread counters, authorized photos, and access before and after reassignment alongside the seeded intake and committee workflow.


`AssignedReportWorkspaceTest` covers assignment visibility, guarded endpoints, private instructions, progress, proof, and return to staff. Its seeded demo scenario routes a concern as Tanod Desk and checks access after login as both committee chairs.

`StaffDashboardTest` covers demo account login and landing views, permission-specific widgets, agency isolation, and office scoping even when a different office is supplied in the URL. `DashboardTypeTest` verifies resolver priority. `DashboardControllerTest` exercises the full admin metrics and the minimal staff dashboard separately.

`PortalNavigationTest` exercises the demo role landing pages, exact staff preset sidebar menus, denied module and action URLs, and the landing fallback for staff without dashboard access.

Admin layout verification was run on the working tree based on starting commit `9f18d56` (2026-11-30):

| Command / scope | Result |
| --- | --- |
| `php artisan test tests/Feature/ReportQueueAndInfoThreadTest.php` | Passed: 8 tests, 57 assertions. |
| `php artisan test tests/Feature/Admin/FiscalYearManagementTest.php tests/Unit/FiscalYearServiceTest.php` | Passed: 8 tests, 22 assertions. |
| `php artisan test tests/Unit/NumberingServiceTest.php tests/Feature/AdminSettingsTest.php` | Passed: 12 tests, 120 assertions. |
| Personnel, party-directory, and legacy-import suites | Passed: 14 tests, 136 assertions. |
| `php artisan test --filter=test_admin_can_manage_response_templates` | Passed: 1 test, 11 assertions. |
| User and settings suites | 17 passed, 3 failed among 20 tests. One password-change redirect assertion expects `/admin` while current portal navigation redirects to `/`; two numbering assertions disagree with current referral format and required-format validation. These are unrelated to the layout edits and were not changed. |
| `vendor/bin/pint --test` | Failed on 16 files outside the changed seeder. `vendor/bin/pint --test database/seeders/ResponseTemplateSeeder.php` passed. |
| `node --check resources/js/app.js`; `git diff --check` | Passed. Git emitted line-ending conversion notices for existing CRLF files; no whitespace errors. |

Playwright and a browser-control tool are unavailable in this environment. No screenshots or visual assertions at 1366, 1536, 1920, 1024, 768, or 390 px were performed. The create/edit template view forms were not separately covered by an existing feature test.

FC2.1 review regressions cover AI acceptance, required override reasons, audit history, jurisdiction justification and saved assessment metadata. The triage rendering check also covers restored selections, including a return to matching AI recommendations. Responsive browser acceptance remains open.

Testing standards, CLI commands, test suite organization, and the client demonstration runbook for **Barangay Problem Reporting and Management System**, aligned with [**`docs/BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md`**](BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md) (`2026-11-28`).

> **Environment & Honest Reporting Rule**: PHPUnit uses SQLite `:memory:` (`pdo_sqlite` PHP extension required). Always report actual command execution honestly—never claim tests passed if tests were not executed or if the local CLI environment lacks `pdo_sqlite`.
>
> **TR9 evidence boundary:** The dated test-count comment, client demonstration script, and responsive checklist below are not a completed TR9 verification or role-based UAT sign-off. Use [`docs/BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md`](BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md) §§ TR9.1–TR9.9 for the required verification scope. This guide does not record TR9 exit approval.

---

## 1. Testing Commands

Tests execute in an isolated SQLite `:memory:` database with dummy mail drivers and mocked Gemini API clients.

```sh
# Run entire test suite (337 tests, 2,253 assertions as of 2026-11-24)
php artisan test

# Run a specific feature test file
php artisan test tests/Feature/StaffCaseManagementTest.php

# Run an isolated test method by name filter
php artisan test --filter=test_staff_can_assign_report_to_office

# Verify code style and formatting
./vendor/bin/pint --test

# Clear cached config prior to running tests
php artisan config:clear

# Foundation Onboarding & Demo Commands
php artisan app:empty                # Wipe DB & seed required baseline placeholders for /setup testing
php artisan app:demo                 # Wipe DB & seed full demo dataset with active FY, cases & accounts

# Backup & Restore CLI Verification
php artisan app:backup               # Dumps DB + archives storage/app/private & public to private backups/
php artisan app:restore {file} --force # Puts app in maintenance, restores DB and files, runs migrations
```

### Test Credentials (from `php artisan app:demo`):
- **Admin (Barangay Captain)**: `admin@calarian.gov.ph` / `password123` (role: `admin`, position: `punong_barangay`)
- **Admin (Barangay Secretary)**: `secretary@calarian.gov.ph` / `password123` (role: `admin`, position: `barangay_secretary`, Secretary Q6)
- **Staff (Desk Officer / Tanod)**: `staff@calarian.gov.ph` / `password123` (role: `staff`, preset: `staff_full`, position: `barangay_tanod`)
- **Encoder (Records Clerk / Lupon Member)**: `clerk@calarian.gov.ph` / `password123` (role: `staff`, preset: `case_encoder`, position: `lupon_member`)
- **Reviewer (Kagawad Peace & Order)**: `reviewer@calarian.gov.ph` / `password123` (role: `staff`, preset: `case_reviewer`, position: `kagawad_peace_order`)
- **Agency (CSWDO Partner Officer)**: `cswdo@zamboanga.gov.ph` / `password123` (role: `agency`, linked to CSWDO external office)

### Testing with Fiscal Years & Seeders
- In `tests/TestCase.php`, `completeSetup()` runs automatically by default, creating an active fiscal year for the current year.
- To test cold-start installation workflows, invoke `$this->withoutSetup()` in your test method, which disables completion flags and triggers `/setup` redirection checks.
- For idempotent seed testing, run `php artisan test tests/Feature/SeederTest.php`.

---

## 2. Test Suite Structure

The test suite extends `Tests\TestCase` and is organized into functional feature suites:

| Test File | Critical Coverage Scope |
| :--- | :--- |
| `tests/Feature/ResidentReportingPhase9Test.php` | Single-card submission, required consent, client photo handling, dynamic question schemas, public reference generation, and authorized resident tracking lifecycle. |
| `tests/Feature/StaffCaseManagementTest.php` | Staff authentication, triage queue sorting, 3-way review card comparison, manual status updates, and proof photo uploads. |
| `tests/Feature/ReferralAndProofWorkflowTest.php` | Mode B referral creation, `REF-YYYY-NNNN` generation, printable letter views, and agency update logging. Asserts follow-up date (3 days per Secretary answer [A Q12]). |
| `tests/Feature/ReferralsAndRoutingDirectoryTest.php` | Unified destination directory (`offices`), internal vs external filtering, and deactivation constraints. |
| `tests/Feature/ReportProgressUpdateTest.php` | Milestone updates (e.g. work started, inspection scheduled) and progress update logging. |
| `tests/Feature/ReportQueueAndInfoThreadTest.php` | Two-way `info_requests` clarification threads and resident reply integration. |
| `tests/Feature/ReportPrivacyAndValidationTest.php` | RA 10173 compliance: reporter PII exclusion from public endpoints, maps, and AI prompts. |
| `tests/Feature/ResidentTrackingAuthorizationTest.php` | FC1.1: public map/nearby credential privacy, reference-code denial, private-key guest/anonymous access, session-bound confirmation, and unauthorized mutation denial. |
| `tests/Feature/GeminiExtractionTest.php` | Structured Gemini JSON extraction, prompt injection defense, emergency flag detection, and API failure fallbacks. |
| `tests/Feature/AdminSettingsTest.php` | Role authorization gates, category question builder updates, priority weight persistence, and audit logging. |

### FC1.1 Focused Verification (2026-11-30)

The correction was based on `dev` at `b0ed10b` and verified with focused suites; this is not a full TR9 exit run.

| Command | Result |
| :--- | :--- |
| `php artisan test tests/Feature/ResidentTrackingAuthorizationTest.php` | Passed: 5 tests, 47 assertions. |
| `php artisan test tests/Feature/ResidentReportingPhase9Test.php` | Passed: 14 tests, 113 assertions. |
| `php artisan test tests/Feature/StaffPagesTest.php` | Passed: 9 tests, 111 assertions. |
| `php artisan test tests/Feature/ReportPrivacyAndValidationTest.php` | Passed: 27 tests, 165 assertions. |
| `php artisan test tests/Feature/NotificationWorkflowTest.php` | Passed: 17 tests, 77 assertions. |

Total across these non-overlapping focused suites: 72 passed tests and 513 assertions. Coverage includes code-only denial, private-key path denial, authorized resident confirmation and feedback, anonymous receipt key delivery, map/nearby payload privacy, clarification, confirmation, reopening, secure email fragment handoff, and tracking view regression. New online-submission keys are confirmed hash-indexed and encrypted at rest. Staff-entered phone reports do not currently receive a resident key and remain staff-managed. A browser was not available for FC1.1; static client handoff assertions passed. The latest interactive browser limitations remain the separately dated audit evidence above.

The full `php vendor/bin/pint --test` run still reports these 14 existing files; targeted Pint passed on FC1.1 PHP changes:

- `app/Http/Controllers/Admin/BoundaryDatasetController.php`
- `app/Http/Controllers/Admin/PersonnelController.php`
- `app/Http/Controllers/Admin/ReferralActionController.php`
- `app/Http/Controllers/Admin/UserController.php`
- `app/Services/BoundaryImportService.php`
- `tests/Feature/Admin/BoundaryImportTest.php`
- `tests/Feature/Admin/ControlledReferenceDataTest.php`
- `tests/Feature/Admin/UserAccountSafetyTest.php`
- `tests/Feature/Agency/AgencyWorkflowInventoryDefectsTest.php`
- `tests/Feature/Agency/ReferralFollowUpAndHistoryTest.php`
- `tests/Feature/Agency/ReferralPreparationAndEligibilityTest.php`
- `tests/Feature/Agency/ReferralTransmissionAndInboxTest.php`
- `tests/Feature/Agency/ReferralUpdatesAndOutcomesTest.php`
- `tests/Feature/ConcernManagementLifecycleTest.php`

### Implemented Workstream Feature Test Suites
- `tests/Feature/Setup/SetupWizardTest.php` (WS1): Complete 5-step wizard, resume on step, admin creation, fiscal year activation.
- `tests/Unit/WorkingDaysTest.php` (WS1/Phase 0.5): Weekend skips, holiday exclusions from `calendar.holidays`, deadline boundaries.
- `tests/Feature/People/PersonnelAndSignatoriesTest.php` (WS2): Resolves document signers by date, position, and case Pangkat Chairman.
- `tests/Feature/Cases/CaseDocketAndManagementTest.php` (WS3): Blotter vs complaint, trimmed party form, case duplicate detection, party merging.
- `tests/Feature/CaseActions/HearingTest.php` & `SummonsLifecycleTest.php` (WS4): 15-working-day mediation clock, summons without limit, settlement agreement, CFA generation.
- `tests/Feature/Agency/AgencyWorkflowTest.php` (WS5): Registration with ID/letter upload, Secretary approval, scoped referral visibility, attachments on private disk.
- `tests/Feature/Imports/LegacyImportTest.php` (WS6): Sample 100-row Excel import, mapping preview, conflict detection, batch rollback.
- `tests/Feature/Auth/UserRolePositionReworkTest.php`: Canonical role validation, `personnel` role migration, seeder idempotency, confidential case isolation.

### Voice Reporting & Phone Intake Suite (WS7: Record-First Prototype)
- `tests/Feature/Voice/VoiceAnalyzeTest.php`:
  - Staff analyze endpoint (`POST /admin/reports/phone/analyze`): requires `reports.log_phone` permission; full multimodal extraction with Gemini mock/fakes; returns transcript, suggestions (category & urgency), extracted caller contact.
  - Resident analyze endpoint (`POST /report/voice/analyze`): rate-limiting (`throttle:3,10`); never returns raw transcript; never pre-selects category or urgency; strips contact details on anonymous submissions; daily limit fallback.
  - Normalization & validation: Philippine mobile formats (`09XXXXXXXXX`), active purok lookup, active category validation, urgency constraint (`Low`, `Medium`, `High`, `Critical`).
  - Clarity handling: `clear`, `partial` (with notice banner), `unclear` (blocks pre-filling, sets `needs_verification` and `unverified_draft`).
  - Abuse protection: real MIME verification, duration constraint ($\le 120\text{s}$), daily limit check.
  - Audio retention purge: attached audio retention counted from report closure date (90 days).
- `tests/Feature/Voice/VoiceTranscriptionTest.php`:
  - Public transcription endpoint validation: duration limit ($\le 60\text{s}$), file size limit ($\le 10\text{MB}$), MIME type validation (`audio/webm`, `audio/mp4`, `audio/ogg`, `audio/wav`).
  - Rate-limiting verification (`throttle:5,1`).
  - Gemini transcription fakes: success (`done`), uncertain speech (`needs_verification`), unreadable audio/timeout (`failed`).
  - The Uncertainty Rule: asserts that when `transcript_status` is `needs_verification` or `failed`, guessed text is never inserted as the primary description, the report is accepted into `submitted` with a placeholder description, and "Confirm and route" is blocked until verified.
- `tests/Feature/Voice/VoiceAudioSecurityTest.php`:
  - Audio streaming authorization: verifies `GET /admin/reports/{report}/audio` requires `auth`, `role:staff`, and `reports.view`.
  - HTTP Range header verification (206 Partial Content) and `Cache-Control: private, no-store`.
  - Data privacy assertion: verifies voice audio tokens and files are strictly absent from public map endpoints, `/api/nearby-reports`, notification emails, and resident tracking views.
- `tests/Feature/Voice/PhoneReportIntakeTest.php`:
  - Permission enforcement: verifies `/admin/reports/phone` requires `reports.log_phone` permission.
  - Mandatory verbal consent validation (`verbal_consent = true`) and staff recorder tracking (`consent_recorded_by`).
  - Staff phone-intake public reference response; resident bearer keys are issued by online resident submissions, not by desk-entered phone reports.
- `tests/Feature/Voice/StaffPhoneReportIntakeUiTest.php`:
  - Staff "Log phone report" UI verification: requires `reports.log_phone` permission.
  - Record-first workflow: verbal consent gate strictly ABOVE recorder, read-aloud spoken script card, recorder locked until verbal consent checked.
  - Secondary manual link ("Fill in manually instead") allows desk officers to skip audio recording.
  - Staff audio reality: displays "Record the call (speakerphone) or dictate a summary" without optional label.
  - Pre-fill markup: "From recording" badge, "Not provided" muted placeholders, and helper prompts for unstated required fields.
  - Clarity banners: partial clarity banner and unclear audio verification banner.
  - Emergency 911 prompt and pre-checked emergency confirmation.
- `tests/Feature/Voice/ResidentVoiceIntakeTest.php`:
  - Resident report intake with optional category: submits successfully with `category_id = null`, verifies null-safety across routing, priority calculation, and status logs.
  - Resident reporting view: verifies "Quick report by voice" strip at top, consent line and button label, "Choose a category (optional)" title without required asterisk, and hidden strip when `voice.resident_recording_enabled = false`.
  - Resident voice analysis: returns suggested category and extracted contact when enabled, strictly excludes raw transcript and urgency, drops contact details on anonymous submissions.
  - Audio provenance and review page: asserts `report_audios.provenance` JSON and `ai_description` storage, and verifies staff review page renders "From recording", "Edited after recording", "Edited by resident", and "Not chosen by resident".
- `tests/Feature/Voice/VoiceReviewAndVerificationTest.php`:
  - Review page rendering: verifies "Not provided" (muted italic: `.review-not-provided`) displays for null contact and location fields; verifies source badges ("Voice report", "Phone intake") in page header.
  - Verification banner & action: verifies prominent amber banner, audio player, verification form, unverified draft tag, and `data-has-unverified-audio="true"`.
  - Routing blocking & unblocking: asserts that forward routing attempts (`PATCH /admin/reports/{report}/route`) are strictly blocked when audio needs verification; asserts that staff verification (`POST /admin/reports/{report}/audio/verify`) updates description, logs audit event, clears unverified draft, and unblocks routing.
  - Provenance badges: verifies review page displays "From recording", "Edited after recording", "Edited by resident", and "Not chosen by resident".
  - Data export cleanliness: verifies `/admin/reports/export` CSV stream outputs empty strings (`""`) for unstated/missing fields and never emits UI placeholder "Not provided".
- `tests/Feature/Voice/AudioPurgeCommandTest.php`:
  - `php artisan app:purge-audio`: verifies audio files older than `voice.audio_retention_days` (counted from report closure for attached audio) and orphaned uploads older than 24h are deleted from the `private` disk while transcript text and report records are preserved.
  - Audit logging: asserts audit log entries are generated for all audio streaming, verification, and purge events.

---

## 3. Client Demonstration Runbook (10-Step Demo Script)

Use this step-by-step walkthrough for thesis defenses, official client demonstrations, and stakeholder reviews:

1. **System Setup & Fresh Installation**:
   - Run `php artisan app:empty`.
   - Open `/setup` in browser. Complete the 5-step onboarding wizard: environment check, create administrator account, enter Barangay Calarian profile, set active fiscal year, and review seeded baseline personnel. (Staff accounts and granular permissions are assigned post-setup at `/admin/users`).
2. **Mobile Resident Submission**:
   - Open `/` in a browser resized to a phone viewport ($375\text{px}$).
   - Highlight the single-card layout, emergency 911 hotline prompt, and data privacy notice.
   - Fill out an incident report (e.g., Taglish drainage complaint, attached photo, map pin in Calarian).
   - *(Optional Planned WS7 Demo)*: Demonstrate the optional "Record instead of typing" recorder. In demo mode with `voice.demo_sample_enabled` or `local` environment, click "Use sample recording" to demonstrate canned transcription without requiring microphone hardware or an active Gemini API key. Show text populating into description for review and editing before submission.
   - Submit and display the generated `BRG-XXXXXX` public reference and separate private access key.
3. **Staff Triage & AI Comparison**:
   - Log in at `/login` as staff (`staff@calarian.gov.ph` / `password123`).
   - Open `/admin/reports` and show the queue sorted by the numerical priority score.
   - Open the submitted report to demonstrate the **3-way comparative review**: Resident Input vs. Google Gemini Suggestion vs. Final Decision.
4. **Human-in-the-Loop Review Gate**:
   - Demonstrate that "Confirm and route" is blocked until category and urgency have been verified.
   - Edit a field, accept AI suggestions, and confirm review.
5. **Mode A Internal Dispatch & Resolution Proof**:
   - Assign the report to an internal barangay committee with an SLA deadline (`routed`).
   - Log progress note and upload resolution proof photos (`awaiting_confirmation`).
   - On resident tracking page, inspect photo proof, submit 5-star rating, and verify resolution (`resolved`).
6. **Mode B External Agency Referral**:
   - Triage a report outside barangay authority (e.g., major water main rupture).
   - Select external jurisdiction (Mode B) to generate a formal `REF-YYYY-NNNN` referral letter with a scheduled **3-day follow-up** [A Q12].
   - Dispatch referral to external agency portal.
7. **Agency Portal Login & Handoff**:
   - Log in as agency officer (`cswdo@zamboanga.gov.ph` / `password123`).
   - View only referrals addressed to CSWDO (`/agency/referrals`). Acknowledge receipt and post a progress note.
   - Show how staff immediately see the agency's update on `/admin/referrals`.
8. **Dispute Intake (Blotter & Formal Complaint)**:
   - Log in as clerk (`clerk@calarian.gov.ph` / `password123`).
   - File a walk-in blotter entry, then file a formal complaint with resident complainant and non-resident respondent.
   - Show automatic duplicate case warning if identical parties filed within 30 days.
9. **Summons, Deadlines & CFA Escalation**:
   - Issue summons and show sequential numbering and hearing schedule.
   - Show deadline indicator ("Day X of 15" working days).
   - Record complainant escalation request, generate printable Certificate to File Action (CFA) signed by Pangkat Chairman [A Q5], and endorse to police.
10. **Reports Center, Search & Backup**:
    - Log in as Barangay Captain / Admin (`admin@calarian.gov.ph` / `password123`).
    - Open `/admin/reports-center`: preview and print yearly DILG KP Accomplishment report and monthly case summary with official signature blocks.
    - Test global search across all fiscal years with hyphens (`11-001-2026`).
    - Run system backup under `/admin/settings/backups`.
    - Open `/admin/settings/pending` to show the register of items awaiting final confirmation from official barangay blank forms.

> [!NOTE]
> **Planned Speech Transcription Accuracy Evaluation (WS7)**: Prior to final pilot sign-off, a manual transcription accuracy benchmark is planned using 10–15 real-world audio recordings per supported language (English, Filipino, Bisaya, and Chavacano). Recordings will be evaluated on core semantic meaning and location accuracy rather than literal word-for-word parity.

---

## 4. Manual Multi-Device UI Checklist

Before submitting pull requests or concluding workstream tasks, every developer and coding agent must manually inspect views at three target viewport widths: **375 px (Mobile)**, **768 px (Tablet)**, and **1280 px (Desktop)** per [**`docs/UI_UX_SPEC.md`**](UI_UX_SPEC.md):

### Viewport Verification Grid

| Check Item | 375 px (Mobile) | 768 px (Tablet) | 1280 px (Desktop) |
| :--- | :--- | :--- | :--- |
| **No Horizontal Page Scroll** | Canvas strictly fits; zero `overflow-x` page scroll. | Canvas fits; zero page scroll. | Canvas fits centered up to 1280 px max. |
| **Primary Action Placement** | Stacks to 100% full width on top of secondary/cancel. | Right-aligned in header/footer rows. | Rightmost button in all action clusters. |
| **Table Layout & Scrolling** | Card container scrolls horizontally; first column pins sticky. | Table fits or scrolls cleanly; no wrapped IDs. | Fixed column widths matching spec exactly. |
| **Form Layout & Sticky Footers** | Single column; sticky footer never covers last input. | Single column; 2-col short inputs only. | Single column max 720 px (or 2-col short grids). |
| **Modals & Overlays** | Max 90vw / 90vh; interior content scrolls gracefully. | Centered 480 px (sm) or 640 px (md). | Centered; focus traps to first input; Esc closes. |
| **Touch Targets & Focus** | Minimum 44 px tap targets on all buttons and inputs. | Standard 40 px control heights. | Visible 2 px blue focus rings on tab navigation. |
| **Color & Contrast** | Badges use both icon/text and color; 4.5:1 contrast. | 4.5:1 contrast on `#FFFFFF` / `#F8FAFC`. | 4.5:1 contrast verified across all states. |

---

## 5. Resident Intake & Formal-Record Test Expectations (Baseline vs. `TR5` Target)

> [!NOTE]
> Sections below record test expectations from the `WS3/WS4` resident complaint intake baseline alongside required updates under [**`docs/BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md`**](BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md) (`TR2` **Report a Concern** wording and `TR5` separation of **Blotter Entry**, **Complaint**, and **Barangay Case** gated on `TR5.1 [AUDIT FIRST]`).

### 5.1 Resident Entry Screen (`Flow R1`)
- Assert entry view (`/`) renders primary actions for **Emergency**, **Report a Concern** (`/report`, covering community problems and localized incidents), and **File a Complaint** (`/complaint`).
- Assert Emergency action uses `--red` accent and displays 911 / hotline guidance without altering report state.
- Assert no separate public "File a Blotter" button exists on the resident entry page.

### 5.2 Resident Complaint Intake
- Run `php artisan test tests/Feature/Resident/ResidentComplaintIntakeTest.php` for guest draft prefill, blank-form isolation, restoration of the concern fields, strict payload validation, and cleanup after successful submission. For a browser check, analyze a likely complaint from the concern form, choose **Continue as a Complaint**, verify the copied fields and dismissible banner, then return to the concern and check the original typed fields.
- Assert `POST /complaint` creates a record in `complaint_intakes` in status `pending`.
- Assert submission does NOT create a case record, summons, or party in the canonical `parties` table.
- Assert `GET /complaint` renders the direct single-card complaint intake form without an upfront 911/VAWC screening gate.
- Assert anonymity is rejected / unavailable on the complaint form (complainant name and contact are required).
- Assert data privacy consent checkbox is required and cannot be submitted unchecked.
- Assert `GET /complaint/received` displays receipt text only, strictly withholding case status, respondent data, and dispute tracking.
- Assert rate limiting (`throttle:3,10`) and honeypot spam protection on complaint endpoint.

### 5.3 Staff Intake Review & Formal-Record Creation (`Current Baseline` vs. `TR5` Target)
- Assert pending intakes display on `/admin/cases?tab=pending_intake` (`cases.view` permission required).
- *Current `dev` Legacy Baseline (`WS3`)*: `"Docket this"` (`POST /admin/cases/intakes/{intake}/docket`) creates a `BarangayCase` (`cases`) at status `filed`.
- *Target `TR5` Specification (`TR5.1 [AUDIT FIRST]` -> `TR5.2–TR5.9`)*: Keep **Blotter Entry**, **Complaint**, and **Barangay Case** as three distinct official records; a Complaint undergoes intake and acceptance before an authorized officer endorses it to create a Barangay Case.
- Assert duplicate warning appears if parties match an existing active record within 30 days.
- Assert rejecting or redirecting an intake strictly requires a standard outcome reason and written explanation note.

### 5.4 Core Governance & Non-Automated State Transitions
- Assert no automated status transitions occur from summons issuance, summons counts, hearing attendance, or deadline expiration.
- Assert transitions require explicit authorized staff/official actions inside `DB::transaction()`.

### 5.5 Mediation Clock & Working Days
- Assert mediation statutory clock starts from `first_meeting_on` before the Punong Barangay, with fallback to `filed_on`.
- Assert working day computation excludes weekends and official non-working holidays loaded from `calendar.holidays` via `App\Support\WorkingDays`.

### 5.6 Hearing Attendance & Non-Appearance Handling
- Assert recording respondent `failed_to_appear` logs absence in minutes and triggers soft warning when attempting `in_mediation` -> `escalated` ("The Pangkat usually must be constituted first").
- Assert complainant non-appearance allows transition to `dismissed` with mandatory explanation note, and never auto-dismisses.
- Assert at 15 working days without settlement, the case displays "Ready for next step: endorse to Pangkat"; assert no automated status change occurs and no summons-count threshold exists.

### 5.7 Printable Templates & Signatories
- Assert printables dynamically resolve signatories via `SignatoryResolver::forDocument()` (Punong Barangay for summons, notices, and referrals; Pangkat Chairman for CFA per C3; Secretary for blotter extract preparation).
- Assert unconfirmed templates render `<x-ui.draft-watermark>`.
- Assert CSV data exports emit empty strings `""` for unstated fields and never emit UI placeholder strings like `"Not provided"`.

### 5.8 Guest and Anonymous Community Reports
- Assert community problem report can be submitted as a guest without creating an account or logging in.
- Assert anonymous report stores `is_anonymous = true` with null reporter name, contact, email, and stores no IP address or device identifier.
- Assert guest receipt provides a private access key; the public `BRG-XXXXXX` reference alone does not authorize `/track/{reference}`.
- Assert complaint form continues to reject anonymity.

### 5.9 Regression Verification
- Assert canonical 12-status concern (`reports`) lifecycle remains completely unchanged and functional.
- Assert concern-to-formal-record handoff (`Flow S6` / `TR5`) preserves decoupled lifecycles and explicit cross-record traceability links without auto-creating formal records or disguising endorsed concerns as ordinary resolved reports *(current `dev` code still uses legacy `convert-to-case` / `converted_to_case`, scheduled for `TR5` reconciliation)*.

## 6. TR8 Reporting and TR9 Verification Evidence

Run the focused automated coverage after changes to the dashboard or Reports Center:

```sh
php artisan test tests/Feature/DashboardControllerTest.php tests/Feature/ReportQueueTest.php tests/Feature/People/ReportsCenterTest.php --compact
```

The current focused tests cover dashboard overlap de-duplication and resolution averages; referred-concern workload inclusion, staff office-scoped unassigned counts, and separately grouped open referral follow-ups; distinct blotter/complaint reporting; referral status/outcome and overdue-follow-up aggregation with filter preservation; audit activity date filtering, `audit.view` enforcement, and omission of before/after values from preview and CSV; date-basis filtering; omission of party/narrative details from restricted reports; authorization denials; CSV metadata and CSV/XLSX formula-leading values; CSV/XLSX/print/PDF output; generation history; and download audit events.

| Verification area | Automated evidence | Manual/external acceptance still needed |
|---|---|---|
| Dashboard counts and average | `DashboardControllerTest` | Reconcile against approved live/synthetic source totals and accepted metric definitions. |
| Active workload and staff scope | `ReportQueueTest` verifies referred concerns remain in workload, closed concerns are excluded, staff unassigned counts are limited to their office, and open scheduled referral follow-ups are counted separately by owner (with unassigned follow-ups visible only to administrators). | Confirm final workload/status rules and role scope with the responsible workflow owners; do not interpret counts as performance rankings. |
| Blotter vs complaint vs concern/case units | `People/ReportsCenterTest`; `FormalRecordsSeparationTest` | Member 2's `TR5.1` source/status audit and Barangay approval of metric definitions. |
| Referral status, outcome, and overdue follow-up counts | `People/ReportsCenterTest` aggregates referral rows separately and preserves report filters. | TR7.1 confirmation of lifecycle/timestamp semantics; response-time metrics remain unavailable until qualifying acknowledgement/update timestamps are established. |
| Audit activity report and export | `People/ReportsCenterTest` checks date filtering, `audit.view` denial for preview/export, and exclusion of old/new audit values from preview and CSV; output is capped at 5,000 rows. | Confirm final audit event coverage and role matrix; test production-scale volume and decide whether queued exports are needed. |
| Confidentiality and permission gates | `People/ReportsCenterTest`; other role-specific feature tests | Approved role-by-action/privacy matrix, including small-cell and audit-detail access. |
| Export metadata, CSV formula mitigation, and XLSX/print | `People/ReportsCenterTest` | Review representative files in spreadsheet/PDF viewers and verify output at production-sized volume. |
| Location/Purok monitoring | `People/ReportsCenterTest` | TR3.4 provenance, authoritative boundary version/source, and reconciliation; current stored `purok_id` is not proof of verification. |
| Resident, staff, formal-record, agency, and failure journeys | Related feature suites listed in §§ 2 and 5 | Run the complete TR9.1–TR9.9 matrix against approved roles and data; record actual results and defects. |
| Deployment readiness | Not established by this report-task test run | Real-user UAT, privacy/security review, backup/restore exercise, production configuration, rollback readiness, and named operational sign-off. |

These focused test results are implementation evidence only. They do not constitute full-system TR9 completion, real-user UAT, approval of the provisional metric dictionary, or deployment authorization. See the [Master Specification's TR9.1–TR9.9](BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md#tr9--full-system-verification-and-deployment-readiness) for the full verification scenarios.

### TR9 verification matrix and UAT evidence plan

Run the full automated suite with `php artisan test --compact` after all member-owned fixes are integrated. The focused feature suites below provide partial automated evidence; they do not prove every scenario in the Master Specification.

**Verified current-dev audit baseline (`2026-11-30`, `60ed46c`):** `php artisan test` stopped at PHP CLI's 128 MB memory limit in `Priority1FixesTest`. An isolated `php -d memory_limit=512M vendor/bin/phpunit` run completed with **658 tests, 648 passed, 10 failed, 4,373 assertions**. Separate view-compiled and test-storage paths were used to avoid shared-artifact interference. Failures: 2 numbering expectation/input fixtures; 1 Gemini fixture missing the current override reason; 2 resident-entry assertions using superseded labels; 1 stale permission-count assertion; 1 voice verification fixture lacking `reports.assign` and receiving 403; and voice copy/provenance/verification assertions plus a recorded connection exception. These are a mixture of stale tests and behavior needing owner review, not ten confirmed application defects. The independently confirmed high-severity code findings are recorded in the Master Specification audit register.

The focused integration rerun passed **60 tests, 453 assertions** across formal records, case docket, agency inventory, boundary import, concern lifecycle, and Reports Center. A Blotter attachment assertion failed during an overlapping run due to shared fake storage, then passed independently and in the isolated run.

Pint dry-run (`php vendor/bin/pint --test`) reports **14 files** requiring style changes. The audit did not change those files. Git working-tree diff checks were clean at baseline; the audited commit-range check identified 10 trailing-whitespace locations.

Browser verification was limited to headless Edge DOM capture at a requested 375 px viewport for `/report`, `/complaint`, and `/login`. The home page served but its DOM capture timed out. This did not measure horizontal overflow or verify authenticated journeys, device GPS, uploads, or UAT.

| Master task | Automated evidence to run | Manual or external evidence still required |
|---|---|---|
| TR9.1 Resident workflow | `tests/Feature/Resident/` and `tests/Feature/Voice/` | Role-based walkthrough covering typed/voice intake, AI failure, GPS permission and correction, anonymous/contact paths, photo upload, and resident-visible tracking. |
| TR9.2 Staff intake and concern management | `tests/Feature/StaffCaseManagementTest.php`, queue, assignment, clarification, referral, and progress-update feature suites | Verify review overrides, location/jurisdiction decisions, handoffs, resident visibility, and permissions with approved staff accounts. |
| TR9.3 Blotter, complaint, and case | `tests/Feature/FormalRecordsSeparationTest.php`, `tests/Feature/Admin/StaffCaseIntakeDocketingTest.php`, `tests/Feature/Cases/`, and `tests/Feature/CaseActions/` | Walk through blotter-only, complaint-only, and authorized complaint-to-case paths; confirm independent IDs, statuses, audit trails, and no automatic record creation with authorized barangay personnel. |
| TR9.4 Agency workflow | `tests/Feature/Agency/` | Verify agency-scoped access, declined/no-response outcomes, parent-concern follow-up, and resident-visible updates with a representative agency user. |
| TR9.5 Roles and permissions | `tests/Feature/Auth/`, `tests/Feature/Admin/`, and module-specific permission tests | Confirm the role/action matrix against approved responsibilities; test direct route access, revoked accounts, and cross-office access. |
| TR9.6 Privacy, security, and abuse | `tests/Feature/ReportPrivacyAndValidationTest.php`, `tests/Feature/Voice/VoiceAudioSecurityTest.php`, and module-specific authorization/upload tests | Complete privacy/security review for AI payloads, anonymous data, audit/export details, private attachments, abuse controls, and sensitive error handling. |
| TR9.7 Integration, regression, performance, and failure | Full `php artisan test --compact` suite plus relevant queue, GIS, AI, mail, and storage feature suites | Record results using realistic data volume; exercise provider, queue, GIS, mail, storage, upload, and concurrent-request failures. |
| TR9.8 User acceptance testing | No automated test can substitute for this evidence | Use the role-based walkthrough and evidence record below with representative resident, staff, formal-record, and agency users. Authorized barangay review is required for legal/procedural steps. |
| TR9.9 Deployment readiness | Existing backup/restore command tests, if available, plus deployment configuration checks | Verify production settings, backup and restore on an isolated target, rollback, monitoring, secure administrator provisioning, and named operational sign-off. Never test restore against a database whose contents must be preserved. |

#### Role-based UAT walkthrough

Use synthetic or explicitly approved test records; do not put real resident names, contact details, narratives, or credentials into the test report. For each task, ask the participant to complete the action rather than merely inspect the screen.

1. **Resident:** submit a concern without AI assistance; submit another with location permission denied and correct the pin/Purok when possible; track the concern and explain what information is visible.
2. **Barangay staff:** review and classify a concern, record a reasoned override, assign it, request clarification, and distinguish an internal note from a resident-visible progress update.
3. **Formal-record personnel:** create a blotter-only entry; separately receive a complaint; follow only the barangay-approved intake/acceptance steps before creating a linked case; confirm the three record types remain distinct.
4. **Agency user:** open only an assigned referral, acknowledge it, post an update, and submit an outcome; confirm that agency closure does not itself mark the barangay concern resolved.
5. **Supervisor/authorized reviewer:** inspect the relevant dashboard/report, reconcile a sample total to its approved source records, and verify that restricted details are not visible to unauthorized roles.

Record one row per participant/scenario:

| Participant role (no password) | Scenario ID | Expected result | Observed result | Pass / fail / blocked | Issue and severity | Participant decision / sign-off date |
|---|---|---|---|---|---|---|
|  |  |  |  |  |  |  |

Do not mark TR9.8 complete until the actual participants, observed outcomes, unresolved issues, and authorized decisions are recorded. A demo, developer test, or automated suite is not UAT sign-off.
