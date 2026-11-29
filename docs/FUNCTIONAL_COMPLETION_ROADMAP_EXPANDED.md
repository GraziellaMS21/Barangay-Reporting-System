# Functional Completion (FC) Roadmap

**Project:** Barangay Problem Reporting and Management System\
**Status baseline:** November 30, 2026\
**Scope:** Part 1 --- Resident Side and Part 2 --- Admin / Barangay Staff Side

## Purpose

Complete the main system workflows by inspecting and reusing existing functionality, correcting confirmed defects, and verifying integration. This roadmap is an execution strategy, not a replacement for TR1--TR9, existing team ownership, or Decisions D-1 through D-7.

**Status legend:** Completed; Completed with caveats; Next; Pending; Planned; Deferred. Pending means functional acceptance is outstanding, not necessarily that the feature is unimplemented.

## FC1 --- Resident Portal

**Related:** TR2 and TR9; Part 1.

Ensure residents can report, track, and interact with concerns with or without AI.

  --------------------------------------------------------------------------------------------------------------------------------
  Task                    Description                                                Status
  ----------------------- ---------------------------------------------------------- ---------------------------------------------
  FC1.1                   Resident tracking security                                 Completed with caveats

  FC1.1-R1                Final security and browser acceptance verification         Pending

  FC1.1-R2                Historical resident access recovery                        Deferred unless live residents are affected

  FC1.1-R3                Staff-entered phone report access keys                     Deferred

  FC1.2-UI                AI Assistance and Voice Reporting interface improvements   Next after FC1.1 acceptance and commit

  FC1.2                   AI Assistance and Voice Reporting functionality            Planned

  FC1.3                   Location detection and three-step reporting form           Pending

  FC1.4                   Concern and complaint submission verification              Pending
  --------------------------------------------------------------------------------------------------------------------------------

### FC1.1 --- Current evidence and limitations

-   New online submissions use a private random 256-bit access key, separate from the staff reference. Public references no longer authorize resident actions.
-   Public map and nearby suggestions no longer expose tracking credentials. Guest and anonymous reporting remain supported.
-   Reported focused verification: 72 tests passed, 513 assertions; targeted Pint and diff check passed.
-   Full suite was not rerun; prior audit results of 648 passed and 10 failed remain historical evidence. Full Pint reports 14 other files.
-   Browser verification remains pending. Check key exposure in logs, errors and browser persistence, rate limiting, report-scoped authorization, receipt, tracking, clarification, resolution and anonymous submission.
-   Historical records are preserved, but safe key reissue is not implemented. Do not restore insecure legacy authorization. Recovery is required before deployment if live residents are affected.
-   Staff-entered phone reports remain staff-managed; website voice reporting uses normal online submission and should receive the same private key.
-   Latest reported baseline: `dev` and `origin/dev` at `b0ed10b2c7a7e0b13063310f907b0040788b400c` before changes. FC1.1 changes are uncommitted; no push was made. These are reported results, not independently verified repository state.

### FC1.2 --- Detailed subtasks

  ----------------------------------------------------------------------------------------------------------------------------
  Task                    Description                                                                  Status
  ----------------------- ---------------------------------------------------------------------------- -----------------------
  FC1.2-UI                Rearrange Step 1 and redesign Voice Reporting modal                          Next after FC1.1

  FC1.2.1                 Inspect existing AI and voice implementation                                 Planned

  FC1.2.2                 AI interpretation, classification, suggestion handling and fallback          Planned

  FC1.2.3                 Simulated voice calling and automated voice instructions                     Planned

  FC1.2.4                 Spoken consent detection and manual consent fallback                         Planned

  FC1.2.5                 Voice transcription, field population and shared AI Assistance integration   Planned

  FC1.2.6                 Manual, typed AI-assisted and voice reporting verification                   Planned
  ----------------------------------------------------------------------------------------------------------------------------

#### UI scope

