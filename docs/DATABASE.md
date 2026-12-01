# Database Architecture & Entity Specifications

The additive report thread migration creates report_thread_messages and report_thread_reads. Messages are append-only through the application. Images use private local storage. The read table tracks the latest opened message per user and report.


Complete relational schema specification for the SQLite (development) and MySQL (production target) databases of **Barangay Problem Reporting and Management System**.

> [!IMPORTANT]
> **Authority & `[AUDIT FIRST]` Rule**:
> - Intended domain entities and formal-record separation (**Blotter Entry**, **Complaint**, and **Barangay Case** as three distinct official records) are governed by [**`docs/BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md`**](BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md) (`2026-11-28`).
> - Tables and columns below reflect the **verified migrations committed on `dev` (`29b038d`)**. No formal-record schema changes may be introduced before completing **`TR5.1 [AUDIT FIRST]`** (`docs/TASKS.md`).

---

## 1. Relational Entity Overview

```mermaid
erDiagram
    USERS ||--o{ REPORTS : "assigned_to / reviewed_by"
    USERS ||--o{ STATUS_LOGS : "user_id"
    USERS ||--o{ INTERNAL_NOTES : "user_id"
    PUROKS ||--o{ REPORTS : "purok_id"
    CATEGORIES ||--o{ REPORTS : "category_id"
    OFFICES ||--o{ REPORTS : "office_id"
    REPORTS ||--o| REPORT_AI_RESULTS : "has one"
    REPORTS ||--o{ REPORT_PHOTOS : "has many"
    REPORTS ||--o{ REPORT_PROOF_PHOTOS : "has many"
    REPORTS ||--o{ STATUS_LOGS : "has many"
    REPORTS ||--o{ INTERNAL_NOTES : "has many"
    REPORTS ||--o{ INFO_REQUESTS : "has many"
    REPORTS ||--o{ RESOLUTION_PROOFS : "has many"
    REPORTS ||--o| FEEDBACK : "has one"
    REPORTS ||--o{ REFERRALS : "has many"
    OFFICES ||--o{ REFERRALS : "office_id"
    CATEGORIES ||--o{ ROUTING_RULES : "category_id"
    OFFICES ||--o{ ROUTING_RULES : "office_id"
```

---

## 2. Table Specifications

### `users`
- `id` (bigint unsigned, PK)
- `name` (string)
- `email` (string, unique)
- `password` (string, hashed)
- `role` (string(20): `admin`, `staff`, `agency`; default: `staff`) — coarse access tier ONLY. `personnel` is NOT a role.
- `office_id` (foreignId `offices`, nullable) — required for `agency` users (points to an external office with `is_external = true`); null for `admin` and `staff`.
- `is_active` (boolean, default: true)
- `must_change_password` (boolean, default: false)
- `last_login_at` (timestamp, nullable)
- `email_verified_at` (timestamp, nullable) — required for active agency portal access.
- `timestamps`

> **Note on Position and Access Control**:
> - `Position` is **never** stored directly on `users` as `position_id` to prevent dual-source-of-truth drift. Instead, `User::position()` is a `hasOneThrough(Position::class, Personnel::class, 'user_id', 'id', 'id', 'position_id')` relationship through the assignable `personnel` record.
> - Barangay positions (e.g. `punong_barangay`, `barangay_secretary`, `lupon_member`, `barangay_tanod`, `kagawad_peace_order`) do not dictate permissions on their own. Permissions derive strictly from `role` (where `admin` has all permissions) plus permission presets (`staff_full`, `case_encoder`, `case_reviewer`, `reports_analyst`) or explicit user permissions.
> - Agency users do not have a position or permission preset; their access is scoped strictly to external referrals assigned to their `office_id`.

### `puroks`
- `id` (bigint unsigned, PK)
- `code` (string, unique, nullable) — Stable slug (`purok-1`..`purok-7`; `mock-purok-1`..`mock-purok-7` for simulated prototype polygons in `local`/`testing` only)
- `name` (string, unique)
- `boundary_geometry` (json, nullable) — GeoJSON `Polygon`/`MultiPolygon` (`[PROVISIONAL]` for mock Puroks; official Barangay Calarian Purok boundaries pending)
- `is_active` (boolean, default: true)
- `timestamps`

### `categories`
- `id` (bigint unsigned, PK)
- `name` (string)
- `slug` (string, unique)
- `risk_weight` (integer, default: 1)
- `default_office_id` (foreignId `offices`, nullable)
- `sla_hours` (unsigned integer, nullable)
- `question_schema` (json, nullable) — Dynamic questions schema
- `is_sensitive` (boolean, default: false) — Confidential/sensitive desk flag (VAWC, child protection); skips automated duplicate suggestion generation
- `is_active` (boolean, default: true)
- `timestamps`

### `offices`
- `id` (bigint unsigned, PK)
- `name` (string)
- `type` (enum: `internal`, `external`, default: `internal`)
- `description` (text, nullable)
- `contact` (string, nullable)
- `default_assignee_id` (foreignId `users`, nullable)
- `is_internal` (boolean, default: true)
- `is_active` (boolean, default: true)
- `timestamps`

### `routing_rules`
- `id` (bigint unsigned, PK)
- `category_id` (foreignId `categories`, cascade)
- `office_id` (foreignId `offices`, cascade)
- `within_authority` (boolean, default: true) — Controls Mode A vs. Mode B
- `jurisdiction_note` (text, nullable)
- `timestamps`

