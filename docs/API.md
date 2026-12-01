# API Contracts & Routing Reference

PATCH /admin/reports/{report}/review-info records a reasoned change to completed triage on an open report. Locked review or routing updates return 422. The existing Reassign action handles responsibility after routing.


Private coordination uses GET photo and POST thread routes under /assignments/{report} and /admin/reports/{report}. Only current internal assignees and authorized staff can view attachments or post. Existing agency message and referral endpoints retain their office scope.


Reference documentation for web endpoints, RESTful parameters, authentication middleware, and payload schemas in **Barangay-Reporting-System-1**.

> [!NOTE]
> Intended endpoint behavior is governed by [**`docs/BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md`**](BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md) (`2026-11-28`).
> `docs/ROUTES.snapshot.json` currently captures **306 registered routes** on `dev`, including `TR2` pre-submission AI/GIS endpoints, `TR3` intake/duplicate/jurisdiction routes, `TR4.2` assignment routes, and the initial `/complaint` + `/admin/cases/intakes/*` baseline.
> To regenerate the route snapshot from the live application routing table when authorized route changes are implemented, run:
> ```sh
> php artisan route:list --json > docs/ROUTES.snapshot.json
> ```

---

## 1. Route Partitions & Middleware Groups

Routing is modularized under `routes/` and registered via `routes/web.php`:
- `routes/resident.php`: Guest resident submissions, tracking, and resolution feedback.
- `routes/engine.php`: API utilities (e.g. nearby reports Haversine calculation).
- `routes/staff.php`: Authenticated staff queue, review cards, assignments, and updates.
- `routes/assignments.php`: Eligible internal assignees use `GET /assignments/dashboard` for personal metrics and `GET /assignments` for Reports with optional `status` and `q` filters. Detail and scoped photos use `GET /assignments/{report}`, `/{report}/photo`, and `/{report}/photos/{photo}`. The work actions are `POST /assignments/{report}/acknowledge`, `/updates`, `/resolve`, and `/return-to-staff`. They require an active assignment and return 403 to users outside the current assignment. Out-of-scope detail reads return 404. Acknowledgement retries preserve the original time and timeline entry. A newly dispatched assignment requires acknowledgement before work or resolution submissions. Resolution requires `proof_photos[]` or `no_photo_reason`.
- `GET /admin/reports/{report}/assignment-monitor` returns the staff-only internal assignment pipeline, assignee activity, and applicable staff verification controls.
- `routes/admin.php`: Administrative settings, user management, and security audit logs.
- `routes/setup.php`: Onboarding setup wizard (WS1).
- `routes/settings.php`: Dynamic settings, fiscal years, templates, backups, and search (WS1).
- `routes/people.php`: Personnel, positions, signatories, and user access (WS2).
- `routes/reports_center.php`: Reports catalog, parameter filters, and exports (WS2).
- `routes/cases.php`: Dispute intake, blotter entries, party profiles, and duplicates (WS3).
- `routes/case_actions.php`: Summons, conciliation hearings, deadlines, and CFA escalations (WS4).
- `routes/agency.php`: Outside agency registrations, portal inbox, and referral updates (WS5).
- `routes/imports.php`: Historical Excel/CSV bulk import wizard (WS6, Stretch).

| Middleware | Target Audience | Behavior on Unauthenticated Access |
| :--- | :--- | :--- |
| `web` (default) | Public / Resident | Open guest access; CSRF validation on POST. |
| `auth` | Staff / Admin / Agency | Redirects unauthenticated requests to `/login`. |
| `role:staff` | Staff / Admin | Permits both `staff` and `admin` roles; rejects others with HTTP 403. |
| `role:admin` | Admin Only | Restricts to `admin` role (Barangay Captain/System Admin); rejects staff with HTTP 403. |
| `role:agency` | Agency Portal | Restricts to `agency` role; requires `agency.active` and verified email. |
| `permission:{slug}` | Granular Access | Enforces specific permission slug from `permissions` table; rejects with HTTP 403. |

---

## 2. Public / Resident Routes (`routes/resident.php`)

### `GET /`
- **Controller**: `ReportController@index` / `ReportController@create` (`/report`)
- **Status**: Built
- **Description**: Renders the resident entry interface featuring three prominent action choices: **Emergency**, **Report a Concern** (general resident reporting entry point accepting both community problems and incidents without requiring residents to classify beforehand), and **File a Complaint** (separate formal dispute intake). Clicking "Report a Concern" navigates to `/report` featuring the single-card reporting wizard with wrong-door guidance notice ([DECIDED, D6]).

### `POST /report/analyze-concern` (`reports.analyze-concern`)
- **Controller**: `ReportController@analyzeConcern`
- **Status**: Built (TR2.2 Backend & TR2.3 Step 1 UI Integration)
- **Middleware**: `throttle:10,1` (guest-accessible, CSRF-protected)
- **Payload**:
  - `description` (string, required, min: 10, max: 2000)
  - `category_id` (integer, optional, must exist in active `categories`)
- **Behavior**: Stateless pre-submission AI analysis via `GeminiService::classifyConcernText()`. Transmits only the concern description and non-personal category context (RA 10173 compliant) and never creates or mutates Report, Complaint, or Case records.
- **Success Response (`200 OK`)**: Returns `{ success: true, data: { classification ('community_problem'|'incident'|'possible_formal_complaint'|'uncertain'), suggested_category ({ id, slug, name }|null), summary, clarification_questions, is_emergency, confidence } }`.
- **AI Failure / Unavailable Response (`503 Service Unavailable`)**: Returns `{ success: false, available: false, message }` without exposing credentials or stack traces, allowing manual submission to proceed.

### `POST /api/detect-location` (`api.detect-location`)
- **Controller**: `ReportController@detectLocation` (`routes/engine.php`)
- **Status**: Built (TR2.4.2 Backend, TR2.4.3 & TR2.4.3-FIX Step 2 UI Integration; uses Git-tracked provisional outer boundary `resources/gis/calarian_simplified.geojson` and 7 working mock Puroks `mock-purok-1` through `mock-purok-7` in `local`/`testing`)
- **Middleware**: `throttle:30,1` (guest-accessible, CSRF-protected)
- **Payload**: `{ lat: float (-90..90), lng: float (-180..180) }`
- **Response (`200 OK`)**: `{ status ('exact'|'boundary_ambiguous'|'outside_barangay'|'purok_unresolved'|'no_coordinates'|'boundary_data_unavailable'|'invalid_boundary_data'), in_barangay (bool|null), purok ({ id, code, name }|null), candidates (array), message }`.
- **Behavior & UI Integration**:
  - In `local` and `testing` environments, the 7 mock Puroks (`MOCK PUROK 1`–`MOCK PUROK 7`) provide full geographic test coverage across Barangay Calarian.
  - In the resident reporting form (`resources/views/resident/create.blade.php`, Step 2), the client consumes this endpoint to power the **Detected Location Information** card (`#detected-location-card`), presenting:
    - **Barangay**: "Calarian" when inside the provisional boundary; "Outside provisional boundary" when outside.
    - **City**: "Zamboanga City" (configured project location).
    - **Purok**: Formatted name of the detected mock Purok (e.g. `MOCK PUROK 3 (Simulated)` / Filipino: `MOCK PUROK 3 (Pansamantala)`), "Not yet identified" if unresolved inside the boundary, or "Needs manual selection" if ambiguous.
    - **Coordinates**: Latitude and longitude formatted to exactly 6 decimal places (e.g. `6.925000, 122.030000`).
    - **Disclosure Notice**: Visible bilingual note stating Purok boundaries are simulated for the thesis prototype and not yet verified by Barangay Calarian.
  - Live synchronization occurs across map clicks, draggable marker movement, and GPS geolocation. Fully verified via automated browser CDP testing (TR2.4.4).
