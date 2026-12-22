<?php

return [
    // Starting values. Administrators change them under Office > Settings.
    'company' => [
        'name' => 'Allos Company Limited',
        'email' => 'info@allos.co.tz',
        'phone' => '+255 625 460 081',
        'address' => "Victoria Noble Center, 4th Floor,\nNew Bagamoyo Road,\nDar es Salaam, Tanzania",
        'leads_email' => env('LEADS_EMAIL', 'info@allos.co.tz'),
        'tin' => null, 'vrn' => null, 'bank_details' => null,
        'linkedin' => null, 'instagram' => null, 'facebook' => null, 'youtube' => null,
    ],
    'currency' => env('DEFAULT_CURRENCY', 'TZS'),
    'currencies' => ['TZS', 'USD'],
    'max_upload_kb' => 20480,

    'permissions' => [
        'users.manage', 'people.manage', 'leave.approve',
        'finance.manage', 'spending.approve',
        'crm.manage', 'projects.create', 'projects.view-all',
        'assets.manage', 'documents.manage', 'content.manage', 'careers.manage',
        'office.manage', 'reports.view', 'settings.manage',
        'payroll.view', 'payroll.manage', 'payroll.approve',
    ],

    // Admin always receives every permission.
    'roles' => [
        'Admin' => ['*'],
        'Director' => ['leave.approve', 'spending.approve', 'projects.view-all', 'reports.view', 'payroll.view', 'payroll.approve'],
        'Manager' => ['leave.approve', 'spending.approve', 'crm.manage', 'projects.create', 'projects.view-all', 'content.manage', 'careers.manage', 'office.manage', 'documents.manage', 'reports.view'],
        'HR' => ['people.manage', 'careers.manage', 'leave.approve', 'documents.manage', 'assets.manage', 'office.manage', 'reports.view', 'payroll.view', 'payroll.manage'],
        'Finance' => ['finance.manage', 'spending.approve', 'assets.manage', 'reports.view', 'payroll.view', 'payroll.manage'],
        'Staff' => [],
    ],
];