-   Step 1 order: voice entry, description, optional category, AI Assistance, existing category questions, emergency indicator, existing optional details and navigation.
-   Rename AI summary to "Here's what we understood"; retain original description, suggested type/category, Accept and Dismiss. Hide numerical confidence on resident UI only.
-   Keep existing helpful details as advisory text and predefined questions functional.
-   Redesign voice modal as a call-inspired Voice Reporting Assistant with clear simulated-session labeling, navy styling, existing consent, recording, upload, demo and review controls.
-   UI task must preserve bindings, validation, form state and backend behavior. No fake AI results, prototype availability controls, new consent recognition or backend changes.

#### Functional scope

-   Automated welcome and disclosure; explicit consent before recording the concern; spoken Yes/No recognition where supported, manual buttons always available. Unclear consent must not start recording. Disclose temporary microphone processing.
-   Reuse existing recording, Gemini transcription and extraction. Verify editable transcription and supported field prefill, including existing category answers when explicitly supported. Unknown values remain unanswered; never invent GPS or contact details.
-   Typed and voice reporting share AI Assistance; reuse valid analysis to avoid duplicate requests. Preserve manual fallback and original descriptions. AI remains advisory.
-   Deferred: interactive AI-generated follow-up questions, dynamic questionnaires, semantic question deduplication, spoken follow-up questions, multi-turn conversations and actual telephony.

### Expected FC1 workflow

Manual / AI-assisted / Voice input → Step 1: Issue Details → Step 2: Location → Step 3: Photo, Contact and Submit → Successful submission → Secure tracking → Clarification, confirmation or dispute.

Final photo placement is addressed in FC1.3; do not change Steps 2--3 during the UI-only task.

## FC2 --- Concern Intake and Concern Management

**Related:** TR3 and TR4; Part 2-A.

  Task    Description                                 Status
  ------- ------------------------------------------- ---------
  FC2.1   Staff concern intake and review             Pending
  FC2.2   Staff decisions and cross-module handoffs   Pending
  FC2.3   Assignment, progress and clarification      Pending
  FC2.4   Resolution, closure and reopening           Pending

Investigate incoming queue and filters, AI suggestions and staff overrides, reporter residence versus incident location and jurisdiction, staff Next Action, handoffs to Blotter/Complaints/referrals, assignment and reassignment, progress, internal notes, evidence, clarification, notifications, resolution, dispute, reopening, closure and audit history.

Expected workflow: Incoming concern → Staff review, verification and classification → Staff next action: handle internally, request information, record incident in Blotter, endorse grievance to Complaints, or request external assistance.

TR3 was previously accepted. Preserve existing implementation and correct only confirmed defects.

## FC3 --- Blotter, Complaints and Barangay Cases

**Related:** TR5; Part 2-B.

  Task    Description                               Status
  ------- ----------------------------------------- ---------
  FC3.1   Formal-record module separation           Pending
  FC3.2   Blotter workflow                          Pending
  FC3.3   Complaint workflow                        Pending
  FC3.4   Complaint-to-case creation                Pending
  FC3.5   KP proceedings and record relationships   Pending

-   **FC3.1:** Separate navigation, dashboards, lists, details, numbering, statuses, permissions and actions.
-   **FC3.2:** Walk-in Blotter, Concern-to-Blotter handoff, incident records, supplements, attachments, history and authorized access.
-   **FC3.3:** Online and walk-in complaints, endorsed concerns, parties, jurisdiction, assessment, clarification and intake decisions.
-   **FC3.4:** Enforce D-6: every new Barangay Case originates from an eligible complaint. Correct direct case creation, direct Concern-to-Case conversion, duplicate docketing and invalid complaint transitions.
-   **FC3.5:** Verify existing proceedings, hearings, notices, summons, mediation, conciliation, settlements, outcomes and explicit record relationships. Preserve historical records and confirm unverified local procedures.

Expected workflow: Concern Intake or walk-in → Blotter or Complaint; online complaint → Complaint; eligible Complaint → authorized docketing → Barangay Case. Blotter is optional; originating Complaint is mandatory. Preserve D-7 walk-in workflows.

## FC4 --- Referrals and Agency Portal

**Related:** TR7; Part 2-D.

  -----------------------------------------------------------------------------------------------------
  Task                    Description                                           Status
  ----------------------- ----------------------------------------------------- -----------------------
  FC4.1                   Referral preparation and transmission                 Pending

  FC4.2                   Agency processing and authorization                   Pending

  FC4.3                   Referral outcome and parent concern synchronization   Pending
  -----------------------------------------------------------------------------------------------------