- **Note**: Never creates or mutates Report records, and never assigns official Puroks automatically. Official boundary verification remains pending with the barangay.

### `GET /api/purok-boundaries` (`api.purok-boundaries`)
- **Controller**: `ReportController@purokBoundaries` (`routes/engine.php`)
- **Status**: Built (TR2.4.3-FIX-2 Map Boundary Visualization)
- **Middleware**: `throttle:60,1` (guest-accessible)
- **Payload**: None
- **Response (`200 OK`)**:
  ```json
  {
    "barangay": {
      "name": "Barangay Calarian",
      "is_provisional": true,
      "geometry": { "type": "Polygon", "coordinates": [...] }
    },
    "puroks": [
      {
        "id": 8,
        "code": "mock-purok-1",
        "name": "MOCK PUROK 1",
        "is_mock": true,
        "geometry": { "type": "Polygon", "coordinates": [...] }
      }
    ]
  }
  ```
- **Behavior & Safeguards**:
  - Stateless read-only endpoint returning the provisional Calarian boundary geometry (from `resources/gis/calarian_simplified.geojson`) and visible active Puroks (from the `puroks` database table).
  - Production safeguards: in production environments, `Purok::scopeVisibleInCurrentEnvironment()` excludes mock boundaries. In `local` and `testing`, all 7 mock Puroks are returned.
  - Zero database writes; validated GeoJSON geometries only.
  - Consumed by Step 2 in `resources/views/resident/create.blade.php` to render polygon overlays, labels, and the interactive legend.

### `POST /report`
- **Controller**: `ReportController@store`
- **Status**: Built (Guest & Anonymous additions Planned, [DECIDED, D7])
- **Middleware**: `throttle:10,1` (Planned guest mode: `throttle:5,1` + honeypot field)
- **Payload**:
  - `category_id` (integer, nullable per Decision 80, exists in `categories`)
  - `description` (string, required, min: 10, max: 2000)
  - `lat` (numeric, nullable, required with `lng`, between -90 and 90)
  - `lng` (numeric, nullable, required with `lat`, between -180 and 180)
  - `purok_id` (integer, nullable; validated to exist, be active (`is_active = true`), and respect environment mock restrictions via `Purok::allowsMockPuroks()`)
  - `landmark` (string, nullable, max: 255)
  - `people_at_risk` (boolean, nullable) — Safety toggle
  - `is_ongoing` (boolean, nullable)
  - `is_recurring` (boolean, nullable)
  - `answers` (array, nullable) — Dynamic question responses
  - `photos[]` (array of image files, optional, max: 5 files, 5 MB total)
  - `reporter_name` (string, nullable; optional for guests, omitted if anonymous)
  - `reporter_contact` (string, nullable; optional for guests, omitted if anonymous)
  - `reporter_email` (email, nullable; optional for guests, omitted if anonymous)
  - `is_anonymous` (boolean, nullable; when true, discards contact details and stores no IP)
  - `consent` (accepted, required)
- **Location Validation & Integrity Rules**:
  - At least one location method is required (`lat/lng` pair, `purok_id`, or `landmark`).
  - Coordinate/Purok mismatches are intentionally non-blocking and preserved for backend Point-in-Polygon detection (`TR2.5`) and human-in-the-loop staff geographic/jurisdiction verification (`TR3.4`; `TR2` is resident-side only). Submissions outside the provisional Calarian boundary are accepted and saved for staff evaluation.
  - The resident form dropdown in `GET /reports/create` deduplicates options to 7 clean choices (`Purok 1`–`Purok 7`), preferring geometry-backed prototype records so Leaflet polygon highlights and detection confirmation synchronize seamlessly.
- **Response**: Redirects to `/report/success/{tracking_code}`.

### `GET /report/success/{tracking_code}`
- **Controller**: `ReportController@success`
- **Status**: Built; session-protected to the just-submitted report.
- **Description**: Displays the public staff-reference code and a separate 256-bit resident access key. The access key is available to the submitting session and is also delivered through secure email when an identified resident supplied a valid email. Anonymous and guest residents can use the key from the receipt without creating an account.

### `GET /track/{reference}`
- **Controller**: `TrackController@show`
- **Status**: Built; private access key required.
- **Description**: Displays a report only when its public reference is already authorized in the resident session. A public `BRG-XXXXXX` reference alone does not reveal report details or authorize actions. Tracking pages send `Referrer-Policy: no-referrer`. A private key supplied in the path is not accepted.

### `GET /track/{tracking_code}/proof-photos/{proofPhoto}` and `GET /track/{tracking_code}/legacy-proof/{proof}`
- **Controller**: `TrackController@proofPhoto`, `TrackController@legacyProofPhoto`
- **Status**: Built
- **Description**: Streams report proof only after the report has been authorized in the resident session.

### `POST /track` (search)
- **Controller**: `TrackController@search`
- **Status**: Built
- **Description**: Accepts the private access key in the POST body, SHA-256 checks it, establishes report access in the resident session, and redirects to the public reference. Email links place the key in a URL fragment; browser JavaScript submits it in the form body, so the fragment is not sent in the HTTP request. A public reference can reopen an already-authorized report only in that resident's session; it is not an access credential.

### `POST /track/{tracking_code}/info-response`
- **Controller**: `TrackController@respondToInfoRequest`
- **Status**: Built
- **Payload**: `response` (string, required, max: 2000).
- **Description**: Resident response to a staff `needs_info` inquiry. Requires the report to be authorized in the resident session by its private key.

