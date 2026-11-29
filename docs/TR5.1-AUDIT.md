# TR5.1 — Existing Complaint, Blotter, and BarangayCase Audit (READ-ONLY)

Date: 2026-11-29
Scope: Read-only audit of existing Complaint/Blotter/BarangayCase implementation vs. Master Spec TR5.
No schema, migration, seeder, or workflow changes made.

## 1. Feature Inventory

| Area | Exists / Partial / Missing / Duplicate | Notes |
|---|---|---|
| BarangayCase model | Exists | `app/Models/BarangayCase.php` — `case_number`, `record_type` (blotter/complaint), status, parties, hearings, summons, notes, eligibility, first meeting, escalation, status logs. |
| ComplaintIntake model | Partial | `app/Models/ComplaintIntake.php` — online intake only; AI suggestions, provenance, review/outcome, links to `case_id`. No full complaint lifecycle. |
| Blotter entity | Missing (as distinct record) | Blotter is a `record_type` value on `cases` table, not a separate entity. `BlotterEntry` model does not exist. |
| Party directory | Exists | `Party`, `CaseParty`, residency verification, duplicate checks, merge. |
| Hearings/Summons | Exists | `Hearing`, `Summons` with service/attendance/voiding. |
| Case types | Exists | `CaseType` with is_confirmed flag. |
| Numbering | Exists | `NumberingService` — blotter + case formats, concurrency-safe allocation. |
| Convert from report | Exists | `CaseController@convertFromReport` redirects to case create with `source_report_id`. |
| Case intake (walk-in/online) | Partial | `CaseIntakeController` — show, reject, retry-AI, docket. Dockets directly to `filed`. |
| Complaint intake (resident) | Exists | `/complaint` intake + `/complaint/received`, pending intake tab. |
| Printables | Exists | Certified Blotter Extract, case print, signatory resolver. |
| Legacy import | Exists | `LegacyImportService` maps blotter/complaint record_type. |
| Concern → formal record handoff | Partial | `convertFromReport` exists but is a redirect; no explicit handoff intent record. |
| Cross-record links | Partial | `source_report_id` on cases; `case_id` on complaint_intakes; `referral_id` on case_escalations. No generic relationship table. |
| Blotter-only workflow | Partial | Represented as `record_type='blotter'` on cases; no distinct blotter lifecycle/permissions. |

## 2. Entity Relationship Diagram (actual schema)

```
fiscal_years 1--* cases
case_types 1--* cases (nullable)
reports 1--0..1 cases (source_report_id)
cases 1--* case_parties *--1 parties
cases 1--* case_status_logs
cases 1--* case_notes
cases 1--* summons 1--* hearings
cases 1--* case_escalations *--1 escalation_destinations
complaint_intakes 0..1--1 cases (case_id)
parties 0..1--* parties (merged_into)
```

No `blotter_entries` table. No `complaints` table (only `complaint_intakes`).

## 3. Current Lifecycle

- Walk-in/online complaint → `ComplaintIntake` (status pending) → staff reviews → `CaseIntakeController@docket` creates `BarangayCase` directly at `filed` with `record_type` = complaint/blotter.
- Report conversion: `convertFromReport` → redirect to `admin.cases.create?source_report_id={id}` → manual case creation.
- No separate intake/acceptance/endorsement gates before case creation.
- Case proceeds: filed → mediation → Pangkat (conditional) → conciliation → outcome → disposition.

## 4. Permission Matrix (actual)

| Permission | Used for |
|---|---|
| cases.view | list/show/export intakes |
| cases.create | create/store/convert-to-case |
| cases.edit | edit/update/status/assign/notes/eligibility/first-meeting/intake reject/docket |
| settings.manage | case-types CRUD |
| reports.view | report context |
| reports.assign | assignment |

No distinct blotter-personnel or complaint-intake-personnel roles beyond `cases.*`.

## 5. Reuse / Extension / New-Build Recommendation

- Reuse `BarangayCase` as the formal case file (already has proceedings, summons, hearings, parties, status logs).
- Reuse `Party`/`CaseParty` directory and residency verification.
- Reuse `NumberingService` for case (and blotter) numbers.
- Reuse `CaseType`, `CaseFieldConfig`, `EscalationDestination`.
- Extend `ComplaintIntake` into a full Complaint record OR create a `complaints` table; decision needed in TR5.4 design.
- Create distinct `BlotterEntry` entity (or keep as record_type) — design decision in TR5.2.
- Add explicit cross-record relationship/link table (TR5.8).
- Add intake/acceptance/endorsement gates before case creation (TR5.5/TR5.7).

## 6. Data Migration Risks

- Existing `cases` with `record_type='blotter'` would need migration to a distinct BlotterEntry if new entity is created.
- `complaint_intakes.case_id` nullable link; many intakes may have no case yet.
- `source_report_id` nullable; concern-to-case links are loose.
- Legacy import creates `BarangayCase` directly; reconciliation with new 3-record model needed.
- Numbering formats are configurable; changing formats could collide with historical numbers.

## 7. Test Gaps

- No tests for blotter-only incident as distinct record.
- No tests for complaint without blotter.
- No tests for accepted-complaint → case conversion with duplicate prevention.
- No tests for direct office/walk-in intake as complaint.
- No tests for concern endorsed to blotter/complaint (intent vs. creation).
- No tests for permission separation (blotter vs. complaint vs. Lupon roles).
- No tests for document privacy/history/numbering/closure preservation in new model.
- Existing tests: `StaffCaseManagementTest`, `StaffCaseIntakeDocketingTest`, `CaseActions/*`, `Imports/LegacyImportTest`.

## 8. Legal / Procedural Questions (CONFIRM WITH BARANGAY)

- Is a blotter mandatory before a complaint under approved barangay procedure?
- Exact KP eligibility, venue, subject-matter exclusions (LGC §§408–410).
- Required forms, service/notice steps, deadlines, authorized signatories.
- Is Pangkat always required or conditional?
- Can a complaint be accepted without a blotter?
- Closure/disposition rules and outcomes.
- Retention periods for blotter/complaint/case records.
- Who is authorized to create/accept/endorse each record type.

## 9. Conclusion

TR5.1 audit complete. The existing implementation is a 2-in-1 `cases` model (blotter vs complaint via `record_type`) plus `complaint_intakes` for pending online requests. It does NOT yet implement the three distinct records (Blotter Entry, Complaint, Barangay Case) with separate IDs/statuses/permissions as required by the Master Spec. Design decisions (reuse vs. new entities, intake/acceptance gates, cross-record links) are needed in TR5.2/TR5.4/TR5.6 before implementation.

**Next step:** TR5.2 Blotter Management Design (requires approval of this audit).
No code changes made.