Investigate agency eligibility, routing, preparation, transmission, inbox visibility, acknowledgment, progress, evidence, outcomes, barangay verification, parent synchronization, agency isolation and valid transitions.

Expected workflow: Prepared (not visible to agency) → Transmitted to designated agency → Acknowledged → Processing → Outcome submitted → Barangay verifies → Parent concern updated and resident receives appropriate updates.

## FC5 --- Essential System Administration

**Related:** TR6; Parts 2-C and 2-F.

  Task    Description                                  Status
  ------- -------------------------------------------- ---------
  FC5.1   Personnel, accounts, roles and permissions   Pending
  FC5.2   Categories, offices, routing and numbering   Pending
  FC5.3   Purok and GIS administration                 Pending

  -----------------------------------------------------------------------------------------
  Module                              Expected functionality
  ----------------------------------- -----------------------------------------------------
  Personnel Management                Manage personnel and positions

  User Accounts                       Create, activate and deactivate accounts

  Roles and Permissions               Enforce appropriate module access

  Categories                          Manage concern classifications

  Offices                             Manage departments and agencies

  Routing Rules                       Configure eligible destinations

  Numbering                           Generate correct record identifiers

  Purok Management                    Maintain Purok records

  GIS Administration                  Import, validate, activate and roll back boundaries

  Agency Configuration                Associate agency users with appropriate offices
  -----------------------------------------------------------------------------------------

Correct permission defects during affected FC stages; do not wait for FC5. Official Calarian and Purok boundary data remain an external dependency.

## FC6 --- Monitoring and Reports

**Related:** TR8; Part 2-E.

  Task    Description                       Status
  ------- --------------------------------- ---------
  FC6.1   Dashboard statistics              Pending
  FC6.2   Module reports and filters        Pending
  FC6.3   Exports and data reconciliation   Pending

Investigate dashboard statistics, separate Concern, Blotter, Complaint, Barangay Case and Referral reports, Purok monitoring, personnel workload, filters, printable/downloadable reports, access control and safe exports. Prioritize accurate counts, functional filters and reliable exports over advanced analytics.

## FC7 --- Core End-to-End Functional Verification

**Related:** TR9; Parts 1 and 2.

  Task    Description                                        Status
  ------- -------------------------------------------------- ---------
  FC7.1   Resident reporting and secure tracking             Pending
  FC7.2   Ordinary concern management lifecycle              Pending
  FC7.3   Blotter, Complaint and Barangay Case integration   Pending
  FC7.4   Referral and Agency Portal integration             Pending
  FC7.5   Administration, permissions and report accuracy    Pending
  FC7.6   Full regression and responsive verification        Pending

### Final system acceptance checklist

-   [ ] Resident submits a manual concern.
-   [ ] Resident submits an AI-assisted concern.
-   [ ] Resident submits a voice-assisted concern.
-   [ ] Staff processes an ordinary concern from intake to closure.
-   [ ] Staff requests clarification and receives a resident response.
-   [ ] Resident disputes a resolution and the concern is reopened.
-   [ ] Staff endorses an incident to Blotter.
-   [ ] Staff creates a walk-in Blotter.
-   [ ] Resident files an online complaint.
-   [ ] Staff creates a walk-in complaint.
-   [ ] An eligible complaint becomes a Barangay Case.
-   [ ] Staff conducts existing KP proceedings and records an outcome.
-   [ ] Staff refers a concern to an external agency.
-   [ ] Agency submits an outcome for barangay verification.
-   [ ] Administrator manages personnel, accounts and configurations.
-   [ ] Unauthorized users cannot access restricted records or actions.
-   [ ] Dashboards and reports reflect actual records.
-   [ ] Core workflows work on desktop and mobile.

## Detailed implementation plans for remaining FC tasks

These proposed subtasks expand the original identifiers without replacing them. All are planned, not claims of implementation. For each subtask, inspect first, reuse working code, correct confirmed defects, run targeted tests and synchronize affected documentation. Acceptance requires evidence of the stated behavior; unavailable checks remain pending. FC7 checkpoints are verification tasks, not new feature projects.

