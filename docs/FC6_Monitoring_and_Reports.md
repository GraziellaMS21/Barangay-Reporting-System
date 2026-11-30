# FC6 — Monitoring, Reports Center and Analytics

> Back to [Overview](TASKS.md)

**Related:** TR8 · Part 2-E
**Goal:** Accurate counts, a reliable Reports Center (printable and exportable official reports), and a new Analytics tab for visual insights.
**Status:** Completed

| Task | Description | Status |
|---|---|---|
| FC6.1 | Dashboard statistics | Completed |
| FC6.2 | Reports Center — report coverage and filters | Completed |
| FC6.3 | Reports Center — exports, printing and data reconciliation | Completed |
| FC6.4 | Analytics tab (new) | Completed |

---

## 1. Summary of Deliverables & Implemented Changes

### FC6.1 — Dashboard Statistics
- **Metric Reconciliation:** Verified separate concern, blotter, complaint, case, and referral counts.
- **Filter Panel & Error Handling:** Verified date range, category, status, purok, and emergency filter controls with snapshot timestamps and user error reporting.
- **Role-Based Workload Tables:** Priority & overdue action queues, pending duplicates, and external referrals needing attention with strict role-gating.
- **Resolved UI Artifacts:** Restored layout integrity for `admin.dashboard` and reconciled `Secretary Dashboard · Case Operations` heading.

### FC6.2 & FC6.3 — Reports Center (Coverage, Filters, Exports & Reconciliation)
- **Official Reports Catalog:** 11 canonical templates (`kp_accomplishment`, `case_summary`, `purok_category_matrix`, `blotter_register`, `complaint_intake_summary`, `problem_reports_summary`, `referral_register`, `audit_activity`, `summons_log`, `personnel_list`, `year_over_year`).
- **Official Status Integrity:** Maintained `DRAFT: Unconfirmed` badges across statutory compliance exports pending final barangay resolution.
- **Export & Security Pipeline:** Verified CSV, Excel (XLSX via OpenSpout), PDF (via DomPDF), and Print formats with formula injection escaping (prefixing `=`, `+`, `-`, `@` with `'`).
- **Generation History:** Logged report generations and downloads with metadata and audit trails in `GeneratedReport` and `AuditLog`.

### FC6.4 — Analytics Tab (New)
- **Cohesive Reports & Analytics Area:** Embedded clean sub-navigation tabs (`Official Reports` | `Visual Analytics`) across the Reports Center and added `Analytics` (`admin.reports-center.analytics`) to the navigation menu under `Reports & Analytics`.
- **Query & Status Definition Consistency:** Built `AnalyticsService` using the exact same underlying queries, date definitions, and status enums as the Dashboard and Reports Center so metrics never diverge.
- **Six Core Visual & Tabular Views:**
  1. **Volume Over Time:** Period trends (by week or month) comparing concerns, blotters, complaints, and barangay cases.
  2. **Concerns by Category & Status:** Category breakdown with open vs resolved counts and status pipeline indicators.
  3. **Distribution by Purok:** Cross-tabulation of concerns, blotters, complaints, and cases per Purok, with **Unknown / Unverified Location** explicitly tabulated and charted. Direct link to official report `Concerns and Formal Records by Purok`.
  4. **Resolution Performance:** Average concern resolution hours/days (calculated only from timestamped closures), closure rate percentage, open concerns pipeline, and formal case settlement durations.
  5. **Referral Follow-up:** External agency referral statuses, overdue SLA follow-up counter, and top referred partner agencies. Direct link to official report `External Referrals Register`.
  6. **Personnel Workload:** Active assigned concerns and formal records per staff member, with an explicit unassigned queue alert.
- **Export & Print Capabilities:**
  - One-click CSV export (`admin.reports-center.analytics.export`) with applied filters, notice headers, formula injection safeguards, and audit logging.
  - Printable layout (`analytics-print.blade.php`) formatted for standard A4 paper with printer-friendly styling.
- **Advisory & Provenance Labels:** Clear indicators marking visual analytics as decision support, provisional GIS boundary provenance, and AI classifications as advisory.
- **Role-Based Access:** Restricted to users with `reports_center.view` (and `reports_center.export` for downloads) or administrator privileges.

---

## 2. Test Verification Evidence

All related test suites pass with zero failures:

1. **FC6 Comprehensive Feature Test Suite:**
   - `tests/Feature/Admin/MonitoringAndReportsCenterAnalyticsTest.php`
   - **Result:** 6 passed, 57 assertions.
   - Covers: Dashboard metric verification, Reports Center catalog with tabs, Analytics all 6 views with explicit unknown Purok, CSV export formula escaping, print view rendering, and access control denial.

2. **Reports Center Suite:**
   - `tests/Feature/People/ReportsCenterTest.php`
   - **Result:** 8 passed, 118 assertions.
   - Covers: Catalog rendering, confidential case masking, filter applications, CSV/Excel formula escaping, print views, PDF export, generated history, and download audit logs.

3. **Dashboard Test Suites:**
   - `tests/Feature/DashboardControllerTest.php` (11 passed, 74 assertions)
   - `tests/Feature/StaffDashboardTest.php` & `tests/Feature/CaseActions/SecretaryDashboardTest.php` (5 passed, 58 assertions)

4. **Full Admin Feature Test Suite:**
   - `tests/Feature/Admin`
   - **Result:** 73 passed, 371 assertions.

5. **Code Styling:**
   - Laravel Pint linter executed and verified clean.