### `POST /track/{tracking_code}/confirm`
- **Controller**: `TrackController@confirmResolution`
- **Status**: Built
- **Payload**: `rating` (integer, 1–5, optional), `comment` (string, optional).
- **Description**: Resident verifies work is completed; transitions report from `awaiting_confirmation` $\rightarrow$ `resolved`. Requires resident-session authorization.

### `POST /track/{tracking_code}/reopen`
- **Controller**: `TrackController@reopen`
- **Status**: Built
- **Payload**: `reason` (string, required, min: 10, max: 1000).
- **Description**: Resident disputes resolution; transitions report to `reopened`. Requires resident-session authorization.

### `POST /track/{tracking_code}/feedback`
- **Controller**: `TrackController@feedback`
- **Status**: Built
- **Description**: Saves resident service feedback. Requires resident-session authorization.

### `GET /map`
- **Controller**: `MapController@index`
- **Status**: Built
- **Description**: Public transparency map showing active public reports (emergencies strictly excluded). It exposes no tracking codes, access keys, reporter contact details, report narratives, or photos.

---

## 3. Engine & Utility Routes (`routes/engine.php`)

### `GET /api/nearby-reports`
- **Controller**: `routes/engine.php` nearby-reports route
- **Status**: Built
- **Parameters**: `lat` (float, required), `lng` (float, required), `category_id` or `category` (optional).
- **Description**: Calculates Haversine distance and returns open incidents within $300\text{m}$ with category, status, distance, and relative time only; no tracking codes or resident access credentials.

---

## 4. Staff Routes (`routes/staff.php`)

Protected by `auth` and `role:staff`.

| Method | URI | Controller Action | Purpose | Status | Owner |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `GET` | `/admin/reports` | `Admin\ReportController@index` | Main priority triage queue with filters and pagination. | Built | Baseline / WS1 (Year filter) |
| `GET` | `/admin/my-cases` | `Admin\ReportController@myCases` | Legacy alias issuing 302 redirect to `/admin/reports?my_cases=1`. | Built | Baseline |
| `GET` | `/admin/reports/{id}` | `Admin\ReportController@show` | 3-way comparative review page (Resident vs AI vs Final). | Built | Baseline |
| `POST\|PATCH` | `/admin/reports/{report}/review` | `Admin\ReportController@saveReview` | Confirms review values, AI override reason, `jurisdiction_status`/`jurisdiction_note` (`TR3.4`), and routes Mode A / Mode B. | Built | `TR3` |
| `PATCH` | `/admin/reports/{report}/assign` | `Admin\ReportController@assign` | Assigns or reassigns staff responsibility (`permission:reports.assign`) without changing status (`TR4.2`). | Built | `TR4.2` |
| `PATCH` | `/admin/reports/{report}/status` | `Admin\ReportController@updateStatus` | Manual status transition with mandatory note and reason code for `no_action`. | Built | Baseline |
| `PATCH` | `/admin/reports/{report}/emergency` | `Admin\ReportController@resolveEmergencyFlag` | Confirms or clears emergency flag (`ReportReviewService::resolveEmergency`). | Built | `TR3` |
| `PATCH` | `/admin/reports/{report}/duplicate` | `Admin\ReportController@markDuplicate` | Links duplicate concern under primary concern without setting status to merged (blocked for emergencies). | Built | `TR3` |
| `PATCH` | `/admin/reports/{report}/duplicate-suggestions/{suggestion}/dismiss` | `Admin\ReportController@dismissDuplicate` | Dismisses duplicate suggestion with audit log and ensures it is never recreated on re-run. | Built | `TR3` |
| `PATCH` | `/admin/reports/{report}/unmerge` | `Admin\ReportController@unmerge` | Unlinks duplicate child concern and returns report to standalone queue with previous status. | Built | Baseline |
| `PATCH` | `/admin/reports/{report}/promote-primary` | `Admin\ReportController@promotePrimary` | Promotes linked child concern to primary, re-pointing former primary and siblings. | Built | `TR3` |
| `PATCH` | `/admin/reports/{report}/mark-reference` | `Admin\ReportController@markReference` | Marks concern as related, recurring, or supplemental reference without hiding from queue. | Built | `TR3` |
| `PATCH` | `/admin/reports/{report}/reopen-and-link` | `Admin\ReportController@reopenAndLink` | Reopens a closed/resolved primary concern and links the current concern as a duplicate child. | Built | `TR3` |
| `POST` | `/admin/reports/{report}/info-requests` | `Admin\ReportController@storeInfoRequest` | Posts clarification inquiry (`needs_info`). | Built | Baseline |
| `POST` | `/admin/reports/{report}/proof-photos` | `Admin\ReportController@storeProofPhotos` | Uploads up to 5 multi-image resolution proofs. | Built | Baseline |
| `POST` | `/admin/reports/{report}/resolve` | `Admin\ReportController@proposeResolution` | Proposes resolution (`awaiting_confirmation`) with proof photos. | Built | `TR4` |
| `POST` | `/admin/reports/{report}/close` | `Admin\ReportController@closeManually` | Manual administrative closure (`role:admin` required). | Built | `TR4` |
| `POST` | `/admin/reports/{report}/internal-notes` | `Admin\ReportController@storeInternalNote` | Appends staff-only internal discussion note. | Built | Baseline |
| `GET` | `/admin/referrals` | `Admin\ReferralController@index` | Unified directory for internal dispatch and external agency referrals. | Built | WS5 |
| `GET` | `/admin/referrals/{id}` | `Admin\ReferralController@show` | Referral details, letter, and external agency tracking. | Built | WS5 |
| `GET` | `/admin/referrals/{id}/letter` | `Admin\ReferralController@letter` | Printable formal agency endorsement letter. | Built | WS5 |

---

## 5. Admin Routes (`routes/admin.php`)

Protected by `auth` and `role:admin`.

| Method | URI | Controller Action | Purpose | Status | Owner |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `GET` | `/admin/dashboard` | `Admin\DashboardController@index` | KPI metrics, category breakdowns, and AI insights. | Built | Baseline / WS1 |
| `GET` | `/admin/settings/categories` | `Admin\CategoryController@index` | Manage categories, question builder, and SLA hours. | Built | Baseline |
| `GET` | `/admin/settings/offices` | `Admin\OfficeController@index` | Manage internal committees and external agencies. | Built | Baseline |
| `GET` | `/admin/settings/routing-rules` | `Admin\RoutingRuleController@index` | Jurisdiction routing matrix and Mode A/B rules. | Built | Baseline |
| `GET` | `/admin/settings/priority-weights`| `Admin\SettingController@priorityWeights` | Adjust numerical weights for priority scoring. | Built | Baseline |
| `GET` | `/admin/audit-log` | `Admin\AuditLogController@index` | Immutable security audit trail of staff actions and settings. | Built | Baseline |
| `GET` | `/admin/reports/export` | `Admin\ReportController@exportCsv` | Streamed CSV download of reports matching queue filters. | Built | Baseline / WS1 |

