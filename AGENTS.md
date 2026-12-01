# AGENTS.md — Operational Rules & Execution Guide

Tool-independent operational manual for contributors and coding agents working in **Barangay Problem Reporting and Management System**.

## 1. Core Mandate & Authority Hierarchy

> **"The AI suggests, the rules route, the officials decide."**  
> Never auto-merge, auto-route, auto-resolve concerns, or auto-create formal records (Blotter Entry, Complaint, Barangay Case) through AI alone. AI outputs remain strictly advisory until reviewed and confirmed by authorized barangay officials.

### Source-of-Truth Hierarchy
1. **Intended System Behavior, Terminology & Roadmap**: [**`docs/BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md`**](docs/BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md) is the authoritative master specification for intended workflows, terminology (**Report a Concern**, **Concern Intake [TR3]**, **Concern Management [TR4]**, and distinct **Blotter / Complaint / Barangay Case [TR5]**), task ownership, dependencies, and approval gates.
2. **Current Implementation Reality**: The application codebase defines what currently exists. Never claim a feature exists without inspecting the code, and always honor `[AUDIT FIRST]` and `[CONFIRM WITH BARANGAY]` markers in the Master Specification.
3. **Companion Reference Docs**: [`docs/CURRENT-STATE.md`](docs/CURRENT-STATE.md), [`docs/TASKS.md`](docs/TASKS.md), [`docs/WORKFLOW.md`](docs/WORKFLOW.md), [`docs/PROJECT.md`](docs/PROJECT.md), [`docs/DATABASE.md`](docs/DATABASE.md), [`docs/API.md`](docs/API.md), and [`docs/DECISIONS.md`](docs/DECISIONS.md) record verified implementation details and historical decisions. Where an older statement conflicts with `docs/BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md`, the Master Specification governs intended behavior.
4. **Tool Independence**: Repository documentation and workflows do not require any specific AI coding assistant, IDE, MCP server, or CLI agent. Standard PHP/Composer/Artisan and Node/npm commands remain the canonical development interface.

---

## 2. Before Making Changes (Protocol)

Follow this sequence before modifying application files:

1. **Read Core Context**: Read [`AGENTS.md`](AGENTS.md), [**`docs/BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md`**](docs/BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md) (sections relevant to your `TR`), [**`docs/CURRENT-STATE.md`**](docs/CURRENT-STATE.md), and [**`docs/TASKS.md`**](docs/TASKS.md).
2. **Targeted Reference Reading**: Read only the companion documentation relevant to your assigned task (e.g., [`docs/WORKFLOW.md`](docs/WORKFLOW.md) for state transitions, [`docs/DATABASE.md`](docs/DATABASE.md) for schema, [`docs/API.md`](docs/API.md) for routes, [`docs/UI_UX_SPEC.md`](docs/UI_UX_SPEC.md) for UI patterns).
3. **Execution Workflow**:
    - **Check Roadmap & Approval Gates**: Respect active gates (e.g., `TR3` is reopened for `TR3.1-R1`–`TR3.8-R1` and is not complete until user acceptance; `TR4` must not advance past `TR3` dependencies before `TR3` redo approval; `TR5.1` and `TR7.1` require `[AUDIT FIRST]`).
    - **Investigate**: Inspect existing code, tests, routes, and migrations first.
    - **Plan & Ask When Needed**: For `[AUDIT FIRST]` tasks, `[CONFIRM WITH BARANGAY]` rules, schema changes, or spec-vs-code conflicts, present findings and wait for user approval before modifying behavior.
    - **Focused Change**: Implement minimal, non-breaking edits that preserve original resident-submitted data (`description`, `lat`/`lng`, `resident_*` snapshots) and log staff overrides traceably.
    - **Verify**: Run `./vendor/bin/pint --test` and targeted `php artisan test <path>` where the local PHP/SQLite driver environment supports execution; report honest test results and any environment caveats.
    - **Continuous Documentation Synchronization**: In the same task as any application behavior, architecture, schema, permission, route, workflow, configuration, or verification-status change, update every affected document among `AGENTS.md`, `docs/BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md`, `docs/PROJECT.md`, `docs/CURRENT-STATE.md`, `docs/TASKS.md`, `docs/API.md`, `docs/DATABASE.md`, and `docs/TESTING.md`, plus relevant module documentation. Search for stale or conflicting descriptions, update only affected sections, retain historical evidence, distinguish intended requirements from implementation, and report tests and limitations honestly. Do not finish an implementation task until its affected documentation agrees with the code and verification evidence.