### FC1.3 --- Location and three-step form

  --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------
  Subtask                 Planned action                             Scope and acceptance target
  ----------------------- ------------------------------------------ -------------------------------------------------------------------------------------------------------------------------
  FC1.3.1                 Inspect existing location and form state   Trace GPS, map pin, reverse geocoding, boundary checks and step navigation.

  FC1.3.2                 Location detection and display             Verify Calarian, city, Purok and coordinates; distinguish detected and manually selected values.

  FC1.3.3                 Boundary and fallback handling             Verify inside/outside, ambiguous, missing GIS and denied GPS cases; allow staff review rather than automatic rejection.

  FC1.3.4                 Three-step form alignment                  Align Step 2 with location and Step 3 with optional photo/contact/submission; preserve validation and state.

  FC1.3.5                 Location acceptance                        Test pin changes, stale responses, server revalidation, mobile and EN/FIL; label provisional data.
  --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------

### FC1.4 --- Concern and complaint submission verification

  -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------
  Subtask                 Planned action              Scope and acceptance target
  ----------------------- --------------------------- ---------------------------------------------------------------------------------------------------------------------------------
  FC1.4.1                 Concern submission          Verify manual, AI and voice paths, optional attachments/contact, consent, anonymous submission and duplicate-submit prevention.

  FC1.4.2                 Receipt and notifications   Verify private key delivery, tracking, queued AI and notification failure handling.

  FC1.4.3                 Online complaint entry      Verify separate complaint form, validation, privacy and staff intake destination; do not auto-create cases.

  FC1.4.4                 Submission acceptance       Trace persisted fields, source/provenance, staff visibility and secure receipt; test failures and retries.
  -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------

### FC2.1 --- Staff intake and review

  -------------------------------------------------------------------------------------------------------------------------------------------------------------------
  Subtask                 Planned action                Scope and acceptance target
  ----------------------- ----------------------------- -------------------------------------------------------------------------------------------------------------
  FC2.1.1                 Queue and review inspection   Verify filters, incoming records, original descriptions, voice provenance and review layout.

  FC2.1.2                 Classification review         Verify AI advisory results, staff override reasons and emergency indicators.

  FC2.1.3                 Jurisdiction assessment       Separate reporter residence, incident location, jurisdiction and handling decision; preserve manual review.

  FC2.1.4                 Review acceptance             Verify role access, timeline, audit and mobile layout; preserve accepted TR3 behavior.
  -------------------------------------------------------------------------------------------------------------------------------------------------------------------

### FC2.2 --- Staff decisions and module handoffs

  -------------------------------------------------------------------------------------------------------------------------------------------------------------------------
  Subtask                 Planned action           Scope and acceptance target
  ----------------------- ------------------------ ------------------------------------------------------------------------------------------------------------------------
  FC2.2.1                 Next Action controls     Verify eligible actions and server-side guards for ordinary handling, clarification and referral.

  FC2.2.2                 Formal record handoffs   Verify authorized Blotter and Complaint handoffs, accurate prefill and explicit source links; no direct case creation.

  FC2.2.3                 Handoff integrity        Prevent duplicate records, unauthorized access and invalid transitions; distinguish endorsement from resolution.

  FC2.2.4                 Decision acceptance      Test each action, audit history and downstream destination.
  -------------------------------------------------------------------------------------------------------------------------------------------------------------------------

### FC2.3 --- Assignment, progress and clarification

  -------------------------------------------------------------------------------------------------------------------------------------------------
  Subtask                 Planned action                 Scope and acceptance target
  ----------------------- ------------------------------ ------------------------------------------------------------------------------------------
  FC2.3.1                 Assignment and reassignment    Verify eligible personnel, permissions, status transitions and assignment history.

  FC2.3.2                 Progress and evidence          Verify updates, internal notes, attachments and resident-safe visibility.

  FC2.3.3                 Clarification lifecycle        Verify requests, authorized resident replies and resumption of prior workflow.

  FC2.3.4                 Notifications and acceptance   Verify deduplication, anonymous handling, queue behavior and staff/resident consistency.
  -------------------------------------------------------------------------------------------------------------------------------------------------