---

## 6. Workstream Route Partitions

### A. Setup & System Wizard (`routes/setup.php` — WS1)
Guest / Initial Admin setup route group with `web` middleware.

| Method | URI | Route Name | Middleware / Permission | Purpose | Status |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `GET` | `/setup` | `setup.show` | `web` | 5-step interactive onboarding wizard (Verification, Admin Account, Profile, Fiscal Year, Personnel Review). | Built |
| `POST` | `/setup/step/{step}` | `setup.step` | `web` | Validate & save specific setup step. | Built |
| `POST` | `/setup/complete` | `setup.complete` | `web` | Finalize setup wizard & redirect to login. | Built |

### B. Settings, Fiscal Years, Calendar & Backups (`routes/settings.php` — WS1)
Protected by `auth`, `role:staff`, and granular permissions.

| Method | URI | Route Name | Middleware / Permission | Purpose | Status |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `GET` | `/admin/settings/general` | `admin.settings.general.edit` | `permission:settings.manage` | Core barangay profile & switches. | Built |
| `PUT` | `/admin/settings/general` | `admin.settings.general.update` | `permission:settings.manage` | Update general barangay settings. | Built |
| `GET` | `/admin/fiscal-years` | `admin.fiscal-years.index` | `permission:fiscal_year.manage` | Fiscal year management list. | Built |
| `POST` | `/admin/fiscal-years` | `admin.fiscal-years.store` | `permission:fiscal_year.manage` | Create new fiscal year. | Built |
| `POST` | `/admin/fiscal-years/{id}/activate` | `admin.fiscal-years.activate` | `permission:fiscal_year.manage` | Set active fiscal year. | Built |
| `POST` | `/admin/fiscal-years/{id}/lock` | `admin.fiscal-years.lock` | `permission:fiscal_year.manage` | Lock closed fiscal year (immutable). | Built |
| `POST` | `/admin/fiscal-years/switch-view` | `admin.fiscal-years.switch-view` | `auth` | Set session viewing fiscal year. | Built |
| `GET` | `/admin/settings/numbering` | `admin.numbering.edit` | `permission:settings.manage` | Numbering scheme formats ({MM}-{SEQ:3}-{YEAR}). | Built |
| `PUT` | `/admin/settings/numbering` | `admin.numbering.update` | `permission:settings.manage` | Update numbering formats. | Built |
| `GET` | `/admin/settings/calendar` | `admin.settings.calendar.index` | `permission:settings.manage` | Manage holidays for working days engine. | Built |
| `GET` | `/admin/settings/pending` | `admin.pending.index` | `permission:settings.manage` | Unconfirmed assumptions register. | Built |
| `POST` | `/admin/settings/pending/{id}/confirm` | `admin.pending.confirm` | `permission:settings.manage` | Confirm placeholder value. | Built |
| `GET` | `/admin/settings/templates` | `admin.templates.index` | `permission:templates.manage` | Response templates catalog. | Built |
| `GET` | `/admin/settings/case-types` | `admin.case-types.index` | `permission:settings.manage` | KP case categories and timeline flags. | Built |
| `GET` | `/admin/settings/escalation-destinations` | `admin.escalation-destinations.index` | `permission:settings.manage` | Manage court/prosecutor destinations. | Built |
| `GET` | `/admin/settings/backups` | `admin.backups.index` | `permission:backups.manage` | Database backup management & export. | Built |
| `POST` | `/admin/settings/backups/run` | `admin.backups.run` | `permission:backups.manage` | Trigger immediate system backup. | Built |
| `GET` | `/admin/settings/backups/{file}` | `admin.backups.download` | `permission:backups.manage` | Download private backup archive. | Built |
| `GET` | `/admin/search` | `admin.search` | `auth`, `role:staff`, `throttle:30,1` | Multi-year global search. | Built |

### C. People, Personnel & Reports Center (`routes/people.php`, `routes/reports_center.php` — WS2)
Protected by `auth`, `role:staff`, and granular permissions.

| Method | URI | Route Name | Middleware / Permission | Purpose | Status |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `GET` | `/admin/personnel` | `admin.personnel.index` | `permission:personnel.manage` | Directory of officials, tanods & Lupon. | Built |
| `GET` | `/admin/positions` | `admin.positions.index` | `permission:personnel.manage` | Manage barangay positions & codes. | Built |
| `GET` | `/admin/signatories` | `admin.signatories.edit` | `permission:personnel.manage` | Document signatory matrix. | Built |
| `PUT` | `/admin/signatories` | `admin.signatories.update` | `permission:personnel.manage` | Update document signatory roles. | Built |
| `GET` | `/admin/users` | `admin.users.index` | `permission:users.manage` | Manage staff accounts and presets. | Built |
| `GET` | `/admin/users/{id}/permissions` | `admin.users.permissions.edit` | `permission:users.manage` | Edit granular user permission checkboxes. | Built |
| `PUT` | `/admin/users/{id}/permissions` | `admin.users.permissions.update` | `permission:users.manage` | Apply permission preset or custom list. | Built |
| `GET` | `/admin/reports-center` | `admin.reports-center.index` | `permission:reports_center.view` | Report templates catalog (DILG/KP). | Built |
| `GET` | `/admin/reports-center/{key}` | `admin.reports-center.show` | `permission:reports_center.view` | Report parameter form and table preview. | Built |
| `POST` | `/admin/reports-center/{key}/export` | `admin.reports-center.export` | `permission:reports_center.export` | Export report to PDF, Excel, or Print. | Built |
| `GET` | `/admin/reports-center/generated/{id}` | `admin.reports-center.download` | `permission:reports_center.view` | Download previously generated report. | Built |

### D. Case Intake & Party Management (`routes/cases.php` — WS3)
Protected by `auth`, `role:staff`, and `permission:cases.view`.

| Method | URI | Route Name | Middleware / Permission | Purpose | Status |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `GET` | `/admin/cases` | `admin.cases.index` | `permission:cases.view` | Case list with deadline badges and filters. | Built |
| `GET` | `/admin/cases/create` | `admin.cases.create` | `permission:cases.create` | Blotter vs Complaint intake form. | Built |
| `POST` | `/admin/cases` | `admin.cases.store` | `permission:cases.create` | Persist case with duplicate warnings. | Built |
| `GET` | `/admin/cases/{id}` | `admin.cases.show` | `permission:cases.view` | Case dossier, parties, notes, timeline. | Built |
| `GET` | `/admin/cases/{id}/edit` | `admin.cases.edit` | `permission:cases.edit` | Edit complaint narrative and metadata. | Built |
| `PUT` | `/admin/cases/{id}` | `admin.cases.update` | `permission:cases.edit` | Update case details. | Built |
| `GET` | `/admin/parties` | `admin.parties.index` | `permission:cases.view` | Master party directory. | Built |
| `GET` | `/admin/parties/{id}` | `admin.parties.show` | `permission:cases.view` | Party profile and case history. | Built |
| `GET` | `/admin/parties/{party}/merge` | `admin.parties.merge.create` | `permission:cases.edit` | Side-by-side party merge preview. | Built |
| `POST` | `/admin/parties/{party}/merge` | `admin.parties.merge.store` | `permission:cases.edit` | Commit party record merge. | Built |
| `POST` | `/admin/reports/{id}/convert-to-case`| `admin.reports.convert-to-case` | `permission:cases.create` | Prefill dispute intake from report. | Built |

