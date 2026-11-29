# TR8.1 Metric Dictionary and Dashboard Sketch — Draft

> **Status: PROVISIONAL — NOT FULLY APPROVED.** This is a working design for review, not an approved barangay policy or TR8 completion report. The user approved the dashboard accuracy fixes and later directed implementation of the stable-source TR8 reporting scope. That direction does not settle unresolved TR3–TR7 source/status definitions, access decisions, official reporting formulas, or Barangay approvals.
>
> **Owner:** Member 4  
> **Prepared:** 2026-11-29  
> **Authority:** [Master Specification, TR8.1–TR8.8](./BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md#tr8--monitoring-and-reports)

## 1. Purpose and scope

TR8.1 requires a metric dictionary, sample calculations, and a dashboard wireframe before final metric approval. This draft proposes definitions for the TR8 dashboard and report families. An interim subset using existing source fields is implemented; measures that depend on TR3–TR7 record/status agreements, access decisions, or Barangay confirmation remain provisional and must not be presented as approved policy.

The current dashboard and Reports Center are existing baselines, not proof that TR8 is complete. This draft is based on the code and documentation inspected on the Member 4 branch created from `dev` at `a687209`.

## 2. Shared counting and date rules (proposed)

1. **Name the unit in every metric.** Use concerns, blotter entries, complaints, cases, referrals, people, or actions as appropriate. Never add unlike records into one total called "reports" or "concerns."
2. **Concern identity:** one `reports.id` is one submitted concern record. Submission volume counts submissions, including a record later merged as a duplicate. Current unique/canonical concern totals exclude records whose current status is `merged`; report merged volume separately. Reopening does not create another concern.
3. **Referral identity:** one referral row is one referral. Report both referral count and distinct parent-concern count when useful. Multiple referrals for one concern do not make multiple concerns.
4. **Snapshot versus period:** operational queue/status cards describe the current snapshot and show an "as of" timestamp. Trend and event metrics use their named event date in the selected range. Do not silently apply a submission-date filter to a resolution-date or incident-date metric.
5. **Date boundary:** `Asia/Manila` is the current application timezone default. Inclusive local start/end-day semantics are proposed, but the current reports use database `whereDate` comparisons; storage conversion and timezone-boundary behavior have not been independently verified.
6. **Missing values:** keep missing category, location, status, date, and source values visible as `Unclassified`, `Unknown/Unverified`, or `Not recorded`; do not drop them or guess a value.
7. **Privacy:** proposed dashboards are for authorized internal users only. Do not include reporter/party names, contact details, exact sensitive locations, internal notes, or restricted audit details in aggregate views. Drill-down and exports must enforce record-level permissions. Final role visibility and any small-cell suppression rule require approval.
8. **Reconciliation:** every total must be traceable to its source record set, selected date basis, status map, filters, and generated timestamp.

## 3. Provisional metric dictionary

### 3.1 TR8.2 — Concern dashboard and operational statistics

All rows below use `reports` as the candidate source. Unless a row says otherwise, the unit is **distinct concern records** and the metric is internal-only pending role-visibility approval.

| Metric | Proposed definition and source | Date basis / filters | Status and caveat |
|---|---|---|---|
| Submissions received | Count `reports.id` created in range. Includes submissions later merged; this measures intake volume, not unique current concerns. | `reports.created_at`; date range and applicable category/location filters. | Provisional. |
| Current canonical concerns | Count records not currently in `merged` status. This is a current unique-concern snapshot, not an intake count. | Current snapshot; optional scope filters must be labeled as such. | Confirm canonical merge rule with TR3 owner. |
| Current status distribution | Count canonical concern records by each canonical current status, shown separately rather than silently combining statuses. | Current snapshot; show "as of" time. | Requires stable status definitions from TR3–TR4. |
| Awaiting review | Count concerns with status `submitted` or `under_review`. | Current snapshot. | Matches the current dashboard query; verify against the TR3 queue contract. |
| Routed / work in progress | Show separate counts for `routed` and `in_progress`; do not label assignment alone as accepted work. | Current snapshot, optionally grouped by office/assignee. | Assignment-versus-acceptance rules must stay aligned with TR4. |
| Needs attention (unique concerns) | Count the union of concerns meeting the existing overdue rule or existing high/critical-in-actionable-status rule. Count a concern once if it meets both; show each component count beside the total. | Current snapshot, using one shared "as of" time. | The existing total adds overlapping groups and can double-count; preserve the component definitions pending status-owner review. |
| Awaiting resident | Show `needs_info` and `awaiting_confirmation` as separate subcounts; an optional combined card is their sum, with both components visible. | Current snapshot. | Provisional; the two states represent different resident actions. |
| Referred concerns | Count distinct canonical concerns currently in `referred`, separately from referral rows and resolved concerns. | Current snapshot; detail links restricted by permission. | TR7 must confirm referral/parent synchronization and follow-up semantics. |
| Resolved concerns (current) | Count distinct canonical concerns currently in `resolved`. Do not include `no_action`, `referred`, or a linked case as a resolved concern. | Current snapshot. | `resolved` means barangay/resident-verified resolution under the workflow; verify against approved transition rules. |
| Resolved concerns (during period) | Count distinct concern IDs with a qualifying `status_logs.to_status = resolved` event in the period. A concern counts once in this measure even if it has multiple resolution cycles. | `status_logs.created_at` for the first successful resolution event. | Provisional; confirm whether the intended measure is first resolution or latest resolution after reopening. |
| Reopened concerns | Show current status `reopened` as a snapshot count. For period activity, separately report distinct concern IDs with a `status_logs.to_status = reopened` event and reopen-event count. | Current snapshot or `status_logs.created_at`, as labeled. | Do not count a reopen as a new concern. |
| Overdue concern work | Candidate definition: `due_at` is before the snapshot time and concern is not in `resolved`, `no_action`, `merged`, or `referred`. Show overdue referral follow-ups separately. | Current snapshot; show `due_at` basis. | **Blocked for sign-off:** referred concerns have agency follow-up while the report SLA treatment and implementation need reconciliation. |
| Emergency flags | Show (a) concerns in `emergency_flagged` needing immediate review separately from (b) concerns with `is_emergency = true`. Do not label all historically flagged records as currently awaiting action. | Snapshot; optionally trend newly flagged events only if an event source is confirmed. | Provisional; verify status/flag lifecycle and authorized access. |
| Submission trend | Count submissions by week (or month at wider ranges) using the submission event; use a line chart for the time series and a matching data table. | `reports.created_at`; selected range, local timezone, and named filters. | Provisional. |
| Category breakdown | Count canonical concerns by current verified `category_id`, with an explicit `Unclassified` bucket. | Submission cohort (`created_at`) and selected filters; label that grouping uses current classification. | Historical category-at-submission is not established by this measure. Confirm TR3 change-history needs. |
| Dashboard first-resolution average (baseline) | For concerns currently in `resolved`, average elapsed hours from `reports.created_at` to the stored first `resolved_at`; exclude missing or negative intervals. The dashboard calculation is database-aggregated; the problem-report detail shows the valid interval sample size and a no-data state. | All-time current-resolved snapshot; no period filter is currently offered. | The existing dashboard population and precision are retained. The metric still needs approved start/end semantics and reconciliation. |
| First-resolution elapsed time (period report) | Average elapsed hours from `reports.created_at` to the first `status_logs` event entering `resolved`; count each concern once and exclude missing/negative intervals. Display sample size and a no-data state. | Resolution event time (`status_logs.created_at`) for selected period; report cohort filter, if used, must be separately labeled. | Separate proposed metric; its period/cohort and reopened-record treatment require approval. Do not infer individual performance. |

### 3.2 TR8.3–TR8.4 — Incident, blotter, complaint, and case reports

| Metric | Proposed definition and source | Date basis / filters | Status and caveat |
|---|---|---|---|
| Blotter entries recorded | Count blotter rows, not concerns or cases. | Current register uses fiscal year and either `reported_at` (default) or `incident_date`, plus date range, status, and Purok filters. | Interim register implemented using existing fields; no reporter/respondent details or narrative are exported. **Still provisional pending TR5.1 audit and date/status approval.** |
| Incidents by incident date | Count blotter rows by `incident_date`, separately from the date recorded. | Current register exposes an explicit incident-date vs date-recorded selector. | The two date bases are implemented; timezone/boundary semantics and missing-date treatment still need review under TR5.1. |
| Blotter-only / linked records | Count blotter entries with and without approved complaint/case links as separate record/linkage measures. | Link relationship and source records confirmed by TR5.1. | **Blocked on TR5.1:** do not infer relationships from the current legacy `cases.record_type` design. |
| Complaints received by source | Count complaint-intake rows grouped by stored source and status; separately count rows with a non-null `case_id` link. | Current summary uses `submitted_at`, fiscal year/date range, and stored status. | Interim aggregate implemented without party or narrative data. The linked value is complaint intakes linked to a case, not a distinct-case count. **Still provisional pending TR5.1.** |
| Complaint disposition | Count distinct complaints by approved states (for example: assessment, returned, accepted, referred, withdrawn, concluded). | Approved complaint decision/status event date. | **Blocked on TR5.1:** do not invent official complaint states. |
| Accepted complaints converted to cases | Numerator: distinct accepted complaint IDs with an approved case link. Denominator: distinct accepted complaints in the same cohort. Display numerator and denominator with the rate. | Complaint acceptance date; define conversion window only after approval. | **Blocked on TR5.1:** current case linkage does not establish the target three-record handoff. |
| Cases by stage, outcome, and pending action | Count distinct Barangay Cases by approved case status/stage and outcome; keep confidential cases out of unauthorized aggregate/detail views. | Approved case event/date fields and case filters. | **Blocked on TR5.1:** source/status mapping and confidential-data visibility need audit/approval. |
| Intake-to-decision / docket-to-disposition time | For each measure, state the start event, end event, elapsed calendar or working time, and included case population. | Complaint receipt to authorized decision; case docketing to approved disposition. | **Blocked on TR5.1 and Barangay confirmation:** dates and legal/procedural interpretation must not be inferred. |
| DILG/KP statutory report totals | Define every official form line with its record unit, source/status filter, date basis, and calculation; keep complaints, cases, blotter entries, and concerns distinct. | Form-specific official reporting period and approved source fields. | **Blocked:** verify the applicable official/local form and values with the Barangay; do not treat existing template labels as approved formulas. |
| Summons and service activity | Count summons issued by issue date and service result/attendance as separate measures; do not count parties or summons as cases. | Approved summons issue/service event timestamps and case link. | **Blocked on TR5.1:** verify source tables, status meanings, confidential access, and applicable form. |

### 3.3 TR8.5 — Geographic and Purok monitoring

| Metric | Proposed definition and source | Date basis / filters | Status and caveat |
|---|---|---|---|
| Concerns by location class | Count concerns separately by **staff-verified**, **resident-selected**, **detected-only**, **provisional**, and **unknown/unverified** Purok. Include a table alternative to any map. | Use the approved location event/source and boundary version; filter by date, category, status, and record type. | **Blocked:** reviewed report fields include `purok_id` and `resident_purok_id`, but no separate detected-Purok/provenance field was found. TR3.4 must confirm what is actually verified. |
| Unknown/unverified location share | `Unknown/Unverified` concerns divided by the in-scope concern count; show numerator and denominator. | Same population and filters as the location distribution. | Do not calculate until provenance and denominator rules are approved. |
| Purok/category matrix | Count concern submissions by category and separately show blotter entries, complaint intakes, and barangay cases. Unknown/unverified locations remain a separate row; unlike records are never added together. | Current implementation filters each source on its stored record date and groups on stored `purok_id`. | Interim matrix implemented. It does **not** distinguish resident-selected, detected, provisional, or staff-verified location provenance; TR3.4 and official GIS approval remain blockers. |
| Boundary/source metadata | Show boundary dataset source, version/date, and whether it is official or provisional beside maps and exports. | As-of report generation. | Official Barangay Calarian/Purok data remains an external dependency. Do not silently recompute historical counts after boundary updates. |

### 3.4 TR8.6 — Agency referral reports

| Metric | Proposed definition and source | Date basis / filters | Status and caveat |
|---|---|---|---|
| Referrals created / sent | Count referral rows created and sent as separate measures; a prepared referral is not yet a sent referral. | `referrals.created_at` and `referrals.sent_at`, respectively; period, agency, and approved status filters. | Candidate fields exist; confirm against TR7.1 lifecycle. |
| Referral stage distribution | Count referral rows in each approved status (`prepared`, `sent`, `acknowledged`, `action_taken`, `closed`). | Current snapshot; by agency only for authorized internal roles. | Candidate statuses exist in code; TR7.1 must confirm lifecycle meaning. |
| Agency outcome distribution | Count referral rows by recorded outcome (`resolved`, `declined`, `no_response`) and show missing outcomes separately. | Referral closure/outcome date, pending source verification. | Agency-reported resolution is not barangay-verified concern resolution. |
| Referral response time | Average elapsed time from `sent_at` to first agency acknowledgement/update. Show sample size. | Sent event to first qualifying agency response event. | **Blocked on TR7.1:** confirm update-history event field and which responses qualify. |
| Overdue follow-ups | Count non-closed referral rows with `follow_up_at` before snapshot time. Show prepared/not-sent separately from sent referrals. | Current snapshot and follow-up date. | Candidate fields exist; confirm exception/ownership rules with TR7.1. |
| Parent concerns needing barangay follow-up | Count distinct parent concern IDs that still require barangay action after referral closure/outcome. | Approved parent/referral status mapping. | **Blocked on TR7.1:** do not equate referral closure with concern resolution. |

### 3.5 TR8.7 — Personnel workload and performance

| Metric | Proposed definition and source | Date basis / filters | Status and caveat |
|---|---|---|---|
| Active assigned concern workload | Count distinct in-scope concern IDs by `assigned_to` and office; show unassigned count separately. Assignment is responsibility, not proof of acceptance or completed work. | Current snapshot; authorized staff/office scope. | Status eligibility needs TR4 owner confirmation; never duplicate a concern because it has multiple events. |
| Referral follow-up workload | Count open referrals with a scheduled `follow_up_at` by `follow_up_owner_id`, separately from assigned concern workload. | Current snapshot; excludes closed referrals and referrals without a scheduled follow-up. | Implemented as a separate read-only workload count; TR7.1 must confirm lifecycle exceptions and ownership rules. |
| Pending actions by owner | Count distinct concerns/referrals requiring a next action, grouped by the responsible staff/office and action type. | Current snapshot; only if an explicit source for "next action" is agreed. | **Blocked on TR4/TR7:** do not infer a pending action solely from assignment. |
| Completed work in period | Prefer count of defined completed action events, with the event type stated; do not call all status transitions "completed work." | Approved action/event timestamp; period. | Meaning and role visibility require approval. |
| Intake processing time | Candidate elapsed time from concern `created_at` to first staff review (`reviewed_at` or approved first-review event). State the chosen endpoint and sample size. | Submission event to first review event. | Verify timestamp semantics with TR3. |
| Reopened / follow-up volume | Show unique concerns reopened and reopen events separately; show referred follow-up separately. | `status_logs` event timestamps or current snapshot, as labeled. | No individual ranking. Any staff performance interpretation requires Barangay approval. |
| Personnel roster counts | Count active/inactive personnel by approved position/term grouping; present as administrative roster information, not an individual performance score. | Current roster snapshot or approved term date. | Source exists in the personnel module; confirm which roles may view/export it. |

### 3.6 TR8.8 — Audit, export, and reconciliation

| Metric / evidence | Proposed definition and source | Date basis / filters | Status and caveat |
|---|---|---|---|
| Audited administrative actions | Count permitted action events by action type and period; show actor/record details only to users with `audit.view` or approved equivalent. | Audit event timestamp and record type. | Confirm coverage and access rules; aggregate views must not expose sensitive notes or contact data. |
| Generated report / export activity | Record report generation and historical download actions with report key, format, actor, time, and generation filters. | Generation/download audit event timestamps. | Generation and download audit events are implemented. Exports include generated timestamp, definition, record type, and filters; CSV/XLSX formula-leading values are neutralized and filenames are generated from the internal report key. |
| Fiscal-year comparison | Compare the same metric ID, unit, date basis, status map, and filters across the two selected fiscal years. Show absolute change and percentage change; if the prior value is zero, display percentage change as `N/A`. | Matched fiscal-year periods and the event date defined for each metric. | Provisional; validate every compared source and ensure year boundaries/definitions match. |
| Reconciliation evidence | For each approved metric, save the selected filters, query/data source, independently checked total, difference, and reviewer/date. | Same snapshot or event range as the metric. | Required before calling a metric reconciled; do not use synthetic examples as evidence. |
| Export safety evidence | Verify permission parity, safe filenames, formula-injection protection, generated timestamp, definitions, filters, record type, and bounded/queued handling for large output. | Per export format and representative record volume. | CSV formula neutralization, contextual metadata, record-level report permissions, and export/download permission gates are implemented and feature-tested. Large exports remain in-memory/unbounded, and queued export handling is not implemented. Historical downloads rebuild the report from current source data rather than storing a frozen output snapshot. |

## 4. Worked examples (synthetic only)

These numbers are invented solely to explain the proposed arithmetic. They are **not** application data, reconciled totals, or evidence of acceptance.

### Example A — concerns and referrals must remain separate

Assume the selected intake period contains 10 submitted `reports` rows. One row is now `merged` into another report:

- Submission records received: **10**.
- Current canonical concern records: **10 - 1 merged duplicate = 9**.
- Current status snapshot for those 9: submitted 1, under review 1, routed 1, in progress 1, needs info 1, awaiting confirmation 1, referred 2, resolved 1. **Total = 9**.
- Assume the 2 referred concerns have 3 referral rows between them: referral count is **3**, distinct referred parent concerns is **2**.

Do not report `9 concerns + 3 referrals = 12 concerns`. The units differ.

### Example B — elapsed time to first verified resolution

Assume two distinct concerns have first qualifying `resolved` status-log events in the selected period:

- Concern A: 12 elapsed hours from submission to first resolved event.
- Concern B: 36 elapsed hours from submission to first resolved event.
- Average: `(12 + 36) / 2 = 24 elapsed hours`; sample size **2 concerns**.

If a concern is later reopened, it remains one concern. Report its reopen event/unique-concern measures separately; do not count it as a new intake.

## 5. Dashboard wireframe (concept only)

```text
MONITORING & REPORTS                                      As of: [timestamp, Asia/Manila]
[Date basis: Submissions v] [From] [To] [Purok + provenance] [Category] [Status]
[Office] [Assignee] [Emergency scope]                         [Apply] [Clear]

CONCERN SNAPSHOT (current counts)                   INTAKE / EVENT COUNTS (selected range)
[Awaiting review] [Routed] [In progress]            [Submissions received] [Resolved in range]
[Awaiting resident: info | confirmation]             [Reopened concerns | reopen events]
[Referred concerns] [Overdue concern work*]          [Emergency awaiting review]

SUBMISSIONS OVER TIME                    CURRENT CONCERN STATUS
[Line chart, selected date basis]         [Horizontal bars by canonical status]
[Accessible data table alternative]       [Accessible data table alternative]

CATEGORY BREAKDOWN                       LOCATION / PUROK
[Counts + Unclassified]                  [Counts by provenance + Unknown/Unverified]
                                         [Boundary source/version; official/provisional]

SEPARATE REPORTS
[Blotter] [Complaints] [Barangay Cases] [Referrals] [Workload] [Audit & Exports]
Each section shows its own record unit, event date, applied filters, access scope,
source/definition note, generated timestamp, and authorized drill-down/export.

*Referred-concern follow-up is reported separately from the ordinary concern SLA count.
```

The wireframe reuses the existing admin dashboard/Reports Center patterns rather than authorizing a redesign. Avoid gauge/target graphics until an approved target exists. Use chart labels, legends/tooltips, keyboard access, and an equivalent data table; preserve the project's 375 px and no-horizontal-scroll requirements.

## 6. Open approvals and dependencies

| Decision / evidence needed | Owner or dependency | Why it blocks final approval |
|---|---|---|
| Stable canonical concern statuses, transition history, and TR3/TR4 queue meaning | Members 1–2; TR3 redo acceptance and TR4 handoff | Needed for status cards, resolution, reopen, overdue, and workload formulas. |
| Role-by-metric visibility and any sensitive small-cell suppression | Barangay / project owner; Master Spec open item 10 | Aggregate data can still reveal sensitive matters; proposed internal-only scope is not an approval. |
| Location provenance, detected-vs-resident-vs-staff-verified values | Member 1 TR3.4 audit; Member 3 GIS work | Current reviewed report fields do not establish all provenance classes required by TR8.5. Official geometry is still pending. |
| Three distinct Blotter, Complaint, and Barangay Case sources/statuses and relationships | Member 2 TR5.1 `[AUDIT FIRST]` and approval | Current legacy schema/flows cannot be treated as the final reporting contract. |
| Referral stage meanings, response timestamps, and parent follow-up after closure | Member 3 TR7.1 `[AUDIT FIRST]` | A referral outcome must not automatically mean a barangay concern is resolved. |
| Date basis, fiscal/calendar reporting period, and timestamp storage conversion | Project owner and source-module owners | Reports can disagree if event dates or local-day boundaries differ. |
| Meaning of reopened resolution time and the "overdue" split between concern SLA and agency follow-up | Members 1–3 / project owner | Prevents misleading operational and performance totals. |

### Implementation evidence and cautions

- The dashboard's "Needs attention" total now counts the union of overdue and high/critical concerns using one snapshot time. The existing current-resolved average is database-aggregated for SQLite and MySQL/MariaDB.
- The dashboard average excludes negative submission-to-resolution intervals; the year-over-year report marks percentage change as `N/A` when its comparison baseline is zero. Case-summary hearing counts use a relationship aggregate rather than one query per case.
- The Reports Center now separates concern submissions, blotter entries, complaint intakes, and cases in its Purok matrix; unknown/unverified locations are explicit. Formal-record columns in that matrix require `cases.view`; the blotter and complaint summaries omit party details and also require `cases.view`. The personnel register requires `personnel.manage`.
- Blotter register, complaint intake summary, KP accomplishment, and problem-report summary use database aggregation where the output is a summary. The detailed registers still materialize the matching records for output and have no export size cap/queue.
- The referral register now database-aggregates referral-row counts by prepared/sent/acknowledged/action-taken/closed status, declined/no-response outcome, and overdue follow-up, using the report's selected filters. Its date range is explicitly labeled as prepared/created date; sent date is displayed separately. These are referral records, not concern counts; lifecycle meanings remain provisional pending TR7.1.
- The existing queue workload summary now uses a workload-specific closed set so referred concerns remain visible for barangay follow-up, and staff unassigned counts are restricted to their own office. Admin remains organization-wide. These are responsibility counts, not acceptance or performance scores; confirm workflow-owner approval before treating them as final.
- Added a read-only audit activity report guarded by `audit.view`. It includes actor, action, record type/ID, and event time only; before/after values are not selected or exported. Results are bounded at 5,000 rows with a validation message requesting narrower filters. Verify event coverage and the role matrix before operational use.
- CSV/XLSX/print/PDF exports include report context. Generation/download activity is audited, CSV/XLSX cells with formula-leading characters are neutralized, and historical downloads require export permission. A historical download regenerates from the current database using saved filters; it is not an immutable snapshot of the original file.
- Current reports use stored `purok_id`; they do not have sufficient provenance to distinguish detected, resident-selected, provisional, or staff-verified Purok. The Purok summary's date ranges are not a common event-date cohort across record types.
- `Report` exposes `purok_id` and `resident_purok_id`; the reviewed schema does not establish a detected-Purok provenance field.
- `ReportStatusService` stores status-log transitions and sets `resolved_at` on the first transition to `resolved`. The proposed first-resolution metric uses status history so re-open/re-resolution behavior can be defined explicitly.
- `Referral` has separate referral rows and status/date fields; the current report counts statuses, outcomes, and overdue follow-ups. No consistent acknowledgement timestamp exists for response-time calculations. TR7.1 must confirm response-event timing and parent concern follow-up before finalizing those measures.
- The current application timezone default is `Asia/Manila`; storage and conversion behavior must still be verified before date-range implementation.

## 7. TR8.1 acceptance checklist

- [x] Provisional metric dictionary covers proposed TR8.2–TR8.8 report families.
- [x] Synthetic sample calculations show distinct record units and non-duplication.
- [x] Conceptual dashboard wireframe prepared.
- [x] Dashboard accuracy corrections and a stable-source Reports Center subset implemented at the user's direction.
- [x] Targeted report and dashboard feature tests run; this is implementation evidence, not metric or UAT approval.
- [ ] TR3–TR7 source/status maps and handoffs confirmed.
- [ ] Role visibility and privacy decisions approved by the Barangay/project owner.
- [ ] Metric definitions, date semantics, and location provenance approved.
- [ ] Sample totals reconciled against approved source data and independently reviewed.
- [ ] Full TR8.1 approval recorded before implementing the remaining metrics.

**Current result:** TR8.1 remains **in progress, provisional, and not approved**. A limited dashboard/reporting subset is implemented, but unresolved source/status definitions, role policy, official formulas, location provenance, reconciliation, and human acceptance prevent TR8 completion.