4. **Terminology vs. Identifiers**: Resident-facing UI uses **Report a Concern**, and staff workflows distinguish **Concern Intake (`TR3`)** from **Concern Management (`TR4`)**. Do **not** rename internal `Report` models, `reports` tables, `/report` routes, or `reports.*` permissions merely to match UI labels.
5. **Deferred vs. Prototype Features**: Do not build live telephony/softphone integration, live call-stream recording, real-time streaming speech-to-text, or SMS gateway broadcasting (deferred). Preserve the existing asynchronous record-and-transcribe voice intake prototype (`Decisions 77–80`).

---

## 3. Project Commands (Actual CLI Scripts)

```sh
# Setup & Installation
composer run setup                   # Full setup (composer, .env, key, migrate, npm install, build)
composer install                     # Install PHP backend dependencies
npm install                          # Install frontend JS/CSS dependencies

# Development Servers & Queue Worker
composer run dev                     # Starts dev environment (Artisan serve + Vite bundler)
php artisan serve                    # Start Laravel backend server (http://localhost:8000)
php artisan queue:work               # Process queued jobs (ProcessNewReport & notifications)
npm run dev                          # Start Vite asset development server
npm run build                        # Compile and minify production assets (Vite + Tailwind v4)

# Testing (Executes in SQLite in-memory / testing environment)
php artisan test                     # Run entire PHPUnit test suite
php artisan test path/to/Test.php    # Run single test file
php artisan test --filter=test_name  # Run a specific test method

# Code Style & Diagnostics
./vendor/bin/pint                    # Apply Laravel Pint coding style fixes
./vendor/bin/pint --test             # Dry-run check for code style issues
php artisan route:list               # Validate routing table and parameter bindings
php artisan config:clear             # Clear cached configuration
```

---

## 4. Tech Stack & Key Versions

- **Backend**: PHP 8.4+ (`^8.3`), Laravel Framework `^13.17`, Laravel Tinker `^3.0`
- **Database/ORM**: Eloquent ORM with SQLite (`database/database.sqlite` / `:memory:` for testing), MySQL prototype target
- **Frontend / Bundler**: Vite `^8.0.0`, Tailwind CSS `^4.0.0` with `@tailwindcss/vite` `^4.0.0`
- **Libraries**: Leaflet `^1.9.4` (maps & GeoJSON overlays), Chart.js `^4.6.1` (analytics), FontAwesome Free `^7.3.1`
- **AI Integration**: Google Gemini API (default `gemini-3.1-flash-lite` via `config('services.gemini.model')`) using Laravel `Http` facade
- **Testing & Tooling**: PHPUnit `^12.5.12`, Laravel Pint `^1.27`, Laravel Pail `^1.2.5`

---

## 5. Directory & File Placement Rules

- `app/Models/`: Eloquent entities (`Report.php`, `Category.php`, `Purok.php`, `Referral.php`, `ComplaintIntake.php`, `BarangayCase.php`, `Party.php`, etc.).
- `app/Http/Controllers/`:
    - Public/Resident controllers: `ReportController.php`, `ComplaintController.php`, `TrackController.php`, `MapController.php`, `VoiceAnalyzeController.php`, `VoiceTranscriptionController.php`.
    - Staff/Admin controllers in `Admin/` and Agency controllers in `Agency/`.
- `app/Services/`: Domain logic services (`GeminiService.php`, `BoundaryService.php`, `ReportStatusService.php`, `ReportReviewService.php`, `ReportAssignmentService.php`, `RoutingService.php`, `PriorityService.php`, `DuplicateService.php`, `ProofPhotoService.php`, `ReferralService.php`, `CaseStatusService.php`, etc.).
- `app/Listeners/Engine/`: Queued report processing (`ProcessNewReport.php`).
- `routes/`: Modular route files loaded by `routes/web.php` (`resident.php`, `staff.php`, `engine.php`, `admin.php`, `setup.php`, `settings.php`, `people.php`, `reports_center.php`, `cases.php`, `case_actions.php`, `agency.php`, `imports.php`).
- `resources/views/`: Blade templates partitioned into `resident/`, `admin/`, `agency/`, `setup/`, `layouts/`, and `components/`.
- `database/migrations/` & `database/seeders/`: Sequential migrations and idempotent reference/demo seeders (`RequiredDataSeeder`, `DemoDataSeeder`, `DemoReportSeeder`).
- `tests/Feature/` & `tests/Unit/`: Automated test suites extending `Tests\TestCase`.