### E. Case Procedural Actions & Deadlines (`routes/case_actions.php` — WS4)
Protected by `auth`, `role:staff`, and procedural permissions.

| Method | URI | Route Name | Middleware / Permission | Purpose | Status |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `GET` | `/admin/secretary` | `admin.secretary` | `permission:cases.view` | Secretary operational reminders dashboard. | Built |
| `GET` | `/admin/hearings` | `admin.hearings.index` | `permission:cases.summons` | Hearing schedule calendar & upcoming roster.| Built |
| `GET` | `/admin/cases/{id}/summons/create` | `admin.cases.summons.create` | `permission:cases.summons` | Form to generate sequential summons. | Built |
| `POST` | `/admin/cases/{id}/summons` | `admin.cases.summons.store` | `permission:cases.summons` | Issue sequential summons. | Built |
| `GET` | `/admin/cases/{id}/summons/{s}/print` | `admin.cases.summons.print` | `permission:cases.summons` | Printable summons with signature block. | Built |
| `POST` | `/admin/cases/{id}/summons/{s}/void` | `admin.cases.summons.void` | `permission:cases.summons` | Void summons with mandatory note. | Built |
| `POST` | `/admin/cases/{id}/summons/{s}/service` | `admin.cases.summons.service` | `permission:cases.summons` | Record summons service result. | Built |
| `POST` | `/admin/cases/{id}/summons/{s}/attendance`| `admin.cases.summons.attendance`| `permission:cases.summons` | Record party attendance at hearing. | Built |
| `POST` | `/admin/cases/{id}/hearings` | `admin.cases.hearings.store` | `permission:cases.summons` | Schedule conciliation hearing. | Built |
| `POST` | `/admin/hearings/{h}/outcome` | `admin.cases.hearings.outcome` | `permission:cases.summons` | Record hearing outcome proceedings. | Built |
| `POST` | `/admin/cases/{id}/settle` | `admin.cases.settle` | `permission:cases.edit` | Record settlement terms & agreement upload. | Built |
| `GET` | `/admin/cases/{id}/escalate` | `admin.cases.escalate.create` | `permission:cases.escalate` | CFA / Court escalation form. | Built |
| `POST` | `/admin/cases/{id}/escalate` | `admin.cases.escalate.store` | `permission:cases.escalate` | Certify case & issue CFA. | Built |
| `GET` | `/admin/cases/{id}/escalate/letter` | `admin.cases.escalate.letter` | `permission:cases.escalate` | Printable CFA & endorsement letter. | Built |
| `POST` | `/admin/cases/{id}/notes` | `admin.cases.notes.store` | `permission:cases.view` | Append investigation or hearing notes. | Built |

### F. External Agency Portal & Referrals (`routes/agency.php` — WS5)
Protected by `auth`, `role:agency`, `agency.active` (or `agencies.manage` on admin side).

| Method | URI | Route Name | Middleware / Permission | Purpose | Status |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `GET` | `/agency/register` | `agency.register` | `guest`, `throttle:5,1` | Agency registration with ID/letter upload. | Built |
| `POST` | `/agency/register` | `agency.register.store` | `guest`, `throttle:5,1` | Submit credentials and official agency proof. | Built |
| `GET` | `/agency/pending` | `agency.pending` | `auth` | Awaiting admin account approval landing page.| Built |
| `GET` | `/agency/dashboard` | `agency.dashboard` | `role:agency, agency.active` | Office-scoped counts, trends, and recent referrals. | Built |
| `GET` | `/agency/referrals` | `agency.referrals.index` | `role:agency, agency.active` | Office-scoped Reports list with `q` and `status` filters. | Built |
| `GET` | `/agency/referrals/{id}` | `agency.referrals.show` | `role:agency, agency.active` | Referral case dossier & paper attachments. | Built |
| `POST/PUT` | `/agency/referrals/{id}` | `agency.referrals.update` / `agency.referrals.put` | `role:agency, agency.active` | Submit a referral action using `action_type`. | Built |
| `POST` | `/agency/referrals/{id}/message` | `agency.referrals.message` | `role:agency, agency.active` | Send direct message to barangay staff. | Built |
| `GET` | `/agency/team` | `agency.team.index` | `role:agency, agency.active` | Agency office team roster (Office Admin). | Built |
| `POST` | `/agency/team/invite` | `agency.team.invite` | `role:agency, agency.active` | Send invite link to agency colleague. | Built |
| `GET` | `/agency/invite/{token}` | `agency.invite.show` | `public`, `throttle:5,1` | Invited agency colleague registration form. | Built |
| `POST` | `/agency/invite/{token}` | `agency.invite.accept` | `public`, `throttle:5,1` | Complete invited registration. | Built |
| `GET` | `/admin/agencies` | `admin.agencies.index` | `permission:agencies.manage` | Admin review list of partner agency requests.| Built |
| `GET` | `/admin/agencies/{id}/document` | `admin.agencies.document` | `permission:agencies.manage` | Stream private ID/letter proof document. | Built |
| `POST` | `/admin/referrals/{id}/send` | `admin.referrals.send` | `permission:referrals.manage` | Transmit prepared referral to agency portal. | Built |

The Post Update form sends `action_type=action_taken` and accepts optional multipart `photos[]`. Mark Resolved sends `action_type=mark_resolved` with a resolution `note` and either multipart `proof_photos[]` or `no_photo_reason`. The array fields accept up to five JPG, PNG, or WebP photos at 5 MB each by default. Photo uploads appear in the authorized referral attachments. Return to Barangay sends `action_type=return_to_barangay` and a required `reason`.

### G. Legacy File Import (`routes/imports.php` — WS6, Stretch)
Protected by `auth`, `role:staff`, `permission:imports.manage`.