### FC2.4 --- Resolution, closure and reopening

  -------------------------------------------------------------------------------------------------------------------------------------------------------------
  Subtask                 Planned action                      Scope and acceptance target
  ----------------------- ----------------------------------- -------------------------------------------------------------------------------------------------
  FC2.4.1                 Resolution proposal                 Verify proof, authorized submission and resident-visible resolution.

  FC2.4.2                 Resident confirmation and dispute   Verify private-key/session authorization and correct status changes.

  FC2.4.3                 Reopening and closure               Verify permitted source states, history, notifications and distinction from formal endorsement.

  FC2.4.4                 Lifecycle acceptance                Run ordinary concern end-to-end including clarification and disputed resolution.
  -------------------------------------------------------------------------------------------------------------------------------------------------------------

### FC3.1 --- Formal-record module separation

  --------------------------------------------------------------------------------------------------------------------------------------------------------------
  Subtask                 Planned action                    Scope and acceptance target
  ----------------------- --------------------------------- ----------------------------------------------------------------------------------------------------
  FC3.1.1                 Module inventory                  Inspect legacy routes, shared screens, statuses, identifiers and data models.

  FC3.1.2                 Separate interfaces               Verify independent navigation, lists, details and actions for Blotter, Complaints and Cases.

  FC3.1.3                 Permissions and confidentiality   Enforce module-specific access, protect party history and handoff data.

  FC3.1.4                 Legacy preservation               Identify historical records and compatibility needs; no destructive migration or fabricated links.

  FC3.1.5                 Separation acceptance             Verify route guards, numbering and module boundaries.
  --------------------------------------------------------------------------------------------------------------------------------------------------------------

### FC3.2 --- Blotter workflow

  ------------------------------------------------------------------------------------------------------------------------------------------------------
  Subtask                 Planned action                   Scope and acceptance target
  ----------------------- -------------------------------- ---------------------------------------------------------------------------------------------
  FC3.2.1                 Walk-in and concern intake       Verify staff-created incident records and authorized concern handoff with accurate prefill.

  FC3.2.2                 Record details and supplements   Verify original record preservation, supplemental entries, attachments and history.

  FC3.2.3                 Related records and privacy      Verify optional complaint links, restricted access and safe exports.

  FC3.2.4                 Blotter acceptance               Test walk-in and endorsed incident paths without automatic case creation.
  ------------------------------------------------------------------------------------------------------------------------------------------------------

### FC3.3 --- Complaint workflow

  -------------------------------------------------------------------------------------------------------------------------------------------------------------
  Subtask                 Planned action                 Scope and acceptance target
  ----------------------- ------------------------------ ------------------------------------------------------------------------------------------------------
  FC3.3.1                 Complaint intake sources       Verify online, walk-in and concern-endorsed complaints with source and party information.

  FC3.3.2                 Assessment and clarification   Verify jurisdiction, eligibility, corrections and information requests.

  FC3.3.3                 Intake decisions               Verify acceptance, referral and not-proceed actions; prevent invalid changes to docketed complaints.

  FC3.3.4                 Complaint acceptance           Test permissions, audit, state integrity and local-procedure dependencies.
  -------------------------------------------------------------------------------------------------------------------------------------------------------------

### FC3.4 --- Complaint-to-case creation

  ---------------------------------------------------------------------------------------------------------------------------------------------------------------------
  Subtask                 Planned action              Scope and acceptance target
  ----------------------- --------------------------- -----------------------------------------------------------------------------------------------------------------
  FC3.4.1                 D-6 enforcement             Inspect and close direct case creation and direct concern/blotter-to-case routes and UI.

  FC3.4.2                 Eligibility and docketing   Require eligible complaint and affirmative required checks; confirm local docket timing before inventing rules.

  FC3.4.3                 Duplicate prevention        Enforce one case per eligible complaint with transactional consistency and concurrency safeguards.

  FC3.4.4                 Docket acceptance           Verify valid and invalid creation paths, complaint/case links and historical preservation.
  ---------------------------------------------------------------------------------------------------------------------------------------------------------------------

