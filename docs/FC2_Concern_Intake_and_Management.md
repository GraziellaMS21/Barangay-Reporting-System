# FC2 — Concern Intake and Concern Management

> Back to [Overview](00_OVERVIEW.md) · Follow the [Mandatory Protocol](00_OVERVIEW.md#mandatory-protocol-for-every-fc-task) for every task.

**Related:** TR3, TR4 · Part 2-A
**Goal:** Staff can review, decide on, progress and close concerns.
**Note:** TR3 was previously accepted. Preserve the existing implementation and correct only confirmed defects.

**Expected workflow:**
Incoming concern → Staff review, verification and classification → Staff next action: *handle internally* / *request information* / *record incident in Blotter* / *endorse grievance to Complaints* / *request external assistance*.

**Areas to investigate:** incoming queue and filters, AI suggestions and staff overrides, reporter residence vs incident location and jurisdiction, Next Action, handoffs, assignment/reassignment, progress, internal notes, evidence, clarification, notifications, resolution, dispute, reopening, closure, audit history.

| Task | Description | Status |
|---|---|---|
| FC2.1 | Staff concern intake and review | Pending |
| FC2.2 | Staff decisions and cross-module handoffs | Pending |
| FC2.3 | Assignment, progress and clarification | Pending |
| FC2.4 | Resolution, closure and reopening | Pending |

## FC2.1 — Staff intake and review

The Review & Triage UI refinement groups AI status and review progress, simplifies recommendation actions, and shows reason fields when the current selections require them. The remaining intake and review acceptance checks below still apply.

| Subtask | Action | Scope and acceptance target |
|---|---|---|
| FC2.1.1 | Queue and review inspection | Verify filters, incoming records, original descriptions, voice provenance and review layout. |
| FC2.1.2 | Classification review | Verify AI advisory results, staff override reasons and emergency indicators. |
| FC2.1.3 | Jurisdiction assessment | Separate reporter residence, incident location, jurisdiction and handling decision; preserve manual review. |
| FC2.1.4 | Review acceptance | Verify role access, timeline, audit and mobile layout; preserve accepted TR3 behavior. |

## FC2.2 — Staff decisions and module handoffs

| Subtask | Action | Scope and acceptance target |
|---|---|---|
| FC2.2.1 | Next Action controls | Verify eligible actions and server-side guards for ordinary handling, clarification and referral. |
| FC2.2.2 | Formal record handoffs | Verify authorized Blotter and Complaint handoffs, accurate prefill and explicit source links. **No direct case creation.** |
| FC2.2.3 | Handoff integrity | Prevent duplicate records, unauthorized access and invalid transitions; distinguish endorsement from resolution. |
| FC2.2.4 | Decision acceptance | Test each action, audit history and downstream destination. |

## FC2.3 — Assignment, progress and clarification

| Subtask | Action | Scope and acceptance target |
|---|---|---|
| FC2.3.1 | Assignment and reassignment | Verify eligible personnel, permissions, status transitions and assignment history. |
| FC2.3.2 | Progress and evidence | Verify updates, internal notes, attachments and resident-safe visibility. |
| FC2.3.3 | Clarification lifecycle | Verify requests, authorized resident replies and resumption of the prior workflow. |
| FC2.3.4 | Notifications and acceptance | Verify deduplication, anonymous handling, queue behavior and staff/resident consistency. |

## FC2.4 — Resolution, closure and reopening

| Subtask | Action | Scope and acceptance target |
|---|---|---|
| FC2.4.1 | Resolution proposal | Verify proof, authorized submission and resident-visible resolution. |
| FC2.4.2 | Resident confirmation and dispute | Verify private-key/session authorization and correct status changes. |
| FC2.4.3 | Reopening and closure | Verify permitted source states, history, notifications and distinction from formal endorsement. |
| FC2.4.4 | Lifecycle acceptance | Run the ordinary concern end-to-end, including clarification and disputed resolution. |