### `reports` (Primary Concern Aggregate)
- `id` (bigint unsigned, PK)
- `fiscal_year_id` (foreignId `fiscal_years`, nullable)
- `tracking_code` (string, unique, indexed) — Format: `BRG-XXXXXX`
- `resident_access_token_hash` (string(64), nullable, unique) — SHA-256 hash of the separate resident bearer key; null on historical records until safe reissue.
- `resident_access_token` (text, nullable, encrypted cast) — Encrypted resident key for submission receipts and secure notification links; hidden from model JSON serialization.
- `source` (string(20), default: `web`) — `web`, `voice`, `phone_log`
- `description` (text) — Immutable resident-submitted description
- `staff_description` (text, nullable) — Staff-reviewed/edited operational description
- `category_id` (foreignId `categories`, nullable)
- `resident_category_id` (foreignId `categories`, nullable) — Original resident snapshot
- `purok_id` (foreignId `puroks`, nullable)
- `resident_purok_id` (foreignId `puroks`, nullable) — Original resident snapshot
- `landmark` (string, nullable)
- `resident_landmark` (string, nullable) — Original resident snapshot
- `lat` (decimal 10,7, nullable) — Original resident-pinned latitude
- `lng` (decimal 10,7, nullable) — Original resident-pinned longitude
- `jurisdiction_status` (string(20), nullable) — Staff assessment (`within`, `outside`, `uncertain`) (`TR3.4`)
- `jurisdiction_note` (text, nullable) — Mandatory justification when `outside` or `uncertain` (`TR3.4`)
- `jurisdiction_assessed_by` (foreignId `users`, nullable) — Reviewing officer (`TR3.4`)
- `jurisdiction_assessed_at` (timestamp, nullable) — Assessment timestamp (`TR3.4`)
- `status` (string, indexed) — Canonical 12 statuses: `submitted`, `under_review`, `routed`, `in_progress`, `needs_info`, `awaiting_confirmation`, `resolved`, `reopened`, `emergency_flagged`, `referred`, `merged`, `no_action`.
- `no_action_reason` (string, indexed, nullable) — Reason code for `no_action` (`not_barangay_matter`, `emergency_redirected`, `cannot_resolve`, `invalid_report`, `resident_unreachable`, `converted_to_case`).
- `urgency` (enum: `Low`, `Medium`, `High`, `Critical`, nullable)
- `priority_score` (integer, default: 0, indexed)
- `summary` (text, nullable)
- `is_emergency` (boolean, default: false, indexed)
- `people_at_risk` (boolean, default: false) — Safety danger checkbox
- `is_ongoing` (boolean, default: false)
- `is_recurring` (boolean, default: false)
- `answers` (json, nullable) — Resident responses to category questions
- `photo_path` (string, nullable) — Primary initial photo
- `photo_mismatch` (boolean, default: false)
- `reporter_name` (string, nullable) — Staff-only (PII)
- `reporter_contact` (string, nullable) — Staff-only (PII)
- `reporter_email` (string, nullable) — Staff-only (PII)
- `preferred_contact` (enum: `email`, `phone`, `none`, default: `none`)
- `is_anonymous` (boolean, default: false)
- `consent_at` (timestamp, nullable) — Mandatory privacy consent
- `consent_recorded_by` (foreignId `users`, nullable) — Staff officer certifying verbal consent on phone hotline intake
- `office_id` (foreignId `offices`, nullable)
- `assigned_to` (foreignId `users`, nullable)
- `reviewed_by` (foreignId `users`, nullable)
- `reviewed_at` (timestamp, nullable)
- `review_note` (text, nullable)
- `due_at` (timestamp, nullable) — SLA deadline
- `escalated_at` (timestamp, nullable)
- `resolved_at` (timestamp, nullable)
- `resolution_confirmed_at` (timestamp, nullable)
- `reopened_count` (unsigned integer, default: 0)
- `primary_report_id` (foreignId `reports`, nullable, index) — Canonical primary concern pointer for queue filtering and single-primary hierarchy
- `merged_into_id` (foreignId `reports`, nullable) — Legacy pointer (retained for backward compatibility; canonical source is `report_links` / `primary_report_id`)
- `ai_status` (string: `pending`, `processing`, `done`, `failed`, default: `pending`)
- `timestamps`

### `report_ai_results`
- `id` (bigint unsigned, PK)
- `report_id` (foreignId `reports`, cascade, unique)
- `suggested_category` (string, nullable)
- `suggested_urgency` (string, nullable)
- `summary` (text, nullable)
- `photo_description` (text, nullable)
- `photo_mismatch` (boolean, default: false)
- `emergency_flag` (boolean, default: false)
- `key_facts` (json, nullable)
- `confidence` (float, nullable)
- `raw_response` (json, nullable)
- `model` (string, nullable)
- `error` (text, nullable)
- `timestamps`

### `status_logs`
- `id` (bigint unsigned, PK)
- `report_id` (foreignId `reports`, cascade)
- `user_id` (foreignId `users`, nullable) — Null for resident/system actions
- `office_id` (foreignId `offices`, nullable)
- `from_status` (string, nullable)
- `to_status` (string)
- `no_action_reason` (string, nullable) — Reason code recorded on transition to `no_action`
- `note` (text, nullable)
- `visible_to_resident` (boolean, default: true)
- `created_at` (timestamp)

### `report_proof_photos`
- `id` (bigint unsigned, PK)
- `report_id` (foreignId `reports`, cascade)
- `photo_path` (string)
- `original_name` (string, nullable)
- `file_size_bytes` (bigint unsigned, nullable)
- `mime_type` (string, nullable)
- `timestamps`

### `referrals`
- `id` (bigint unsigned, PK)
- `report_id` (foreignId `reports`, cascade)
- `office_id` (foreignId `offices`, cascade)
- `referral_number` (string, unique, indexed) — Format: `REF-YYYY-NNNN`
- `referral_text` (text, nullable) — Drafted letter text
- `status` (enum: `prepared`, `sent`, `acknowledged`, `action_taken`, `closed`)
- `outcome` (enum: `resolved`, `declined`, `no_response`, nullable)
- `prepared_by` (foreignId `users`, nullable)
- `follow_up_owner_id` (foreignId `users`, nullable)
- `sent_at` (timestamp, nullable)
- `follow_up_at` (timestamp, nullable) — Default `sent_at + referral.follow_up_days` (3 days, Secretary Q12; was 7)
- `timestamps`

### `info_requests`
- `id` (bigint unsigned, PK)
- `report_id` (foreignId `reports`, cascade)
- `requested_by` (foreignId `users`)
- `question` (text)
- `response` (text, nullable)
- `responded_at` (timestamp, nullable)
- `timestamps`