| Method | URI | Route Name | Middleware / Permission | Purpose | Status |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `GET` | `/admin/imports` | `admin.imports.index` | `permission:imports.manage` | Batch history of Excel/CSV imports. | Built |
| `GET` | `/admin/imports/create` | `admin.imports.create` | `permission:imports.manage` | Upload file and download blank template. | Built |
| `POST` | `/admin/imports` | `admin.imports.store` | `permission:imports.manage` | Store file on private disk & create batch. | Built |
| `GET` | `/admin/imports/{id}/map` | `admin.imports.map` | `permission:imports.manage` | Interactive column mapping screen. | Built |
| `POST` | `/admin/imports/{id}/map` | `admin.imports.save-map` | `permission:imports.manage` | Save column mapping & validate sample. | Built |
| `GET` | `/admin/imports/{id}/preview` | `admin.imports.preview` | `permission:imports.manage` | Preview parsed rows and duplicate warnings. | Built |
| `POST` | `/admin/imports/{id}/commit` | `admin.imports.commit` | `permission:imports.manage` | Commit rows in chunks (original case numbers). | Built |
| `POST` | `/admin/imports/{id}/rollback` | `admin.imports.rollback` | `permission:imports.manage` | Roll back committed batch completely. | Built |

---

## 7. Voice Intake & Analysis Routes (Record-First Pipeline)

| Method | URI | Route Name | Middleware / Permission | Purpose | Status |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `POST` | `/report/voice/analyze` | `reports.voice.analyze` | `public`, `throttle:3,10` | Resident voice intake: analyzes audio, returns candidate pre-fill fields (includes category suggestion if clearly described; strictly omits raw transcript and urgency; drops contact on anonymous). | Implemented |
| `POST` | `/admin/reports/phone/analyze` | `admin.reports.phone.analyze` | `auth`, `role:staff`, `permission:reports.log_phone` | Staff phone intake: analyzes audio, returns transcript, extracted contact details, category & urgency suggestions. | Implemented |
| `POST` | `/report/voice/transcribe` | `reports.voice.transcribe` | `public`, `throttle:5,1` | Legacy raw transcription endpoint (backward compatibility). | Implemented |
| `GET` | `/admin/reports/phone` | `admin.reports.phone.create` | `auth`, `role:staff`, `permission:reports.log_phone` | Renders the hotline phone complaint intake form. | Implemented |
| `POST` | `/admin/reports/phone` | `admin.reports.phone.store` | `auth`, `role:staff`, `permission:reports.log_phone` | Submits staff-managed telephone report with verbal consent (`consent_recorded_by`) and audio token. The reference is not a resident access credential; no resident key handoff is currently implemented. | Implemented; resident access follow-up open |
| `GET` | `/admin/reports/{report}/audio` | `admin.reports.audio` | `auth`, `role:staff`, `permission:reports.view` | Streams private audio with HTTP Range support (`Cache-Control: private, no-store`). | Implemented |
| `POST` | `/admin/reports/{report}/audio/verify` | `admin.reports.audio.verify` | `auth`, `role:staff`, `permission:reports.view` | Staff listens to uncertain audio, confirms/inputs text, and clears review gate. | Implemented |

### Request & Response Specifications

#### 1. Voice Analyze Endpoints (`POST /report/voice/analyze` and `POST /admin/reports/phone/analyze`)
- **Request**: `multipart/form-data`
  - `audio`: Required audio file (max 10 MB, verified audio MIME: `audio/webm`, `audio/ogg`, `audio/wav`, `audio/mp4`, `audio/mpeg`, `video/webm`).
  - `duration_seconds`: Optional integer ($\le 120\text{s}$).
  - `anonymous`: Optional boolean (resident endpoint; when true, server drops caller contact).
  - `mock_scenario`: Optional string (`full`, `no_contact`, `partial`, `unclear`, `emergency`) for testing and offline evaluation.
- **Limits & Abuse Prevention**:
  - Per-IP rate limiting: 3 requests per 10 minutes on resident endpoint (`throttle:3,10`).
  - Daily analysis limit: `voice.daily_analyze_limit` (default 100); when reached, returns fallback without calling Gemini.
  - Resident toggle: `voice.resident_recording_enabled`; when false, returns disabled fallback.

- **Response - Staff Success (`clarity = clear` or `partial`)**:
  ```json
  {
    "ok": true,
    "token": "3fa85f64-5717-4562-b3fc-2c963f66afa6",
    "status": "done",
    "clarity": "clear",
    "is_partial": false,
    "is_unclear": false,
    "notice": null,
    "language": "fil",
    "transcript": "Magandang umaga, ako si Maria Santos, 09171234567. May tambak na basura sa Purok 2 malapit sa school...",
    "description": "May tambak na basura sa Purok 2 malapit sa school na hindi nahahakot.",
    "caller_name": "Maria Santos",
    "caller_phone": "09171234567",
    "caller_email": "maria@example.com",
    "purok": "Purok 2",
    "purok_id": 2,
    "landmark": "Near school",
    "category": "garbage",
    "category_id": 3,
    "urgency": "High",
    "emergency": false,
    "wants_anonymous": false,
    "not_stated": []
  }
  ```

- **Response - Resident Success (PII Isolated & Suggestions Hidden)**:
  ```json
  {
    "ok": true,
    "token": "3fa85f64-5717-4562-b3fc-2c963f66afa6",
    "status": "done",
    "clarity": "clear",
    "is_partial": false,
    "is_unclear": false,
    "notice": null,
    "language": "fil",
    "description": "May tambak na basura sa Purok 2 malapit sa school na hindi nahahakot.",
    "caller_name": "Maria Santos",
    "caller_phone": "09171234567",
    "caller_email": null,
    "purok": "Purok 2",
    "purok_id": 2,
    "landmark": "Near school",
    "category": "garbage",
    "category_id": 1,
    "urgency": null,
    "emergency": false,
    "wants_anonymous": false,
    "not_stated": ["caller_email"]
  }
  ```
  *(Note: Raw `transcript` is omitted entirely; `urgency` is strictly `null` as resident form has no urgency field; `category` may be returned as an editable suggestion labeled "From recording" if clearly described in audio; if anonymous mode is requested, all contact details are returned as `null`)*.

- **Response - Unclear Audio (`transcript_status = needs_verification`)**:
  ```json
  {
    "ok": true,
    "token": "3fa85f64-5717-4562-b3fc-2c963f66afa6",
    "status": "needs_verification",
    "clarity": "unclear",
    "is_partial": false,
    "is_unclear": true,
    "notice": "We couldn't clearly transcribe parts of your voice note. Barangay staff will listen and review it before processing.",
    "language": null,
    "description": "",
    "caller_name": null,
    "caller_phone": null,
    "caller_email": null,
    "purok": null,
    "purok_id": null,
    "landmark": null,
    "category": null,
    "category_id": null,
    "urgency": null,
    "emergency": false,
    "wants_anonymous": false,
    "not_stated": ["caller_name", "caller_phone", "caller_email", "purok", "landmark", "category", "urgency", "description"]
  }
  ```
  *(No candidate fields are pre-filled; unstated fields show "Not provided"; report is accepted into `submitted` with placeholder if empty, and staff must verify before routing)*.