---

## 6. Code Style & Architectural Conventions

- **Strict Typing**: Enforce explicit parameter and return types on all PHP methods. Use constructor property promotion where appropriate.
- **Layered Architecture**: Keep controllers thin. Route concern status changes through `ReportStatusService::transition()`, responsibility assignments through `ReportAssignmentService`, staff review through `ReportReviewService`, GIS checks through `BoundaryService`, AI calls through `GeminiService`, and referrals through `ReferralService`.
- **State Machine Integrity**: Follow the allowed transitions in [`docs/BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md`](docs/BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md) and [`docs/WORKFLOW.md`](docs/WORKFLOW.md). Validate with `ReportStatusService::canTransition()` / `CaseStatusService`.
- **Styling Tokens**: Adhere to design tokens (`var(--ink)`, `var(--blue)`, `var(--gold)`, `var(--red)`, `var(--green)`, `var(--line)`) per [`docs/CONVENTIONS.md`](docs/CONVENTIONS.md) and [`docs/UI_UX_SPEC.md`](docs/UI_UX_SPEC.md).
- **Linting**: Run `./vendor/bin/pint` on modified PHP files before concluding code tasks.

---

## 7. Strict Guardrails & Boundaries

- **Never Edit Manually**: `composer.lock`, `package-lock.json`, `public/build/`, `vendor/`, or `node_modules/`.
- **Immutable Migrations**: Never modify committed migrations that have already run. Create additive migrations for approved schema changes.
- **Environment Handling**: Never commit `.env` or leak credentials. Refer only to `.env.example` keys.
- **Resident Privacy (RA 10173)**:
    - **Typed Forms**: Never transmit typed reporter personal contact fields (`reporter_name`, `reporter_contact`, `reporter_email`) to external AI APIs (`POST /report/analyze-concern` and `ProcessNewReport` send concern description/category/photo context only).
    - **Complaint AI Review**: Send only redacted complaint narrative and relief to Gemini. Preserve the original submission, store analysis with the advisory fields, and record staff choices when Save Complaint Particulars succeeds.
    - **Voice Prototype**: Consented voice recordings send the audio clip once to Gemini for transcription/form pre-fill (`Decisions 79–80`); raw transcripts remain staff-only, the form receives a sanitized PII-free description, and spoken contact details are never re-sent in downstream AI calls.
    - **Public Endpoints**: Hide emergency reports and reporter PII from public maps and unauthenticated API responses. Public `tracking_code` values are staff references only; public map/nearby payloads must not expose them. Resident tracking and actions require the separate private access key and an authorized resident session. Never put access keys in public responses or logs.
- **UI/UX Changes**: Follow [`docs/CONVENTIONS.md`](docs/CONVENTIONS.md) and [`docs/UI_UX_SPEC.md`](docs/UI_UX_SPEC.md) (375 px mobile safety, zero horizontal canvas scroll). Optional UI helper skills may be used when available in a developer's local environment, but are never required. Do not redesign existing screens without approval.

## Implementation Completion Rules

- Inspect the existing implementation before modifying code.
- Break multi-requirement tasks into a tracked implementation checklist.
- Execute the checklist continuously in dependency order.
- Preserve existing and unrelated working-tree changes.
- Do not stop after completing a single subtask.
- Do not treat partial implementation or passing existing tests as completion.
- If an implementation attempt fails, investigate and retry using an appropriate alternative.
- Make reasonable technical decisions independently within the approved scope.
- Request user intervention only for genuine blockers or significant scope changes.
- Verify all original requirements and acceptance criteria before concluding.
- Distinguish implemented functionality from tested functionality.
- Report all unimplemented requirements and unverified behavior honestly.
- Do not commit or push unless explicitly instructed.
