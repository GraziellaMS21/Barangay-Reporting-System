<?php

return [
    'presets' => [
        'staff_full' => [
            'label' => 'Full Barangay Staff',
            'description' => 'Standard staff access across cases, reports, personnel, and referrals without confidential case access or system backups.',
            'permissions' => [
                'settings.manage',
                'fiscal_year.manage',
                'templates.manage',
                'personnel.manage',
                'users.manage',
                'reports.view',
                'reports.assign',
                'reports.log_phone',
                'reports_center.view',
                'reports_center.export',
                'cases.view',
                'cases.create',
                'cases.edit',
                'cases.summons',
                'cases.escalate',
                'agencies.manage',
                'referrals.manage',
                'dashboard.view',
                'audit.view',
            ],
        ],
        'intake_desk_officer' => [
            'label' => 'Intake Desk Officer',
            'description' => 'Front-desk officer: reviews and assigns resident concerns, logs phone reports, records walk-in Blotter entries and Complaints, and manages referrals. No user, settings, personnel, audit, or confidential-case access.',
            'permissions' => [
                'reports.view',
                'reports.assign',
                'reports.log_phone',
                'referrals.manage',
                'cases.view',
                'cases.create',
                'cases.edit',
                'dashboard.view',
            ],
        ],
        'office_staff' => [
            'label' => 'Office Staff (Concern Follow-through)',
            'description' => 'Staff member of an internal barangay office (for example Infrastructure or Sanitation) who is assigned concerns for follow-through. Views the concern queue and dashboard only; no formal-record, user, settings, or audit access.',
            'permissions' => [
                'reports.view',
                'dashboard.view',
            ],
        ],
        'case_encoder' => [
            'label' => 'Case Encoder / Lupon Clerk',
            'description' => 'Filing, editing, and managing summons and hearings for non-confidential cases.',
            'permissions' => [
                'cases.view',
                'cases.create',
                'cases.edit',
                'cases.summons',
                'dashboard.view',
            ],
        ],
        'blotter_officer' => [
            'label' => 'Blotter Officer',
            'description' => 'Dedicated officer recording incident blotters, walk-in events, and official extracts without Lupon hearing powers.',
            'permissions' => [
                'cases.view',
                'cases.create',
                'cases.edit',
                'dashboard.view',
            ],
        ],
        'reports_analyst' => [
            'label' => 'Reports Analyst',
            'description' => 'Access to view and export reports from the Reports Center and Dashboard.',
            'permissions' => [
                'reports_center.view',
                'reports_center.export',
                'dashboard.view',
            ],
        ],
        'case_reviewer' => [
            'label' => 'Case Reviewer (Peace & Order / VAWC / BCPC)',
            'description' => 'Reviewing all dispute cases including confidential cases, reports, and dashboard metrics.',
            'permissions' => [
                'cases.view',
                'cases.view_confidential',
                'reports.view',
                'reports_center.view',
                'dashboard.view',
            ],
        ],
        'vaw_focal' => [
            'label' => 'VAW Focal Person / Desk Officer',
            'description' => 'Dedicated access to dispute cases including confidential domestic violence cases, community reports, and reporting analytics.',
            'permissions' => [
                'cases.view',
                'cases.view_confidential',
                'reports.view',
                'reports_center.view',
                'dashboard.view',
            ],
        ],
        'minor_kagawad' => [
            'label' => 'Kagawad Handling Disputes with Minors (BCPC)',
            'description' => 'Access to review cases involving minors and child protection disputes with dashboard analytics.',
            'permissions' => [
                'cases.view',
                'cases.view_confidential',
                'dashboard.view',
            ],
        ],
    ],
];