- **Response - Fallback (Daily Limit or Feature Disabled)**:
  ```json
  {
    "ok": false,
    "status": "limit_reached",
    "fallback": true,
    "message": "The daily voice analysis limit has been reached. Please fill in the report details manually."
  }
  ```

#### 2. Hotline Phone Report Submission (`POST /admin/reports/phone`)
- **Request**:
  - `audio_token`: UUID token (optional if officer typed notes directly).
  - `caller_name`: String (optional).
  - `caller_contact`: String (optional).
  - `purok_id`: Foreign key (required).
  - `description`: Text (required; officer notes or verified transcript).
  - `verbal_consent`: Boolean `true` (required checkbox certifying verbal consent).

#### 3. Audio Streaming Endpoint (`GET /admin/reports/{report}/audio`)
- **Headers**:
  - `Range: bytes=0-` (supported for seeking/scrubbing).
  - Returns `206 Partial Content` with `Content-Range`, `Content-Type: audio/webm` (or matching mime), `Cache-Control: private, no-store`.
  - Responds `403 Forbidden` if user lacks `reports.view` or report has no audio.
  - Never accessible on unauthenticated public routes.

#### 4. Staff Audio Verification (`POST /admin/reports/{report}/audio/verify`)
- **Request**:
  - `verified_description`: Text (required; confirmed transcript or corrected text).
  - `verification_note`: Text (optional).
- **Response**: Redirect back to report review page with success toast. Satisfies the audio verification requirement for routing.

---

## 14. Complaint Intake & Formal-Record Endpoints (Current `dev` Baseline vs. `TR5` Reconciliation)

### Complaint particulars AI review

| Method and path | Permission | Behavior |
| --- | --- | --- |
| `GET /admin/complaints/{complaint}/ai-analysis` | `cases.view` | Returns the current status, stale indicator, confidence, available suggestions, and analysis ID. |
| `POST /admin/complaints/{complaint}/analyze-ai` | `cases.edit` | Accepts optional draft `narrative` text and requests suggestions without saving the draft. Repeated requests for the same completed narrative reuse the result. |
| `POST /admin/complaints/{complaint}/retry-ai` | `cases.edit` | Reuses the analysis handler and requests a fresh result, including after failure. |
| `PUT /admin/complaints/{complaint}/update-fields` | `cases.edit` | Saves the approved particulars and accepts optional JSON `ai_actions` from the form. The existing POST alias uses the same handler. |

Analyze and retry use the Concern Intake limit of ten requests per minute, reject read-only complaints, and return JSON for requests with `Accept: application/json`. Save verifies suggestion provenance against the current result and persists the final field sources and audit trail in one transaction.

> [!IMPORTANT]
> **Read-only baseline verification (`dev` at `ae365cd`, 2026-11-29; not the TR5.1 audit):**
> - Resident complaint intake is registered at `GET /complaint`, `POST /complaint`, and `GET /complaint/received`.
> - Pending intakes are shown from the `/admin/cases` docket tab; there is no separate `GET /admin/cases/intakes` index route. Individual intake and action routes are registered in `routes/cases.php`.
> - `CaseIntakeController@docket` creates a `BarangayCase` and parties directly from a `ComplaintIntake`, then marks that intake docketed. This is the legacy implementation, not evidence that the required three-record TR5 design or acceptance gate is complete.
>
> These observations are not a substitute for the required read-only `TR5.1 [AUDIT FIRST]` inventory and approval.

### 14.1 Public Resident Complaint Intake (`routes/resident.php`, Current Baseline)

#### `GET /complaint`
- **Controller**: `ComplaintController@create`
- **Status**: Built baseline
- **Middleware**: `web` (Turbo Drive disabled, 375px mobile first)
- **Description**: Displays the compact single-card resident dispute complaint intake form directly without an upfront 911 or VAWC screening gate.

#### `POST /complaint/draft` (`complaint.draft`)

- Public web route with CSRF protection and a limit of 10 requests per minute. Accepts only `description` (required, max 5,000 characters), optional existing `purok_id` and `category_id`, and optional `landmark` (max 255 characters).
- Copies a draft into the current session and redirects to `GET /complaint?from=concern`. The server looks up the Purok name and suggests a complaint type only when an available option has the same name as the concern category.
- Plain `GET /complaint` opens the blank form. A successful complaint submission clears the session draft.

#### `POST /complaint`
- **Controller**: `ComplaintController@store`
- **Status**: Built baseline
- **Middleware**: `web`, `throttle:3,10` (rate limited; spam protection via honeypot)
- **Payload**:
  - `complainant_name` (string, required)
  - `complainant_alias` (string, nullable)
  - `complainant_age` (integer, nullable)
  - `complainant_contact` (string, required)
  - `complainant_address` (string, required)
  - `complainant_residency_claim` (nullable string: `resident`, `non_resident`, `transient`, or `unverified`)
  - `respondent_name` (string, required; stored as unlinked free text)
  - `respondent_alias` (string, nullable)
  - `respondent_address` (string, required)
  - `respondent_contact` (string, nullable)
  - `incident_narrative` or legacy `what_happened` (one required)
  - `rights_and_relief` or legacy `rights_violated` (one required)
  - Legacy 5W fields (`who_involved`, `when_happened`, `where_happened`, `why_how_happened`) are optional.
  - `relief_requested` (string, nullable)
  - `case_type_suggestion` (string, nullable)
  - `consent` (accepted, required; RA 10173 data privacy consent)
- **Behavior**: Persists a `ComplaintIntake` in `pending` status and requests advisory analysis of the redacted narrative and relief. Submission alone does not create a `BarangayCase` or party records. The separate legacy docket action is described below.
- **Response**: Redirects to `/complaint/received`.

#### `GET /complaint/received`
- **Controller**: `ComplaintController@received`
- **Status**: Built baseline
- **Description**: Displays acknowledgement screen only: *"Your complaint request has been received. Please visit the Barangay Calarian Hall to sign and complete filing."* Strictly reveals NO case status, NO respondent information, and NO dispute tracking.

### 14.2 Staff Pending Intakes Review (`routes/cases.php`, Legacy Baseline)

#### `GET /admin/cases?tab=pending_intake`
- **Controller**: `Admin\CaseController@index`
- **Status**: Built baseline; tab is part of the docket page, not a separate intake index endpoint.
- **Permission**: `cases.view`
- **Description**: Renders the Cases Docket, including its pending-intake tab.