### `resolution_proofs`
- `id` (bigint unsigned, PK)
- `report_id` (foreignId `reports`, cascade)
- `user_id` (foreignId `users`)
- `note` (text, nullable)
- `timestamps`

### `feedback`
- `id` (bigint unsigned, PK)
- `report_id` (foreignId `reports`, cascade, unique)
- `rating` (tinyint unsigned) — 1 to 5 stars
- `comment` (text, nullable)
- `timestamps`

### `report_links`
- `id` (bigint unsigned, PK)
- `concern_id` (foreignId `reports`, cascade) — Child/originating concern
- `primary_concern_id` (foreignId `reports`, cascade) — Target/primary concern
- `relationship_type` (string: `duplicate`, `related`, `supplemental`, `recurring`)
- `status` (string: `suggested`, `confirmed`, `dismissed`)
- `source` (string: `rules`, `ai`, `staff`)
- `score` (decimal 4,3, nullable) — Combined similarity score
- `matched_signals` (json, nullable) — Signals payload (e.g. category_match, distance_meters, landmark_match, ai_reason)
- `decided_by` (foreignId `users`, nullable)
- `decided_at` (timestamp, nullable)
- `reason` (text, nullable)
- `timestamps`
- Unique composite index: `[`concern_id`, `primary_concern_id`, `relationship_type`]`

### `duplicate_suggestions` (Legacy table, backfilled to `report_links`)
- `id` (bigint unsigned, PK)
- `report_id` (foreignId `reports`, cascade)
- `candidate_id` (foreignId `reports`, cascade)
- `score` (float)
- `decision` (enum: `pending`, `merged`, `rejected`, default: `pending`)
- `decided_by` (foreignId `users`, nullable)
- `timestamps`

### `emergency_contacts`
- `id` (bigint unsigned, PK)
- `name` (string)
- `number` (string)
- `type` (string)
- `is_active` (boolean, default: true)
- `sort_order` (integer, default: 0)
- `timestamps`

### `sensitive_places`
- `id` (bigint unsigned, PK)
- `name` (string)
- `type` (string)
- `lat` (decimal 10,7)
- `lng` (decimal 10,7)
- `timestamps`

### `internal_notes`
- `id` (bigint unsigned, PK)
- `report_id` (foreignId `reports`, cascade)
- `user_id` (foreignId `users`, cascade)
- `body` (text)
- `timestamps`

### `audit_logs`
- `id` (bigint unsigned, PK)
- `user_id` (foreignId `users`, nullable)
- `action` (string)
- `model` (string)
- `model_id` (unsigned bigint)
- `old_values` (json, nullable)
- `new_values` (json, nullable)
- `created_at` (timestamp)

---

## 3. Phase 0 Foundation Tables

### `fiscal_years`
- `id` (bigint unsigned, PK)
- `year` (integer, unique)
- `label` (string)
- `starts_on` (date)
- `ends_on` (date)
- `status` (enum: `active`, `inactive`, `closed`, `locked`, default: `inactive`)
- `is_locked` (boolean, default: false)
- `closed_at` (timestamp, nullable)
- `closed_by` (foreignId -> users, nullable)
- `close_note` (text, nullable)
- `timestamps`

### `number_sequences`
- `id` (bigint unsigned, PK)
- `fiscal_year_id` (foreignId -> fiscal_years, cascade)
- `type` (string, indexed) — e.g. `case`, `referral`, `summons`
- `last_number` (integer unsigned, default: 0)
- `timestamps`
- Unique: `['fiscal_year_id', 'type']`

### `positions`
- `id` (bigint unsigned, PK)
- `name` (string)
- `code` (string, unique) — e.g. `punong_barangay`, `barangay_secretary`
- `sort_order` (integer, default: 0)
- `is_signatory_default` (boolean, default: false)
- `is_confirmed` (boolean, default: false)
- `source_question` (string, nullable)
- `timestamps`

### `personnel`
- `id` (bigint unsigned, PK)
- `user_id` (foreignId -> users, nullable)
- `position_id` (foreignId -> positions)
- `full_name` (string)
- `contact_number` (string, nullable)
- `email` (string, nullable)
- `term_start` (date, nullable)
- `term_end` (date, nullable)
- `is_signatory` (boolean, default: false)
- `signature_path` (string, nullable)
- `is_active` (boolean, default: true)
- `notes` (text, nullable)
- `timestamps`

### `signatory_assignments`
- `id` (bigint unsigned, PK)
- `document_type` (string, indexed) — e.g. `summons`, `referral_letter`, `case_endorsement`, `settlement_agreement`
- `role_label` (string) — e.g. `Prepared by`, `Approved by`, `Presided by`
- `position_id` (foreignId -> positions)
- `sort_order` (integer, default: 0)
- `is_confirmed` (boolean, default: false)
- `source_question` (string, nullable)
- `timestamps`

### `permissions` & `permission_user`
- `permissions`:
  - `id` (bigint unsigned, PK)
  - `slug` (string, unique) — e.g. `cases.view`, `settings.manage`
  - `label` (string)
  - `group` (string)
  - `timestamps`
- `permission_user`:
  - `permission_id` (foreignId -> permissions, cascade)
  - `user_id` (foreignId -> users, cascade)
  - PK: `['permission_id', 'user_id']`

### `report_templates` & `generated_reports`
- `report_templates`:
  - `id` (bigint unsigned, PK)
  - `key` (string, unique)
  - `title` (string)
  - `description` (text, nullable)
  - `source` (string) — e.g. `cases`, `referrals`, `reports`
  - `columns` (json)
  - `filters` (json, nullable)
  - `orientation` (enum: `portrait`, `landscape`, default: `portrait`)
  - `signatory_document_type` (string, nullable)
  - `is_active` (boolean, default: true)
  - `is_confirmed` (boolean, default: false)
  - `timestamps`
- `generated_reports`:
  - `id` (bigint unsigned, PK)
  - `report_template_id` (foreignId -> report_templates, cascade)
  - `fiscal_year_id` (foreignId -> fiscal_years, cascade)
  - `title` (string)
  - `format` (enum: `pdf`, `xlsx`, `csv`)
  - `file_path` (string)
  - `parameters` (json, nullable)
  - `generated_by` (foreignId -> users)
  - `timestamps`

