# FC5 — Essential System Administration

> Back to [Overview](TASKS.md)

**Related:** TR6 · Parts 2-C and 2-F
**Goal:** Administrators can manage the people, rules and geography the system depends on.
**Status:** Completed

| Task | Description | Status |
|---|---|---|
| FC5.1 | Personnel, accounts, roles and permissions | Completed |
| FC5.2 | Categories, offices, routing and numbering | Completed |
| FC5.3 | Purok and GIS administration | Completed |
| FC5.4-UI | Setup wizard page UI fix (`/setup/` and `/setup/{step}`) | Completed |
| FC5.4 | Setup Guide (floating walkthrough widget) | Completed |

---

## 1. Summary of Deliverables & Implemented Changes

### FC5.1 — Personnel, Accounts, Roles and Permissions
- **Personnel & Position Management:** Verified personnel directory, positions, and assignment eligibility.
- **Account Lifecycle & Safeguards:** Verified creation, activation, deactivation, and self-deactivation protection.
- **Roles, Permissions & Least Privilege:** 22 canonical permission slugs, 6 presets (`staff_full`, `case_encoder`, `reports_analyst`, `case_reviewer`, `vaw_focal`, `minor_kagawad`), and strict isolation of staff/agency/admin tiers.
- **Test Alignment:** Reconciled preset labels (`VAW Focal Person / Desk Officer`) and staff permissions fixtures (`reports.view`, `dashboard.view`).

### FC5.2 — Categories, Offices, Routing and Numbering
- **Controlled Categories:** Category management, priority mapping, resolution timelines, and soft-deletion/reference safeguards.
- **Offices & Agency Configuration:** Verified office records, agency accounts, escalation destinations, and eligible routing targets.
- **Routing Rules:** Precedence ordering, fallback destinations, and handling of unassigned concerns.
- **Numbering Schemes:** Fixed, visibly distinct format constants in `NumberingService` (no editable numbering UI): Blotter `BLOT-{YEAR}-{SEQ:4}`, Complaint `CMP-{YEAR}-{SEQ:4}`, Case `CASE-{YEAR}-{SEQ:5}`, Summons `SUM-{YEAR}-{SEQ:4}`, Referral `REF-{YEAR}-{SEQ:4}` (**unconfirmed with the barangay**; existing historical records keep their original numbers and are never renumbered), with cross-type collision checks and atomic per-fiscal-year sequences.
- **Fiscal Year Rollover:** Resident concern submissions never fail when no active fiscal year is open (using nullable `reports.fiscal_year_id`). Staff formal-record actions redirect with an actionable link to `/admin/settings/fiscal-years` instead of a 500 page when no active/unlocked fiscal year exists. Dashboard and Setup Guide display a rollover warning starting 30 days before the active year ends (and after expiry) with a one-click `"Open fiscal year YYYY"` action.

### FC5.3 — Purok and GIS Administration
- **Purok Management:** CRUD operations, boundary association, reference integrity, and active status toggling.
- **Boundary Management:** GeoJSON upload, polygon topology validation, versioning, atomic activation, and rollback to historical sets without mixed active versions.
- **Provisional GIS Provenance:** Fallback mechanisms and provisional labeling maintained while official external LGU GIS data remains pending.

### FC5.4-UI — Setup Wizard Page UI Fix
- **Background Styling:** Reused the resident portal background via `<x-hall-background class="public-site-background antialiased">` on `/setup` and `/setup/{step}`.
- **Visual Design & Readability:** Modern topbar, frosted glass container cards (`bg-slate-900/75 border-slate-700/80 backdrop-blur-md`), high-contrast typography, and dark translucent footer.
- **Non-Invasive Architecture:** Preserved all 5 wizard steps, validation, data models, and backend onboarding logic intact.

### FC5.4 — Setup Guide (9-Step Post-Setup Flow & Readiness Widget)
- **Initial `/setup` Wizard (Steps 1–5, 5b):**
  - **Confirmed-on-Save:** Step 3 marks all 7 `barangay.*` profile settings as `is_confirmed = true` on save.
  - **Clean Defaults:** `RequiredDataSeeder` seeds `priority.*` and `voice.*` as confirmed technical defaults, excluded from the pending register and Setup Guide; `case_field_configs` is also excluded.
  - **Emergency Contacts & Referral Letter:** Resident `/report` hides emergency contacts without real numbers (`N/A`/blank), while staff views show a `Number missing` badge. Referral letters read `barangay.*` + `SignatoryResolver` and show the `DRAFT` watermark only when signatories or barangay profile settings are unconfirmed.
- **Post-Setup 9-Step Setup Guide (`/admin/setup-guide`):**
  - **Role-Gated & Resumable:** Restricted to administrators and staff with `settings.manage`; opens on the first incomplete step.
  - **Data-Derived Progress:** Completion for Steps 1–8 and the 3 readiness levels on Step 9 (*Ready for reports*, *Ready for clean documents*, *Ready for cases*) are computed strictly from real database state. Steps 1–3 (*Team*, *Signatories*, *Routing*) are required; Steps 4–8 (*Puroks & Boundaries*, *Partner Agencies*, *Emergency Contacts*, *Calendar*, *Katarungang Pambarangay*) are skippable and remain on the checklist.
  - **Scoped Confirmation:** Saving a step confirms (`is_confirmed = true`) only the records covered by that step. Legal KP items on Step 8 are marked `[CONFIRM WITH BARANGAY]` and require explicit confirmation.
- **Floating Readiness Widget (`x-ui.floating-setup-guide`) & Register Integration:**
  - **Shrunk Readiness Summary:** Displays the 3 readiness levels, step completion progress, and a `Continue setup` link to `/admin/setup-guide`, while retaining per-user `localStorage` expanded/dismissed persistence and `settings.manage` role gating.
  - **Topbar Badge & Dashboard Banner:** Topbar pending badge (`pending-badge.blade.php`) and Dashboard banner link directly into `/admin/setup-guide`.
  - **Advanced Register:** `/admin/settings/pending` remains the bulk confirmation register with per-item `"What this affects"` explanations.

---

## 2. Test Verification Evidence

Targeted suites executed after the latest edits:

1. **Setup Guide, Setup Wizard & Middleware Tests:**
   - `tests/Feature/Admin/SetupGuideTest.php`, `tests/Feature/Setup/SetupWizardTest.php`, `tests/Feature/SetupMiddlewareTest.php`
   - **Result:** 16 passed, 137 assertions.
   - `tests/Feature/Admin/FloatingSetupGuideTest.php`: 3 passed, 1 pre-existing failure (`test_setup_wizard_page_renders_with_resident_hall_background_classes` asserting `page-wrap` on `/setup/step1`).
2. **Distinct Numbering & Lifecycle Tests:**
   - `tests/Unit/NumberingServiceTest.php`, `tests/Feature/ComplaintToCaseDocketingTest.php`, `tests/Feature/FormalRecordsEndToEndLifecycleTest.php`
   - **Result:** 20 passed, 175 assertions.
3. **Fiscal Year Rollover & Management Tests:**
   - `tests/Feature/Admin/FiscalYearRolloverTest.php`, `tests/Feature/Admin/FiscalYearManagementTest.php`
   - **Result:** 7 passed, 43 assertions.
4. **Code Quality:**
   - Laravel Pint passed on all modified/created PHP files.