### FC3.5 --- KP proceedings and record relationships

  -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------
  Subtask                 Planned action                   Scope and acceptance target
  ----------------------- -------------------------------- ----------------------------------------------------------------------------------------------------------------------
  FC3.5.1                 Proceedings inventory            Inspect existing parties, notices, summons, hearings, Pangkat and conciliation features.

  FC3.5.2                 Proceedings and outcomes         Verify authorized existing actions, settlement/outcome recording and closure; defer unconfirmed legal rules.

  FC3.5.3                 Explicit record relationships    Verify concern, blotter, complaint and case links without requiring a blotter or inventing historical relationships.

  FC3.5.4                 Confidentiality and acceptance   Verify restricted documents, party history, audit and full complaint-to-case journey.
  -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------

### FC4.1 --- Referral preparation and transmission

  ---------------------------------------------------------------------------------------------------------------------------------------------------------------
  Subtask                 Planned action            Scope and acceptance target
  ----------------------- ------------------------- -------------------------------------------------------------------------------------------------------------
  FC4.1.1                 Eligibility and routing   Verify agency eligibility, office selection and rule-based routing.

  FC4.1.2                 Preparation               Verify draft details, attachments and parent concern links; prepared referrals remain hidden from agencies.

  FC4.1.3                 Transmission              Enforce valid prior state, authorized dispatch and audit/notification history.

  FC4.1.4                 Transmission acceptance   Test prepared versus sent visibility, invalid dispatch and duplicate prevention.
  ---------------------------------------------------------------------------------------------------------------------------------------------------------------

### FC4.2 --- Agency processing and authorization

  ----------------------------------------------------------------------------------------------------------------------------------------------------------------
  Subtask                 Planned action                Scope and acceptance target
  ----------------------- ----------------------------- ----------------------------------------------------------------------------------------------------------
  FC4.2.1                 Inbox and detail access       Restrict visibility to designated office and eligible transmitted lifecycle states.

  FC4.2.2                 Acknowledgment and progress   Verify valid transitions, updates, evidence and follow-up history.

  FC4.2.3                 Authorization acceptance      Test cross-office isolation, prepared referral denial, invalid transitions and confidential attachments.
  ----------------------------------------------------------------------------------------------------------------------------------------------------------------

### FC4.3 --- Referral outcome and parent synchronization

  ------------------------------------------------------------------------------------------------------------------------------------------------
  Subtask                 Planned action           Scope and acceptance target
  ----------------------- ------------------------ -----------------------------------------------------------------------------------------------
  FC4.3.1                 Agency outcome           Verify authorized outcome submission and supporting evidence.

  FC4.3.2                 Barangay verification    Return outcome for barangay review; do not automatically close parent concern.

  FC4.3.3                 Parent synchronization   Verify correct parent status, multiple referral handling, history and resident notifications.

  FC4.3.4                 Referral acceptance      Run preparation-to-verified-outcome journey including invalid actions.
  ------------------------------------------------------------------------------------------------------------------------------------------------

### FC5.1 --- Personnel, accounts and permissions

  --------------------------------------------------------------------------------------------------------------------------------------------
  Subtask                 Planned action              Scope and acceptance target
  ----------------------- --------------------------- ----------------------------------------------------------------------------------------
  FC5.1.1                 Personnel management        Verify personnel records, positions and assignment eligibility.

  FC5.1.2                 Account lifecycle           Verify creation, activation, deactivation and account safety safeguards.

  FC5.1.3                 Roles and permissions       Verify least privilege, distinct formal module permissions and staff/agency isolation.

  FC5.1.4                 Administration acceptance   Test restricted routes and actions, role changes and audit history.
  --------------------------------------------------------------------------------------------------------------------------------------------

### FC5.2 --- Categories, offices, routing and numbering

  ------------------------------------------------------------------------------------------------------------------------------------------------------------
  Subtask                 Planned action                     Scope and acceptance target
  ----------------------- ---------------------------------- -------------------------------------------------------------------------------------------------
  FC5.2.1                 Controlled categories              Verify category management and safe handling of referenced records.

  FC5.2.2                 Offices and agency configuration   Verify office records, agency accounts and eligible destinations.

  FC5.2.3                 Routing configuration              Verify rule precedence and invalid or missing destination handling.

  FC5.2.4                 Numbering                          Verify distinct formats, validation, uniqueness and concurrency; reconcile stale test fixtures.

  FC5.2.5                 Configuration acceptance           Test effects on actual concern, formal record and referral workflows.
  ------------------------------------------------------------------------------------------------------------------------------------------------------------