### `agency_registrations` & `agency_invitations`
- `agency_registrations`:
  - `id` (bigint unsigned, PK)
  - `user_id` (foreignId -> users, cascade)
  - `office_id` (foreignId -> offices, nullOnDelete, nullable)
  - `agency_name_claimed` (string)
  - `position_title` (string)
  - `contact_number` (string)
  - `id_document_path` (string)
  - `status` (enum: `pending`, `approved`, `rejected`, `suspended`, default: `pending`)
  - `is_office_admin` (boolean, default: false)
  - `reviewed_by` (foreignId -> users, nullable)
  - `reviewed_at` (timestamp, nullable)
  - `decision_note` (text, nullable)
  - `timestamps`
- `agency_invitations`:
  - `id` (bigint unsigned, PK)
  - `office_id` (foreignId -> offices, cascade)
  - `email` (string)
  - `token_hash` (string, unique)
  - `invited_by` (foreignId -> users)
  - `expires_at` (timestamp)
  - `accepted_at` (timestamp, nullable)
  - `timestamps`

### `case_types`
- `id` (bigint unsigned, PK)
- `name` (string)
- `slug` (string, unique)
- `description` (text, nullable)
- `sort_order` (integer, default: 0)
- `is_active` (boolean, default: true)
- `is_confirmed` (boolean, default: false)
- `source_question` (string, nullable)
- `timestamps`

### `parties`
- `id` (bigint unsigned, PK)
- `full_name` (string, indexed)
- `alias` (string, nullable)
- `birth_date` (date, nullable)
- `sex` (enum: `male`, `female`, `other`, nullable)
- `civil_status` (string, nullable)
- `occupation` (string, nullable)
- `contact_number` (string, nullable)
- `email` (string, nullable)
- `address_line` (string, nullable)
- `purok_id` (foreignId -> puroks, nullOnDelete, nullable)
- `home_barangay` (string, default: `Calarian`)
- `home_city` (string, default: `Zamboanga City`)
- `residency_status` (enum: `resident`, `non_resident`, `transient`, `unverified`, default: `unverified`)
- `residency_basis` (string, nullable)
- `residency_verified_by` (foreignId -> users, nullable)
- `residency_verified_at` (timestamp, nullable)
- `id_type` (string, nullable)
- `id_number` (string, nullable)
- `extra` (json, nullable)
- `timestamps`

### `cases` (`BarangayCase`)
- `id` (bigint unsigned, PK)
- `case_number` (string, unique) — Format `{MM}-{SEQ:3}-{YEAR}` ([CONFIRMED, C5]; flagged mismatch: prototype used `CASE-2026-00001` which requires UI/code alignment)
- `fiscal_year_id` (foreignId -> fiscal_years)
- `case_type_id` (foreignId -> case_types)
- `source` (enum: `direct`, `report_escalation`, `resident_intake`, default: `direct`)
- `source_report_id` (foreignId -> reports, nullOnDelete, nullable) — Links converted community report
- `source_intake_id` (foreignId -> complaint_intakes, nullOnDelete, nullable; Planned, [DECIDED, D4])
- `first_meeting_on` (date, nullable; Planned, [PROPOSED, P2] — starts 15-working-day mediation clock)
- `eligibility_checklist` (json, nullable; Planned, [PROPOSED, P1] — staff legal & residency screening)
- `blotter_series` (string, nullable; Planned, [PROPOSED, P4] — physical logbook series)
- `blotter_page` (string, nullable; Planned, [PROPOSED, P4] — physical logbook page)
- `blotter_entry` (string, nullable; Planned, [PROPOSED, P4] — physical logbook entry number)
- `blotter_record_id` (foreignId -> cases, nullOnDelete, nullable; Planned, [DECIDED, D3] — logbook reference)
- `title` (string)
- `narrative` (text)
- `filed_on` (date)
- `incident_date` (date, nullable)
- `incident_location` (string, nullable)
- `purok_id` (foreignId -> puroks, nullOnDelete, nullable)
- `status` (string, indexed, default: `filed`)
- `encoded_by` (foreignId -> users)
- `assigned_to` (foreignId -> users, nullOnDelete, nullable)
- `settled_on` (date, nullable)
- `settlement_terms` (text, nullable)
- `outcome_note` (text, nullable)
- `is_confidential` (boolean, default: false)
- `timestamps`

### `case_parties`
- `id` (bigint unsigned, PK)
- `case_id` (foreignId -> cases, cascade)
- `party_id` (foreignId -> parties, cascade)
- `role` (enum: `complainant`, `respondent`, `witness`, `representative`)
- `residency_at_filing` (string, default: `resident`)
- `representative_name` (string, nullable)
- `notes` (text, nullable)
- `timestamps`
- Unique: `['case_id', 'party_id', 'role']`

### `case_status_logs`
- `id` (bigint unsigned, PK)
- `case_id` (foreignId -> cases, cascade)
- `user_id` (foreignId -> users, nullOnDelete, nullable)
- `from_status` (string, nullable)
- `to_status` (string)
- `note` (text, nullable)
- `created_at` (timestamp)

### `case_notes`
- `id` (bigint unsigned, PK)
- `case_id` (foreignId -> cases, cascade)
- `user_id` (foreignId -> users, cascade)
- `type` (enum: `internal`, `investigation`, `hearing_summary`, default: `internal`)
- `body` (text)
- `timestamps`

### `case_field_configs`
- `id` (bigint unsigned, PK)
- `entity` (enum: `case`, `party`)
- `field_key` (string)
- `label` (string)
- `is_required` (boolean, default: false)
- `is_visible` (boolean, default: true)
- `applies_to` (string, default: `all`)
- `sort_order` (integer, default: 0)
- `is_confirmed` (boolean, default: false)
- `source_question` (string, nullable)
- `timestamps`
- Unique: `['entity', 'field_key']`

