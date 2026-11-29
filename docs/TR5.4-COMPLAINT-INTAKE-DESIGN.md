# TR5.4 — Formal Complaint Intake Design (PROPOSAL — awaiting approval)

## 1. Goal
Define how a formal request for barangay action is received, reviewed, assessed, and either accepted for the applicable process or otherwise concluded (Master Spec Flow B2).

## 2. Recommended approach
Introduce a distinct `complaints` table (separate from `complaint_intakes` online pending requests and from `cases`). `complaint_intakes` remains the resident-facing online submission; an authorized intake officer converts/links it into an official `Complaint` record after review. Direct office/walk-in complaints create a `Complaint` directly.

## 3. Proposed Complaint data model (design)

| Field | Type | Notes |
|---|---|---|
| id | PK | |
| complaint_number | string unique | NumberingService 'complaint' (new key) |
| fiscal_year_id | FK | |
| source | enum | online_intake, walk_in, concern_handoff, referral |
| source_report_id | FK reports nullable | |
| complaint_intake_id | FK complaint_intakes nullable | |
| blotter_entry_id | FK blotter_entries nullable | optional link |
| complainant_party_id | FK parties nullable | verified party |
| respondent_party_id | FK parties nullable | verified party |
| nature | string | |
| narrative | text | |
| incident_datetime | datetime nullable | |
| incident_location | text nullable | |
| purok_id | FK nullable | |
| intake_status | enum | draft, under_assessment, accepted, referred, returned_for_correction, withdrawn, concluded |
| acceptance_decision | enum nullable | accepted, not_accepted, referred, withdrawn |
| acceptance_reason | text nullable | |
| assessment_notes | text nullable | |
| assigned_intake_officer_id | FK users nullable | |
| reviewed_by | FK users nullable | |
| reviewed_at | timestamp nullable | |
| endorsed_by | FK users nullable | |
| endorsed_at | timestamp nullable | |
| case_id | FK cases nullable | set only after endorsement creates case |
| is_confidential | bool | |
| created_at/updated_at | | |

## 4. Statuses
draft → under_assessment → (accepted | referred | returned_for_correction | withdrawn | concluded)
Only `accepted` complaints may be endorsed to create a Barangay Case.

## 5. Permissions
- `complaint.view`
- `complaint.intake` (receive/review)
- `complaint.accept` (acceptance decision)
- `complaint.endorse` (endorse for case creation)
Reuse existing `cases.view/create` until dedicated permissions added in TR6.

## 6. UI expectations
- Complaint intake queue: status, received date, source, complainant, respondent, assigned officer, missing-info indicator, related-record links.
- Detail workspace: source documents, party details, assessment checklist, staff-only notes, decision/reason, history.
- Explicit separation of draft/incomplete, under assessment, accepted, referred, returned, withdrawn, concluded.
- Acceptance/endorsement controls restricted to authorized roles with reasons.
- AI suggestions labeled advisory, never legal findings.

## 7. System expectations
- Explicit state transitions and authorization.
- Record who assessed/accepted/referred and when, with reasons.
- Separate complaint number and case number.
- Do not silently copy unverified data into official party records; show review/confirmation.
- Preserve links to optional blotter and originating concern.
- Prevent duplicate case creation from repeated endorsement (idempotency).

## 8. Policy gate
Exact KP eligibility, venue, subject-matter exclusions, required forms, service/notice steps, deadlines, authorized signatories must be confirmed with barangay/legal guidance before hard validation. System provides configurable prompts/checklists only.

## 9. Related records
- Optional link to blotter entry (blotter_entry_id).
- Optional link to originating concern (source_report_id).
- Link to case after endorsement (case_id).

## 10. Open questions
- Whether complaint must link to a blotter.
- Whether online intake auto-creates a draft Complaint or stays as ComplaintIntake.
- Retention and confidentiality rules.

## 11. Acceptance criteria (design)
Design approved; no implementation/schema before TR5.1 audit (done) and this design approval.

## Stop point
Awaiting approval before TR5.5 implementation.