### FC5.3 --- Purok and GIS administration

  -------------------------------------------------------------------------------------------------------------------------------------------------------
  Subtask                 Planned action                Scope and acceptance target
  ----------------------- ----------------------------- -------------------------------------------------------------------------------------------------
  FC5.3.1                 Purok records                 Verify CRUD, references and safe deactivation/deletion guards.

  FC5.3.2                 Boundary import and preview   Verify geometry validation, version metadata, matching and preview.

  FC5.3.3                 Activation and rollback       Prevent mixed active versions; verify missing Puroks and atomic activation/rollback.

  FC5.3.4                 Resident/staff integration    Verify shared boundary provenance and provisional labels; do not fabricate official polygons.

  FC5.3.5                 GIS acceptance                Test known points, fallback and rollback with development data; official data remains external.
  -------------------------------------------------------------------------------------------------------------------------------------------------------

### FC6.1 --- Dashboard statistics

  ---------------------------------------------------------------------------------------------------------------------------------------------
  Subtask                 Planned action          Scope and acceptance target
  ----------------------- ----------------------- ---------------------------------------------------------------------------------------------
  FC6.1.1                 Metric inventory        Identify each displayed metric, source query, status and date definition.

  FC6.1.2                 Count reconciliation    Verify separate concern, blotter, complaint, case and referral counts against records.

  FC6.1.3                 Dashboard acceptance    Verify filters, permissions, empty states and consistent totals; label provisional metrics.
  ---------------------------------------------------------------------------------------------------------------------------------------------

### FC6.2 --- Module reports and filters

  -----------------------------------------------------------------------------------------------------------------------------------------------
  Subtask                 Planned action            Scope and acceptance target
  ----------------------- ------------------------- ---------------------------------------------------------------------------------------------
  FC6.2.1                 Module report coverage    Verify separate reports for each operational module.

  FC6.2.2                 Filters and dates         Verify date ranges, status, category, office and Purok filters as applicable.

  FC6.2.3                 Monitoring and workload   Verify personnel workload, GIS provenance and referral metrics; defer unconfirmed formulas.

  FC6.2.4                 Report acceptance         Compare report results with source records and dashboard definitions.
  -----------------------------------------------------------------------------------------------------------------------------------------------

### FC6.3 --- Exports and data reconciliation

  ----------------------------------------------------------------------------------------------------------------------------------------------
  Subtask                 Planned action          Scope and acceptance target
  ----------------------- ----------------------- ----------------------------------------------------------------------------------------------
  FC6.3.1                 Export inventory        Inspect CSV, printable and downloadable report paths including standalone Blotter exports.

  FC6.3.2                 Export safeguards       Enforce permissions, minimize confidential fields and prevent spreadsheet formula injection.

  FC6.3.3                 Data reconciliation     Verify exports match selected filters, source records and totals.

  FC6.3.4                 Export acceptance       Test empty and populated exports, restricted access and consistent formatting.
  ----------------------------------------------------------------------------------------------------------------------------------------------

### FC7.1 --- Resident reporting and secure tracking

  -------------------------------------------------------------------------------------------------------------------------------------------------------
  Subtask                 Planned action          Scope and acceptance target
  ----------------------- ----------------------- -------------------------------------------------------------------------------------------------------
  FC7.1.1                 Resident journey        Run manual, typed AI and voice submissions, fallback, location and secure tracking on desktop/mobile.

  -------------------------------------------------------------------------------------------------------------------------------------------------------

### FC7.2 --- Ordinary concern management lifecycle

  ----------------------------------------------------------------------------------------------------------------------------------------------------
  Subtask                 Planned action          Scope and acceptance target
  ----------------------- ----------------------- ----------------------------------------------------------------------------------------------------
  FC7.2.1                 Concern journey         Run staff intake, assignment, clarification, progress, proof, confirmation, dispute and reopening.

  ----------------------------------------------------------------------------------------------------------------------------------------------------