### `summons`
- `id` (bigint unsigned, PK)
- `case_id` (foreignId -> cases, cascade)
- `respondent_case_party_id` (foreignId -> case_parties, cascade)
- `sequence_no` (integer unsigned) — 1, 2, 3 ... (no limit; counted for information only [CONFIRMED, C11, Q20])
- `summons_number` (string, unique) — format `SUM-YYYY-NNNN` ([PROPOSED], unconfirmed)
- `stage` (enum: `mediation`, `conciliation`, default: `mediation`; Planned)
- `issued_on` (date)
- `issued_by` (foreignId -> users / Signatory: Punong Barangay [CONFIRMED, C3, Q5])
- `hearing_at` (datetime)
- `venue` (string)
- `served_by_personnel_id` (foreignId -> personnel, nullable) — "Who delivered it" ([CONFIRMED, C11])
- `served_on` (date, nullable)
- `service_result` (enum: `pending`, `received`, `refused`, `not_found`, `other`, default: `pending`) — `received`, `refused`, `not_found` confirmed per Secretary C11; `other` retained as "not in Secretary's list"
- `attendance` (enum: `pending`, `appeared`, `failed_to_appear`, default: `pending`)
- `remarks` (text, nullable)
- `voided_at` (timestamp, nullable)
- `void_note` (text, nullable)
- `override_note` (text, nullable)
- `timestamps`

### `hearings`
- `id` (bigint unsigned, PK)
- `case_id` (foreignId -> cases, cascade)
- `summons_id` (foreignId -> summons, nullOnDelete, nullable)
- `scheduled_at` (datetime)
- `venue` (string)
- `presided_by_personnel_id` (foreignId -> personnel, nullable) — Punong Barangay for mediation, Pangkat Chairman for conciliation
- `presiding_officer_role` (enum: `punong_barangay`, `pangkat_chair`, `lupon_member`, default: `punong_barangay`; Planned)
- `status` (enum: `scheduled`, `in_progress`, `concluded`, `rescheduled`, `cancelled`, default: `scheduled`)
- `outcome_note` (text, nullable) — Minutes of the proceedings
- `counterclaim_barred_note` (text, nullable; Planned, [PROPOSED, P3] — records loss of connected counterclaim upon unexcused respondent absence)
- `timestamps`

### `escalation_destinations`
- `id` (bigint unsigned, PK)
- `name` (string)
- `description` (text, nullable)
- `contact_person` (string, nullable)
- `contact_email` (string, nullable)
- `contact_phone` (string, nullable)
- `address` (text, nullable)
- `sort_order` (integer, default: 0)
- `is_active` (boolean, default: true)
- `is_confirmed` (boolean, default: false)
- `source_question` (string, nullable)
- `timestamps`

### `case_escalations`
- `id` (bigint unsigned, PK)
- `case_id` (foreignId -> cases, cascade)
- `escalation_destination_id` (foreignId -> escalation_destinations)
- `escalated_by` (foreignId -> users)
- `decided_by_personnel_id` (foreignId -> personnel, nullable)
- `reason` (text)
- `override_note` (text, nullable)
- `summons_count_at_time` (integer unsigned, default: 0)
- `referral_id` (foreignId -> referrals, nullOnDelete, nullable)
- `escalated_at` (timestamp)
- `timestamps`

### Fiscal Year Binding on Reports & Referrals
- `reports.fiscal_year_id` (foreignId -> fiscal_years, nullable)
- `referrals.fiscal_year_id` (foreignId -> fiscal_years, nullable)

### Placeholder Configuration Pattern
All baseline configurable records (`settings`, `positions`, `signatory_assignments`, `case_types`, `case_field_configs`, `escalation_destinations`, `report_templates`) include:
- `is_confirmed` (boolean, default: false)
- `source_question` (string, nullable)
This enables the 5-step interactive setup wizard (`/setup`) to audit, highlight, and confirm municipality-specific configurations.

---

## 4. JSON Field Schemas

### `categories.question_schema`
```json
[
  {
    "key": "water_depth",
    "label": "Estimated water depth",
    "type": "select",
    "options": ["Ankle-deep", "Knee-deep", "Waist-deep", "Submerged"],
    "required": true
  }
]
```

### `reports.answers`
```json
{
  "water_depth": "Knee-deep"
}
```

### `report_ai_results.key_facts`
```json
[
  "Blocked concrete culvert along main road",
  "Dirty stagnant runoff overflowing onto sidewalk"
]
```

---

## 5. Migrated Revision 2 & Workstream Schema Additions (`dev`)

> [!NOTE]
> All tables and columns listed in Sections 5, 6, and 7 (`complaint_intakes`, `referral_attachments`, `import_batches`, `import_rows`, `report_audios`, `cases.record_type`, `cases.first_meeting_on`, `cases.mediation_started_at`, `cases.eligibility_checklist`, `summons.service_result`, `summons.superseded_at`) **have already been migrated on `dev`** (`2026_11_23_000201` through `2026_12_05_000001`).

Applied across Phase 0.5 and `WS3–WS6` migrations:

| Table | Planned Column / Schema Change | Target Type & Rules | Task Alignment |
| :--- | :--- | :--- | :--- |
| `summons` | `service_result` | `string(20)` (`pending`, `received`, `refused`, `not_found`, `other`) | (planned, Task 7) |
| `cases` | `record_type` | `string(20) default 'complaint'` (`blotter`, `complaint`) | (planned, Task 7) |
| `cases` | `complaint_started_on` | `date, nullable` (start date for mediation clock) | (planned, Task 7) |
| `cases` | `endorsed_to_pangkat_on` | `date, nullable` (start date for conciliation clock) | (planned, Task 7) |
| `cases` | `conciliation_extension_days` | `unsigned tinyint, default 0` (max 15) | (planned, Task 7) |
| `cases` | `pangkat_chairman_personnel_id` | `foreignId personnel, nullable` | (planned, Task 7) |
| `cases` | `settlement_amount` | `decimal(12,2), nullable` | (planned, Task 7) |
| `case_types` | `is_confidential_default` | `boolean, default false` (pre-ticks for BCPC/VAWC) | (planned, Task 7) |
| `case_types` | `uses_kp_timeline` | `boolean, default true` (false for non-KP types) | (planned, Task 7) |
| `case_escalations` | `requested_by_case_party_id` | `foreignId case_parties, nullable` | (planned, Task 7) |
| `case_escalations` | `requested_on` | `date, nullable` | (planned, Task 7) |
| `case_escalations` | `cfa_number` | `string(60), nullable` | (planned, Task 7) |
| `case_escalations` | `signed_by_personnel_id` | `foreignId personnel, nullable` (Pangkat Chairman) | (planned, Task 7) |
| `escalation_destinations` | `office_id` | `foreignId offices, nullable` | (planned, Task 7) |
| `referral_attachments` | `id, referral_id fk cascade, label, path, uploaded_by fk, timestamps` | Private disk file references for referral documents, progress photos, and agency resolution proof photos | Implemented |
| `cases` | `import_batch_id` | `foreignId import_batches, nullable` | (planned, WS6) |
| `import_batches` (new) | `id, user_id, filename, status, mapping json, stats json, timestamps` | Table for legacy import | (planned, WS6) |
| `import_rows` (new) | `id, batch_id, row_number, raw json, mapped json, status, errors json, case_id, timestamps` | Table for row-level import | (planned, WS6) |

Party `age` and `reason_in_barangay` are stored in existing `parties.extra` JSON (no migration required).

---

## 6. Voice Prototype Schema (WS7)

Schema changes for the voice reporting prototype (record and transcribe). Implemented in migration `2026_12_01_700001_create_report_audios_and_add_source_to_reports.php`.

### `report_audios` (New Table)
Stores voice recording files, technical audio metadata, transcription state, and staff verification tracking:

| Column | Type | Attributes / Rules | Purpose |
| :--- | :--- | :--- | :--- |
| `id` | `bigint unsigned` | PK, auto-increment | Primary key. |
| `report_id` | `bigint unsigned` | FK -> `reports.id`, nullable, on delete cascade | Associated report (null while resident is drafting). |
| `token` | `uuid` | Unique, indexed | Cryptographically random UUID token for streaming URL and unattached matching. |
| `origin` | `string(20)` | `resident` or `staff` | Intake channel origin. |
| `disk_path` | `string` | Stored on `private` disk | Path in `storage/app/private/audio/`. |
| `mime` | `string(100)` | e.g. `audio/webm`, `audio/mp4`, `audio/ogg` | Audio container format. |
| `size_bytes` | `unsigned int` | Max limit enforced | Audio file size in bytes. |
| `duration_seconds` | `unsigned smallint` | Max `voice.max_seconds` (default 60) | Recording duration in seconds. |
| `transcript` | `text`, nullable | Machine text, immutable | Verbatim machine transcript text from Gemini; never overwritten. |
| `unverified_draft` | `boolean`, default `false` | Flag | True if transcript is unverified and cannot be used as primary report description. |
| `transcript_language` | `string(20)`, nullable | e.g. `en`, `fil`, `ceb`, `cbk` | Language detected by transcription model. |
| `transcript_status` | `string(30)` | `pending`, `done`, `needs_verification`, `failed`, `mock` | Current transcription pipeline state. |
| `extracted_data` | `json`, nullable | Non-contact extraction | Persists non-contact candidate fields (`description`, `category`, `purok`, `landmark`, `emergency`) for unattached audio. |
| `ai_description` | `text`, nullable | Original AI description | Stores verbatim AI problem statement to compute "Edited by resident" marker. |
| `provenance` | `json`, nullable | Audit mapping | Stores submit-time tracking JSON: `{field_name: {filled: bool, edited: bool}}`. Never stores contact values. |
| `error` | `text`, nullable | Nullable | Error or timeout message if status is `failed`. |
| `transcribed_at` | `timestamp`, nullable | Nullable | Timestamp when AI transcription completed. |
| `verified_by` | `bigint unsigned`, nullable | FK -> `users.id`, nullable | Staff user who verified the uncertain audio. |
| `verified_at` | `timestamp`, nullable | Nullable | Timestamp when staff verified the audio. |
| `uploaded_by` | `bigint unsigned`, nullable | FK -> `users.id`, nullable | Staff user if logged via phone form; null for residents. |
| `expires_at` | `timestamp`, nullable | Indexed | Retention expiry timestamp based on `voice.audio_retention_days` or 24h for unattached. |
| `timestamps` | `timestamp` | `created_at`, `updated_at` | Standard Eloquent timestamps. |

### `reports.source` and `reports.consent_recorded_by` (Column Additions)
- Added to `reports` table:
  - Column: `source`
  - Type: `string(20)`, default `'web'`
  - Allowed values: `'web'` (resident typed web submission), `'voice'` (resident voice recording), `'phone_log'` (staff hotline phone intake).
  - Column: `consent_recorded_by` (migration `2026_12_02_800001_add_consent_recorded_by_to_reports_table.php`)
  - Type: `foreignId('users')`, nullable, on delete null
  - Purpose: Tracks the authorized staff user ID who certified caller verbal consent during hotline phone intake.

### Voice Settings Keys (`settings` table placeholders)
- `voice.enabled` (boolean, default `true`): Master switch for voice intake endpoints.
- `voice.max_seconds` (integer, default `120`): Max duration in seconds.
- `voice.audio_retention_days` (integer, default `90`): Retention period in days (counted from report closure for attached audio; 24h for unattached audio).
- `voice.demo_sample_enabled` (boolean, default `false`): UI button for demo sample audio.
- `voice.extract_contact_from_audio` (boolean, default `true`): Staff channel setting to extract spoken caller contact.
- `voice.resident_extract_contact` (boolean, default `false`): Resident channel setting to extract caller contact (default false).
- `voice.resident_recording_enabled` (boolean, default `true`): Toggles recorder on resident report form.
- `voice.daily_analyze_limit` (integer, default `100`): Max AI voice analyses per day before fallback to manual entry.

---

## 7. Complaint Intake Schema (`dev` Baseline) & `TR5` Three-Record Reconciliation Note

