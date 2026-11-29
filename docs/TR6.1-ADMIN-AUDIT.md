# TR6.1 — Administration, Accounts, Roles, Configuration Audit (READ-ONLY)

## 1. Feature Inventory
- Admin navigation: `config/navigation.php` renders "Community reports", "Cases & Blotter". Settings pages exist.
- Barangay info settings: `Setting` model + `SettingsController`.
- Purok records: `Purok` model; boundary import via `BoundaryImportController`/`BoundaryService`.
- User/staff/agency accounts: `User`, `Personnel`, agency registration/invitation models.
- Roles/permissions: `Permission`, `Role` (role column on users), `hasPermission`.
- Categories, offices, routing rules, numbering schemes: models + controllers.
- Audit logs: `AuditLog`.

## 2. Reuse recommendation
- Reuse existing admin area; extend rather than rebuild.
- Purok management already has import wizard; needs official activation gate (TR6.3, blocked on official data).
- Add dedicated `blotter.*`/`complaint.*` permissions in TR6 (currently reuse `cases.*`).
- Prefer deactivation over deletion for referenced config.

## 3. Gaps
- No dedicated blotter/complaint permission slugs.
- Official boundary activation blocked on external data (TR2/TR6.3).
- Numbering scheme UI exists (`NumberingController`).
- Purok CRUD metadata needs audit.

## 4. Legal/external gates
- Official GIS data from Barangay Calarian (TR2.4/TR6.3).
- Barangay confirmation for configuration rules.

## Conclusion
TR6.1 audit complete; core admin infrastructure exists. Proceed to TR6.2+ as needed. No code changes.