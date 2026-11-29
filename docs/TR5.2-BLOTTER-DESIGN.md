# TR5.2 — Blotter Management Design (PROPOSAL — awaiting approval)

Status: Design only. No implementation, schema, or migration. Pending user approval before TR5.3.

## 1. Goal
Define an official incident-recording workflow (Blotter Entry) independent of complaint acceptance and KP proceedings, per Master Spec Flow B1.

## 2. Recommended approach: distinct BlotterEntry entity
Rationale (from TR5.1): the current 2-in-1 `cases` model conflates blotter and complaint into one table, which breaks the spec's requirement that each record has its own ID, status, permissions, and audit trail. Recommend creating a separate `blotter_entries` table/model, while retaining `BarangayCase` for formal KP proceedings. Existing `cases` with `record_type='blotter'` can be migrated later (TR5.3) with a data migration.

## 3. Proposed BlotterEntry data model (design, not migration)

| Field | Type | Notes |
|---|---|---|
| id | PK | |
| blotter_number | string unique | via NumberingService 'blotter' format |
| fiscal_year_id | FK | for numbering scope |
| source | enum | walk_in, concern_handoff, referral, other |
| source_report_id | FK reports nullable | link to originating concern |
| incident_datetime | datetime nullable | when incident happened (if known) |
| reported_datetime | datetime | when recorded (default now) |
| reporting_person | string | name of reporter (may be anonymous/unknown) |
| persons_involved | text/json | known/unknown persons |
| description | text | incident narrative |
| incident_location | text | |
| purok_id | FK nullable | |
| receiving_officer_id | FK users | who recorded it |
| recording_officer_id | FK users | authorized blotter personnel |
| status | enum | recorded, supplemented, closed (append-only; no mediation) |
| attachments | json | supporting docs |
| created_at/updated_at | | |

## 4. Numbering
Reuse `NumberingService` with key 'blotter' and existing format setting `numbering.blotter.format`. Concurrency-safe allocation already implemented. Preview via `NumberingController`.

## 5. Statuses (minimal, append-only)
- `recorded` (initial)
- `supplemented` (when a permitted supplement is added)
- `closed` (administrative close; original entry preserved)

No mediation/hearing workflow inside blotter.

## 6. Permissions
- `blotter.view` — list/view/search
- `blotter.create` — create entry (receiving/blotter personnel)
- `blotter.supplement` — append supplements/actions
- Reuse `reports.view` for concern handoff context.

## 7. UI expectations (per spec)
- Blotter queue/list: search, date filters, number, incident type, location, recording officer, related-record indicator.
- Create form: incident date/time and report date/time separate; reporter and persons involved; description; location; receiving officer; supporting documents.
- Detail page: immutable original entry, permitted supplements/actions, attachments, related-record panel, audit history.
- Clear "reported" vs "verified" facts distinction.
- No mediation/hearing controls.

## 8. Related records
- Optional link to originating concern (source_report_id).
- Optional link to complaint(s) (via relationship table, TR5.8).
- Optional link to case (via complaint or explicit).

## 9. Append-only correction/supplement rules
- Original entry never overwritten.
- Supplements recorded as separate entries with actor, timestamp, reason.
- Corrections create a new supplement referencing the original; audit log captures old/new.

## 10. Concern handoff
- "Refer for blotter recording" in TR3/Flow S4 records intent only; authorized blotter personnel create the actual BlotterEntry from the handoff, preserving source link. No auto-creation.

## 11. Direct office/walk-in intake
- Authorized personnel can create a BlotterEntry without a resident report (source=walk_in).

## 12. Open questions for barangay confirmation
- Required vs optional fields.
- Whether blotter number format differs from current setting.
- Whether one blotter may link to multiple complaints/cases.
- Retention period for blotter records.
- Who is authorized to close/supplement.

## 13. Acceptance criteria (design)
- Design approved; no implementation or schema assumptions before TR5.1 findings (done) and this design approval.

## Stop point
Awaiting user approval before TR5.3 implementation.