### Complaint AI review

The additive `2026_12_11_000003_add_complaint_ai_review_metadata.php` migration adds three nullable JSON columns. Existing rows retain their values.

| Column | Content |
| --- | --- |
| `ai_analysis_metadata` | Model, analysis ID, narrative fingerprint, request and completion timestamps, failure notice, and in-flight expiry. |
| `original_particulars` | Available pre-edit evidence for the five comparison fields, captured on the first particulars save. The raw submitted narrative and relief columns remain preserved separately. |
| `ai_review_decisions` | Latest saved source, responsible staff user, timestamp, and applicable analysis ID per field. Historical actions and saves are in `audit_logs`. |

`ai_suggestions`, `ai_status`, `ai_confidence`, and `detected_language` hold advisory results. Gemini only writes these analysis fields and metadata. Older records with prior AI-populated fields retain those values. A previously lost original cannot be recovered from this migration.

> [!IMPORTANT]
> **Migrated Baseline vs. Master Specification (`TR5.1 [AUDIT FIRST]`)**:
> - `complaint_intakes` (`2026_12_01_300002_create_complaint_intakes_table.php` and `2026_12_05_000001_add_ai_and_narrative_fields_to_complaint_intakes_table.php`) is **already migrated on `dev`**.
> - However, the current schema reflects the legacy WS3 model where Blotter entries and Barangay Cases share `cases` (`record_type = 'blotter' | 'complaint'`) and `complaint_intakes.case_id` links directly to `cases` upon `"Docket this"`.
> - Under [**`docs/BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md`**](BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md) (`Part 2-B` & `TR5`), **Blotter Entry**, **Complaint**, and **Barangay Case** must be represented as **three distinct official records** with explicit linkage and separate lifecycles. Any schema additions or refactoring for `TR5` must wait until **`TR5.1 [AUDIT FIRST]`** is completed and approved.

### `complaint_intakes` (New Table, Planned, WS3 Prefix `2026_12_01_30NNNN_`)
Stores citizen-initiated dispute complaint requests prior to staff review and official docketing:

| Column | Type | Attributes / Rules | Purpose |
| :--- | :--- | :--- | :--- |
| `id` | `bigint unsigned` | PK, auto-increment | Primary key. |
| `complainant_name` | `string(255)` | Required | Complainant full legal name ([CONFIRMED, C8]). |
| `complainant_alias` | `string(100)` | Nullable | Complainant alias / nickname. |
| `complainant_age` | `unsigned smallint` | Nullable | Complainant age or birth date ([CONFIRMED, C8]). |
| `complainant_contact` | `string(50)` | Required | Complainant phone number / email. |
| `complainant_address` | `text` | Required | Complete residential address. |
| `complainant_residency_claim` | `string(50)` | Default `'resident'` | Self-reported residency status (`resident`, `non_resident`, `transient`). |
| `respondent_name` | `string(255)` | Required | Respondent full name (free text, unlinked). |
| `respondent_alias` | `string(100)` | Nullable | Respondent alias if known. |
| `respondent_address` | `text` | Required | Respondent complete address (for summons delivery). |
| `respondent_contact` | `string(50)` | Nullable | Respondent contact details if known. |
| `what_happened` | `text` | Required | 5Ws narrative: What occurred. |
| `who_involved` | `text` | Required | 5Ws narrative: Persons involved. |
| `when_happened` | `datetime` | Required | 5Ws narrative: Date and time of incident. |
| `where_happened` | `text` | Required | 5Ws narrative: Location / nearest landmark. |
| `why_how_happened` | `text` | Required | 5Ws narrative: Circumstances / cause. |
| `rights_violated` | `text` | Required | Specific statement of rights violated / damages suffered. |
| `relief_requested` | `text` | Required | Remedies or settlement terms sought by complainant. |
| `case_type_suggestion` | `string(100)` | Nullable | Resident-selected dispute category. |
| `confidentiality_screen_passed` | `boolean` | Default `true` | Legacy schema flag (defaults `true`; no upfront VAWC/911 screening gate). |
| `consent_at` | `timestamp` | Required | Explicit RA 10173 data privacy consent timestamp (never auto-ticked). |
| `status` | `string(30)` | Default `'pending'` | Intake status: `pending`, `docketed`, `redirected`, `rejected`. |
| `reviewed_by` | `bigint unsigned` | FK -> `users.id`, nullable | Staff user who reviewed the submission. |
| `reviewed_at` | `timestamp` | Nullable | Timestamp when staff reviewed/docketed. |
| `outcome_reason` | `text` | Nullable | Mandatory explanation when intake is rejected or redirected. |
| `case_id` | `bigint unsigned` | FK -> `cases.id`, nullable, nullOnDelete | Resulting case record once "Docket this" is executed. |
| `submitted_at` | `timestamp` | Required | Submission timestamp. |
| `timestamps` | `timestamp` | Standard | Created at, updated at. |

> [!NOTE]
> **PII & Respondent Isolation Rule**: Respondent details submitted by the resident are stored strictly as unverified free text in `complaint_intakes`. They are **never** auto-created in the canonical `parties` or `case_parties` tables until authorized staff verify and confirm them during the "Docket this" step.

### Existing and Historical Schema Notes on `reports` (Guest & Anonymous Reporting, D7, P11)
- `reports.is_anonymous`: Existing boolean column; enforced to drop/hide reporter name, phone, and email on submit.
- Resident access fields are deployed by `2026_12_07_000001_add_resident_access_credentials_to_reports_table.php`. New web submissions receive a random private key; historical rows remain null and require verified staff-assisted reissue. The public `tracking_code` remains unchanged as a staff reference and is not an authorization credential.
- **Privacy Rule**: Rate limiting uses transient ephemeral cache keys; IP addresses and hardware device identifiers are **never** stored in the database.

### Planned Settings Keys (`settings` table)
- `reminders.settlement_compliance` (boolean, default `false`): Optional reminder when settlement terms mature.
- `reminders.pangkat_convening` (boolean, default `false`): Optional reminder 3 days after Pangkat constitution.
- `reminders.kp_accomplishment_yearly` (boolean, default `false`): Optional reminder for annual KP report.
- `cases.pangkat_convening_days` (integer, default `3`): Statutory limit to convene Pangkat.

