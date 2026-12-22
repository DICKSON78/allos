<?php

return [
    'leads_email' => env('LEADS_EMAIL', 'info@allos.co.tz'),
    'currency' => env('DEFAULT_CURRENCY', 'TZS'),
    'currencies' => ['TZS', 'USD'],
    'max_upload_kb' => 20480,

    'permissions' => [
        'users.manage', 'people.manage', 'leave.approve',
        'finance.manage', 'spending.approve',
        'crm.manage', 'projects.create', 'projects.view-all',
        'assets.manage', 'documents.manage', 'content.manage', 'careers.manage',
        'office.manage', 'reports.view',
    ],

    // Admin always receives every permission.
    'roles' => [
        'Admin' => ['*'],
        'Manager' => ['leave.approve', 'spending.approve', 'crm.manage', 'projects.create', 'projects.view-all', 'content.manage', 'careers.manage', 'office.manage', 'documents.manage', 'reports.view'],
        'HR' => ['people.manage', 'careers.manage', 'leave.approve', 'documents.manage', 'assets.manage', 'office.manage', 'reports.view'],
        'Finance' => ['finance.manage', 'spending.approve', 'assets.manage', 'reports.view'],
        'Staff' => [],
    ],
];
