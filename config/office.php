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

    // Calls go straight between browsers. STUN tells a browser its own public address.
    // A TURN server carries the call when an office or phone network blocks direct connections.
    'calls' => [
        'stun' => env('STUN_URL', 'stun:stun.l.google.com:19302'),
        'turn' => env('TURN_URL'), 'turn_username' => env('TURN_USERNAME'), 'turn_password' => env('TURN_PASSWORD'),
    ],

    // Usual leave in mainland Tanzania, from the Employment and Labour Relations Act as amended in 2025.
    // Only the starting values: HR changes them on the Leave page.
    'leave' => [
        ['name' => 'Annual leave', 'days' => 28, 'calendar_days' => true, 'accrues' => true, 'note' => 'Calendar days, so weekends and holidays count.'],
        ['name' => 'Sick leave, full pay', 'days' => 63, 'calendar_days' => true, 'cycle_years' => 3, 'note' => 'The first 63 days in 3 years. Attach the medical certificate.'],
        ['name' => 'Sick leave, half pay', 'days' => 63, 'calendar_days' => true, 'cycle_years' => 3, 'pay_percent' => 50, 'note' => 'The next 63 days, after the days with full pay are used. Attach the medical certificate.'],
        ['name' => 'Maternity leave', 'days' => 84, 'calendar_days' => true, 'cycle_years' => 3, 'note' => 'HR adds 16 days for twins or more, and the missing weeks up to week 40 after an early birth.'],
        ['name' => 'Paternity leave', 'days' => 3, 'note' => 'Within 7 days of the birth. HR adds 4 days after an early birth.'],
        ['name' => 'Compassionate leave', 'days' => 4, 'note' => 'Illness or death of a child, or death of a close relative.'],
        ['name' => 'Unpaid leave', 'days' => 30, 'calendar_days' => true, 'pay_percent' => 0, 'note' => 'Personal emergency, disaster or family crisis.'],
    ],

    // First lines of the list for somebody who joins or leaves. HR can change each list afterwards.
    'joining' => ['Sign the contract', 'Collect ID, TIN and NSSF numbers', 'Add bank and pay details', 'Give access and email', 'Hand over equipment', 'Introduce to the team', 'Explain policies and safety'],
    'leaving' => ['Receive the resignation or end the contract', 'Hand work over to a colleague', 'Return equipment', 'Settle loans and expenses', 'Pay final salary and leave days', 'Exit interview', 'Turn off access', 'Give the certificate of service'],

    // Hiring. Each vacancy can have its own list of what interviewers give points for.
    'recruitment' => [
        'criteria' => ['Skills for the job', 'Experience', 'Communication', 'Problem solving', 'Working with others'],
        'emails' => [
            'received' => ['subject' => 'We received your application: :job', 'body' => "Dear :name,\n\nThank you for applying for the position of :job at :company. We have received your application and CV. We will contact you if we would like to talk with you."],
            'interview' => ['subject' => 'Interview for the position of :job', 'body' => "Dear :name,\n\nWe would like to meet you for an interview for the position of :job at :company. The details are below. Please answer this email to confirm, or if you need another time."],
            'more' => ['subject' => 'Your application: :job', 'body' => "Dear :name,\n\nThank you for your application for the position of :job. Before we continue, please send us:\n\n- "],
            'rejected' => ['subject' => 'Your application: :job', 'body' => "Dear :name,\n\nThank you for your interest in the position of :job and for the time you gave us. We have decided not to continue with your application this time. We wish you all the best, and you are welcome to apply again for other positions at :company."],
        ],
    ],

    'permissions' => [
        'users.manage', 'people.manage', 'leave.approve',
        'finance.view', 'finance.manage', 'spending.approve',
        'crm.manage', 'projects.create', 'projects.view-all',
        'assets.manage', 'documents.manage', 'content.manage', 'careers.manage',
        'office.manage', 'reports.view', 'settings.manage',
        'payroll.view', 'payroll.manage', 'payroll.approve',
    ],

    // Admin always receives every permission.
    'roles' => [
        'Admin' => ['*'],
        'Director' => ['finance.view', 'leave.approve', 'spending.approve', 'projects.view-all', 'reports.view', 'payroll.view', 'payroll.approve'],
        'Manager' => ['leave.approve', 'spending.approve', 'crm.manage', 'projects.create', 'projects.view-all', 'content.manage', 'careers.manage', 'office.manage', 'documents.manage', 'reports.view'],
        'HR' => ['people.manage', 'careers.manage', 'leave.approve', 'documents.manage', 'assets.manage', 'office.manage', 'reports.view', 'payroll.view', 'payroll.manage'],
        'Finance' => ['finance.view', 'finance.manage', 'spending.approve', 'assets.manage', 'reports.view', 'payroll.view', 'payroll.manage'],
        'Staff' => [],
    ],
];