### Entity Relationship & Conversion Bridge (Text ERD)
```text
[Citizen] 
    │
    ├── (Community Problem) ──> [reports] (Canonical 12 Statuses)
    │                                │
    │                                ├── [Report-to-Case Conversion Bridge (cases.create)]
    │                                │       │
    └── (Dispute Complaint) ──> [complaint_intakes] (Status: pending)
                                     │
                                     ├── ["Docket this" Staff Action]
                                     ▼
                                 [cases] (Canonical 8 Statuses)
                                     ├── (hasOne logbook reference) ──> [blotter entry] (record_type='blotter')
                                     ├── (hasMany) ───────────────────> [case_parties] ──> [parties]
                                     ├── (hasMany) ───────────────────> [summons]
                                     └── (hasMany) ───────────────────> [hearings]
```

### Internal assignment history

`report_assignment_history` stores one row per tracked assignment. A unique nullable `active_report_id` identifies the current row. The row stores the assignee, known dispatch and acknowledgement actors and times, first progress and resolution proposal times, and the end time and reason. Backfill reads existing report and timeline evidence and leaves unknown dates unset.

`resolution_proofs.no_photo_reason` records the assignee’s explanation when a proposal has no proof photos. Existing proposals retain a null value.

---

## 3. Relationships, Duplicate Linking, Claims & Shared Referrals

### `report_links` (Community Concerns Duplicate & Related Links)
Added by `2026_12_11_000001_create_report_links_and_category_sensitivity.php`.
- `id` (bigint unsigned, PK)
- `report_id` (foreignId `reports`, cascade delete) — child / linked concern
- `primary_report_id` (foreignId `reports`, cascade delete) — primary concern
- `relationship_type` (string(32): `duplicate`, `related`, `supplemental`, `recurring`)
- `status` (string(32): `suggested`, `confirmed`, `dismissed`)
- `source` (string(32): `rules`, `ai`, `staff`)
- `score` (decimal(5,3), nullable) — composite similarity score
- `matched_signals` (json, nullable) — explanations (category, distance, semantic similarity)
- `decided_by` (foreignId `users`, nullable, nullOnDelete)
- `decided_at` (timestamp, nullable)
- `reason` (text, nullable) — staff justification
- `unique(['report_id', 'relationship_type'])` where type is duplicate; unique composite `['report_id', 'primary_report_id', 'relationship_type']`.

### `categories.is_sensitive`
Boolean flag indicating VAWC, child protection, or confidential incidents. Detection skips duplicate suggestions for sensitive categories and emergency reports.

### `record_links` (Formal Complaints, Blotter & Case Relationships)
Added by `2026_12_11_000002_create_record_links_claims_and_shared_referrals.php`.
Polymorphic links across formal records (`ComplaintIntake`, `Blotter`, `BarangayCase`).
- `id` (bigint unsigned, PK)
- `source_type` (string) — Eloquent class (e.g. `App\Models\ComplaintIntake`)
- `source_id` (unsignedBigInteger)
- `target_type` (string)
- `target_id` (unsignedBigInteger)
- `primary_id` (unsignedBigInteger, nullable) — canonical primary record ID
- `relationship_type` (string(32): `duplicate`, `cross_complaint`, `related`, `supplemental`, `recurring`)
- `status` (string(32): `suggested`, `confirmed`, `dismissed`)
- `source` (string(32): `rules`, `ai`, `staff`)
- `score` (decimal(5,3), nullable)
- `matched_signals` (json, nullable)
- `decided_by` (foreignId `users`, nullable, nullOnDelete)
- `decided_at` (timestamp, nullable)
- `reason` (text, nullable)
- Unique composite: `['source_type', 'source_id', 'target_type', 'target_id', 'relationship_type']`.

### `case_claims` (Consolidated Claims & Counterclaims under Cases)
Added by `2026_12_11_000002_create_record_links_claims_and_shared_referrals.php`.
Allows a Barangay Case (`BC-…`) to consolidate multiple claims (primary claim and counterclaims) without altering legacy party structures.
- `id` (bigint unsigned, PK)
- `case_id` (foreignId `cases`, cascade delete)
- `source_complaint_id` (foreignId `complaint_intakes`, nullable, nullOnDelete)
- `claim_type` (string(32): `primary`, `counterclaim`)
- `complainant_name`, `complainant_contact`, `complainant_address` (strings)
- `respondent_name`, `respondent_contact`, `respondent_address` (strings)
- `allegations` (text)
- `relief_requested` (text, nullable)
- `evidence` (json, nullable)
- `kp_eligible` (boolean, default true)
- `kp_ineligibility_reason` (text, nullable)
- `status` (string(32): `admitted`, `barred`, `withdrawn`, `settled`)
- `certificate_to_bar_counterclaim_issued_at` (timestamp, nullable)
- `certificate_to_bar_counterclaim_issued_by` (foreignId `users`, nullable, nullOnDelete)

### `referrals` (Polymorphic Shared Referrals Extension)
Updated by `2026_12_11_000002_create_record_links_claims_and_shared_referrals.php`.
Enables external agency referrals across Reports, Complaints, Blotter entries, and Cases.
- Added polymorphic columns: `referralable_type` (string, nullable), `referralable_id` (unsignedBigInteger, nullable)
- Added structured tracking columns:
  - `reason_category` (string(64), nullable)
  - `method` (string(32), nullable: `system`, `letter`, `phone`, `email`, `in_person`)
  - `contact_person` (string, nullable)
  - `information_shared` (json, nullable)
  - `resident_informed` (boolean, default false)
  - `resident_informed_how` (string, nullable)
  - `created_by` (foreignId `users`, nullable, nullOnDelete)

### `complaint_intakes.supplements`
JSON column added to `complaint_intakes` to store append-only supplemental information entries (text notes and attached files with timestamps and authoring staff metadata) without modifying the original sworn incident narrative.
