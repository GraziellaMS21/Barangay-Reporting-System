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
- **Numbering Schemes:** Dynamic format tokens (`{YEAR}`, `{MM}`, `{SEQ:N}`) for complaints, concerns, and cases with validation, collision prevention, and sequence atomicity. Reconciled test payloads to include `complaint_format`.

### FC5.3 — Purok and GIS Administration
- **Purok Management:** CRUD operations, boundary association, reference integrity, and active status toggling.
- **Boundary Management:** GeoJSON upload, polygon topology validation, versioning, atomic activation, and rollback to historical sets without mixed active versions.
- **Provisional GIS Provenance:** Fallback mechanisms and provisional labeling maintained while official external LGU GIS data remains pending.

### FC5.4-UI — Setup Wizard Page UI Fix
- **Background Styling:** Reused the resident portal background via `<x-hall-background class="public-site-background antialiased">` on `/setup` and `/setup/{step}`.
- **Visual Design & Readability:** Modern topbar, frosted glass container cards (`bg-slate-900/75 border-slate-700/80 backdrop-blur-md`), high-contrast typography, and dark translucent footer.
- **Non-Invasive Architecture:** Preserved all 5 wizard steps, validation, data models, and backend onboarding logic intact.

### FC5.4 — Setup Guide (Floating Walkthrough Widget)
- **Bottom-Right Collapsible Widget (`x-ui.floating-setup-guide`):**
  - **Collapsed State:** Displays a fixed bottom-right pill showing unconfirmed item count (e.g., "3 pending confirmations") or "Setup Complete (All Confirmed)" with a pulsing indicator.
  - **Expanded State:** Interactive card showing overall progress percentage, active baseline category details (Settings, Positions, Signatories, CaseTypes, Destinations, Templates), direct section management links, and anchors to `#group-{id}` on the register.
  - **State Persistence:** Remembers collapsed/expanded and dismissed states per authenticated user in `localStorage` (`setup_guide_expanded_{id}` and `setup_guide_dismissed_{id}`).
  - **Header Badge Sync:** Topbar pending badge (`pending-badge.blade.php`) dispatches `open-setup-guide` custom event to toggle the floating guide.
  - **Non-Blocking:** Unobtrusive layout (`z-40`, pointer-events management) that lets administrators work normally on the page underneath.
  - **Register Integration:** Retains `/admin/settings/pending` unchanged as the authoritative bulk confirmation register, with a prominent "View all pending confirmations" button in the widget.
  - **Role-Gated Access:** Restricted to users with `settings.manage` permission or administrator tier.

---

## 2. Test Verification Evidence

All relevant test suites executed green with zero failures:

1. **Floating Setup Guide Feature Tests:**
   - `tests/Feature/Admin/FloatingSetupGuideTest.php`
   - **Result:** 4 passed, 17 assertions.
   - Covers: rendering with pending items, staff authorization restriction, zero-pending complete state, and setup wizard hall background layout.

2. **Setup Wizard & Middleware Tests:**
   - `tests/Feature/Setup/SetupWizardTest.php` & `tests/Feature/SetupMiddlewareTest.php`
   - **Result:** 11 passed, 41 assertions.

3. **Admin Feature Test Suite:**
   - `tests/Feature/Admin` (full suite across personnel, numbering, categories, offices, GIS, settings, and routing)
   - **Result:** 67 passed, 314 assertions.

4. **Code Quality:**
   - Laravel Pint formatting executed and clean across all touched files.