#### `GET /admin/cases/intakes/{intake}`
- **Controller**: `Admin\CaseIntakeController@show`
- **Status**: Built baseline
- **Permission**: `cases.view`
- **Description**: Displays complete details of the resident complaint intake, showing complainant details, respondent free-text details, 5Ws, rights violated, relief requested, and duplicate warnings.

#### `POST /admin/cases/intakes/{intake}/docket`
- **Controller**: `Admin\CaseIntakeController@docket`
- **Status**: Built legacy baseline; gated by `TR5.1 [AUDIT FIRST]` for target workflow changes.
- **Permission**: `cases.edit`
- **Description**: Creates a `BarangayCase` in `filed` status and party records from the intake, updates the intake to `docketed`, and logs the action. This legacy operation does not establish the Master Specification's separate Blotter Entry, Complaint, and Barangay Case model or its required complaint-acceptance handoff.

#### `POST /admin/cases/intakes/{intake}/reject`
- **Controller**: `Admin\CaseIntakeController@reject`
- **Status**: Built baseline
- **Permission**: `cases.edit`
- **Payload**:
  - `outcome_reason` (string, required, max 50 characters).
  - `explanation_note` (string, required): Written justification.
- **Description**: Marks the intake `rejected` and records the reason and reviewing user.

### 14.3 Case Procedures & Printables (`routes/cases.php` and `routes/case_actions.php`, Legacy Baseline)

#### `POST /admin/cases/{case}/first-meeting`
- **Controller**: `Admin\CaseController@updateFirstMeeting`
- **Status**: Built baseline
- **Permission**: `cases.edit`
- **Payload**: `first_meeting_on` (date, required)
- **Description**: Records the first meeting date. This route description does not confirm the legal applicability of a statutory deadline.

#### `POST /admin/cases/{case}/eligibility`
- **Controller**: `Admin\CaseController@updateEligibility`
- **Status**: Built baseline
- **Permission**: `cases.edit`
- **Payload**: `kp_eligibility` object containing `same_barangay`, `kp_matter`, `non_confidential`, and `residency_verified`.
- **Description**: Saves the case eligibility checklist. Procedural/legal rules remain subject to barangay confirmation.

The previously proposed `POST /admin/cases/{case}/upload-scan` route is not listed among the currently registered routes; do not treat it as available.

#### Registered Printable Routes
- `GET /admin/cases/{case}/printables/blotter-extract`
- `GET /admin/cases/{case}/printables/complaint`
- `GET /admin/cases/{case}/printables/summons/{summons?}`
- `GET /admin/cases/{case}/printables/conciliation-notice/{hearing?}`
- `GET /admin/cases/{case}/printables/settlement`
- `GET /admin/cases/{case}/printables/cfa`

These are existing legacy endpoints and are subject to the `TR5.1 [AUDIT FIRST]` reconciliation. Their existence does not approve statutory procedures or mean TR5 is complete.

### 14.4 Formal Complaint Relationships, Counterclaims & Shared Referrals

#### `POST /admin/complaints/{complaint}/links/duplicate`
- **Permission**: `complaints.edit`
- **Payload**: `primary_id` (integer, required), `reason` (string, required)
- **Description**: Links the complaint as a duplicate of another complaint. The duplicate child is closed (`status = 'closed_duplicate'`), cannot be docketed, and any existing children are re-pointed to prevent chains.

#### `POST /admin/complaints/{complaint}/links/cross-complaint`
- **Permission**: `complaints.edit`
- **Payload**: `target_id` (integer, required), `reason` (string, optional)
- **Description**: Confirms a cross-complaint relationship between two complaints with reversed complainant/respondent roles. Both complaints remain fully active.

#### `POST /admin/complaints/{complaint}/links/related`
- **Permission**: `complaints.edit`
- **Payload**: `target_id` (integer, required), `reason` (string, optional)
- **Description**: Confirms a related relationship (same respondent or incident, different complainants). Both remain active.

#### `POST /admin/complaints/{complaint}/links/supplemental`
- **Permission**: `complaints.edit`
- **Payload**: `target_id` (integer, required), `supplemental_notes` (string, required), `attachments` (file array, optional)
- **Description**: Appends supplemental information as an addendum to the target complaint's `supplements` JSON array without overwriting the original narrative.

#### `POST /admin/complaints/{complaint}/links/recurring`
- **Permission**: `complaints.edit`
- **Payload**: `target_id` (integer, required), `reason` (string, optional)
- **Description**: Marks a complaint as recurring relative to a past complaint.

#### `POST /admin/complaints/{complaint}/links/dismiss`
- **Permission**: `complaints.edit`
- **Payload**: `target_id` (integer, required), `relationship_type` (string, required), `reason` (string, optional)
- **Description**: Dismisses a suggested relationship link. Dismissed suggestions are never recreated on subsequent detection runs.

#### `POST /admin/complaints/{complaint}/links/unlink`
- **Permission**: `complaints.edit`
- **Payload**: `link_id` (integer, required)
- **Description**: Unlinks a confirmed relationship. If the unlinked complaint was a duplicate child, restores its status to `pending`.

#### `POST /admin/blotter/{blotter}/refer`
- **Permission**: `blotter.edit`
- **Payload**: `agency_id` (integer, required), `reason_category` (string, required), `notes` (string, required), `method` (string, required), `contact_person` (string, optional), `information_shared` (array, optional), `resident_informed` (boolean, optional), `resident_informed_how` (string, optional), `confirm_override` (boolean, optional)
- **Description**: Creates a referral for a Blotter entry using the polymorphic `referrals` table. Blotter status is never changed (stays `recorded`). Warns staff if linked records are already referred.

#### `POST /admin/cases/{case}/claims/{claim}/bar-counterclaim`
- **Permission**: `cases.edit`
- **Payload**: `ineligibility_reason` (string, required)
- **Description**: Marks a case counterclaim as `barred` due to KP ineligibility and issues a Certificate to Bar Counterclaim timestamp with the reviewing officer's ID.

#### `PATCH /admin/referrals/{referral}/status` & `POST /admin/referrals/{referral}/update-status`
- **Permission**: `reports.edit` / `complaints.edit`
- **Payload**: `status` (string, required: `accepted`, `declined`, `completed`), `notes` (string, optional), `reopen_record` (boolean, optional)
- **Description**: Updates the outcome status of an external referral. If the referral is returned or declined and `reopen_record` is selected, reopens the parent complaint back to `pending`.

> [!NOTE]
> **Permission Slugs**: Currently **22 permission slugs** are seeded in `RequiredDataSeeder.php` (including `reports.assign` added in `TR4.2`). Any formal-record permission adjustments for separating Blotter, Complaint, and Barangay Case are subject to `TR5.1 [AUDIT FIRST]` and `TR6.2`.