### FC7.3 --- Formal-record integration

  -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------
  Subtask                 Planned action          Scope and acceptance target
  ----------------------- ----------------------- -------------------------------------------------------------------------------------------------------------------------------
  FC7.3.1                 Formal-record journey   Run walk-in and endorsed blotters, online/walk-in complaints, eligible docketing and existing KP proceedings; verify D-6/D-7.

  -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------

### FC7.4 --- Referral and agency integration

  -----------------------------------------------------------------------------------------------------------------------------------------------------
  Subtask                 Planned action          Scope and acceptance target
  ----------------------- ----------------------- -----------------------------------------------------------------------------------------------------
  FC7.4.1                 Referral journey        Run prepared/sent visibility, agency processing, outcome and barangay verification; test isolation.

  -----------------------------------------------------------------------------------------------------------------------------------------------------

### FC7.5 --- Administration and reporting

  ---------------------------------------------------------------------------------------------------------------------------------------------------
  Subtask                 Planned action            Scope and acceptance target
  ----------------------- ------------------------- -------------------------------------------------------------------------------------------------
  FC7.5.1                 Cross-module acceptance   Verify configuration effects, permissions, confidentiality, report counts, filters and exports.

  ---------------------------------------------------------------------------------------------------------------------------------------------------

### FC7.6 --- Full regression and responsive verification

  -----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------
  Subtask                 Planned action              Scope and acceptance target
  ----------------------- --------------------------- -------------------------------------------------------------------------------------------------------------------------------
  FC7.6.1                 Regression reconciliation   Run isolated full suite; classify stale tests, defects and environment limitations without weakening safeguards.

  FC7.6.2                 Browser acceptance          Run authenticated and resident journeys at desktop and mobile sizes; record actual evidence.

  FC7.6.3                 Final acceptance report     Reconcile documentation, unresolved defects and external dependencies; distinguish core acceptance from production readiness.
  -----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------

## Mandatory protocol for every FC task

1.  Verify Git baseline and preserve existing changes.
2.  Read relevant documentation, including `AGENTS.md` and the master specification.
3.  Inspect existing implementation before editing; reuse working functionality.
4.  Correct confirmed defects within the assigned scope. Avoid unrelated refactors.
5.  Test affected functionality and relevant regressions.
6.  Perform browser verification; explicitly report unavailable checks.
7.  Synchronize affected documentation in the same task.
8.  Review diff and report implementation, verification, limitations and final Git status. Do not commit or push without authorization.

### Documentation synchronization

Update relevant sections of `docs/BARANGAY_WORKFLOW_MASTER_SPEC_EXPANDED.md`, `CURRENT-STATE.md`, `TASKS.md`, `PROJECT.md`, `TESTING.md`, `API.md`, `DATABASE.md`, `WORKFLOW.md` and `AGENTS.md` as applicable. Distinguish planned, implemented, verified and deferred work. Preserve original TR identifiers, ownership, approved decisions and historical evidence. Do not mark unverified functionality as complete.

## Current execution order

  Order   Task               Position
  ------- ------------------ ----------------------------------------------
  1       FC1.1              Completed with caveats; changes uncommitted
  2       FC1.1-R1           Final acceptance checks
  3       Commit FC1.1       Establish clean baseline after authorization
  4       FC1.2-UI           UI prompt already prepared
  5       FC1.2.1--FC1.2.6   Functional AI and voice improvements
  6       FC1.3              Location and reporting form
  7       FC1.4              Submission verification
  8       FC2--FC7           Remaining main modules

## Deferred work and external dependencies

Historical access recovery (unless live residents are affected), staff-entered phone key delivery, interactive AI follow-up questions, actual telephony, official GIS data, and unconfirmed barangay procedures remain documented dependencies or deferred enhancements. Advanced analytics and production-readiness work may follow core functional completion, but privacy, permissions, data integrity and essential workflow safeguards must not be deferred.

FC7 subdivisions are proposed verification checkpoints. The original TR roadmap and Decisions D-1 through D-7 remain authoritative. This document records the current plan, not independent confirmation of implementation.
