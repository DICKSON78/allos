<?php

/*
 * The modules of the office, and what somebody may do in each. "open" is what lets a person into the module at all,
 * and "paths" are its addresses. The page Access shows this list, and administrators choose from it for a role or for one person.
 */
$modules = [
    'chat' => ['label' => 'Chat', 'icon' => 'ChatsCircle', 'open' => 'open.chat', 'paths' => ['chat']],
    'meetings' => ['label' => 'Meetings and calendar', 'icon' => 'CalendarBlank', 'open' => 'open.meetings', 'paths' => ['calendar', 'meetings', 'rooms']],
    'projects' => ['label' => 'Projects and tasks', 'icon' => 'Kanban', 'open' => 'open.projects', 'paths' => ['projects', 'my-tasks', 'tasks', 'project-time', 'workload', 'timer'],
        'permissions' => ['projects.create' => 'Start projects', 'projects.view-all' => 'See every project and the workload']],
    'people' => ['label' => 'Employees', 'icon' => 'UsersThree', 'open' => 'open.people', 'paths' => ['people', 'departments'],
        'permissions' => ['people.manage' => 'Employee files, departments, attendance and leave settings', 'users.manage' => 'Accounts and access']],
    'attendance' => ['label' => 'Attendance', 'icon' => 'ClockUser', 'open' => 'open.attendance', 'paths' => ['attendance', 'timesheets', 'schedule']],
    'leave' => ['label' => 'Leave', 'icon' => 'CalendarCheck', 'open' => 'open.leave', 'paths' => ['leave', 'leave-types', 'leave-adjustments'],
        'permissions' => ['leave.approve' => 'Approve leave, overtime and timesheets']],
    'overtime' => ['label' => 'Overtime', 'icon' => 'Timer', 'open' => 'open.overtime', 'paths' => ['overtime']],
    'recruitment' => ['label' => 'Recruitment', 'icon' => 'Briefcase', 'open' => 'careers.manage'],
    'payroll' => ['label' => 'Payroll', 'icon' => 'Money', 'open' => 'payroll.view', 'permissions' => ['payroll.manage' => 'Prepare payroll and salaries', 'payroll.approve' => 'Approve payroll, salaries and job offers']],
    'loans' => ['label' => 'Loans', 'icon' => 'Bank', 'open' => 'open.loans', 'paths' => ['loans']],
    'expenses' => ['label' => 'Expenses', 'icon' => 'Receipt', 'open' => 'open.expenses', 'paths' => ['expenses'], 'permissions' => ['spending.approve' => 'Approve expenses, purchases and bills, and see budgets']],
    'purchases' => ['label' => 'Purchases', 'icon' => 'ShoppingCart', 'open' => 'open.purchases', 'paths' => ['purchases']],
    'finance' => ['label' => 'Finance', 'icon' => 'Gauge', 'open' => 'finance.view', 'permissions' => ['finance.manage' => 'Invoices, bills, payments, purchase orders and suppliers']],
    'sales' => ['label' => 'Sales and clients', 'icon' => 'Funnel', 'open' => 'crm.manage', 'permissions' => ['crm.admin' => 'Set up sales: pipelines, fields, import, putting duplicates together']],
    'contracts' => ['label' => 'Contracts', 'icon' => 'Signature', 'open' => 'contracts.view', 'paths' => ['contracts', 'contract-templates'], 'permissions' => ['contracts.approve' => 'Approve and sign contracts']],
    'documents' => ['label' => 'Documents', 'icon' => 'Folder', 'open' => 'open.documents', 'paths' => ['documents', 'folders'], 'permissions' => ['documents.manage' => 'Folders and all documents']],
    'assets' => ['label' => 'Assets and equipment', 'icon' => 'Laptop', 'open' => 'open.assets', 'paths' => ['assets', 'my-equipment', 'asset-requests', 'asset-assignments'], 'permissions' => ['assets.manage' => 'Asset register, stock, audits and deliveries']],
    'reception' => ['label' => 'Reception', 'icon' => 'IdentificationCard', 'open' => 'open.visitors', 'paths' => ['visitors'], 'permissions' => ['reception.manage' => 'Work at the front desk']],
    'support' => ['label' => 'Support', 'icon' => 'Lifebuoy', 'open' => 'open.support', 'paths' => ['support'], 'permissions' => ['support.manage' => 'See and answer all tickets, reports and settings']],
    'office' => ['label' => 'Office', 'icon' => 'Buildings', 'open' => null, 'permissions' => ['office.manage' => 'Announcements, meeting rooms and chat groups']],
    'website' => ['label' => 'Website', 'icon' => 'Globe', 'open' => 'content.manage'],
    'reports' => ['label' => 'Reports', 'icon' => 'ChartLineUp', 'open' => 'reports.view'],
    'audit' => ['label' => 'Audit log', 'icon' => 'ClipboardText', 'open' => 'audit.view', 'paths' => ['audit']],
    'settings' => ['label' => 'Settings', 'icon' => 'GearSix', 'open' => 'settings.manage'],
];
$permissions = array_values(array_filter(array_merge(...array_map(fn ($m) => [$m['open'], ...array_keys($m['permissions'] ?? [])], array_values($modules)))));
$everybody = array_values(array_filter($permissions, fn ($p) => str_starts_with($p, 'open.')));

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

    // Who has to sign in with a code from the phone too: "nobody", "sensitive" (whoever holds one of the permissions
    // below) or "everybody". Administrators change it on the page System, Security.
    'two_factor' => env('TWO_FACTOR', 'sensitive'),
    'sensitive' => ['users.manage', 'settings.manage', 'audit.view', 'people.manage', 'payroll.view', 'finance.view', 'spending.approve'],

    // Copies of the data and the files. The programs of MariaDB or MySQL are looked for in the usual places.
    'backup' => [
        'path' => env('BACKUP_PATH', storage_path('backups')),
        'programs' => env('DB_PROGRAMS', '/opt/lampp/bin'),
        'check_database' => env('BACKUP_CHECK_DATABASE'),
        'time' => '02:00', 'keep_days' => 14, 'keep_months' => 6,
    ],

    // How long the logs are kept, in months.
    // Wrong passwords or codes within an hour, and how many minutes to wait after that. System > Login changes them.
    'login' => ['login_account_tries' => 8, 'login_address_tries' => 20, 'login_minutes' => 30],

    'keep' => ['audits' => 60, 'sign_ins' => 12, 'errors' => 6],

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
        // Percent that a candidate needs in the assessment of the department.
        'pass_mark' => 50,
        'criteria' => ['Skills for the job', 'Experience', 'Communication', 'Problem solving', 'Working with others'],
        'emails' => [
            'received' => ['subject' => 'We received your application: :job', 'body' => "Dear :name,\n\nThank you for applying for the position of :job at :company. We have received your application and CV. We will contact you if we would like to talk with you."],
            'interview' => ['subject' => 'Interview for the position of :job', 'body' => "Dear :name,\n\nWe would like to meet you for an interview for the position of :job at :company. The details are below. Please answer this email to confirm, or if you need another time."],
            'more' => ['subject' => 'Your application: :job', 'body' => "Dear :name,\n\nThank you for your application for the position of :job. Before we continue, please send us:\n\n- "],
            'rejected' => ['subject' => 'Your application: :job', 'body' => "Dear :name,\n\nThank you for your interest in the position of :job and for the time you gave us. We have decided not to continue with your application this time. We wish you all the best, and you are welcome to apply again for other positions at :company."],
        ],
    ],

    // Help for clients. The times are working minutes to the first answer and to the solution, for each priority.
    'support' => [
        'times' => ['urgent' => [60, 480], 'high' => [240, 1440], 'medium' => [480, 2400], 'low' => [960, 4800]],
        // Starting values. Support > Settings changes them. The password of the mailbox is kept apart, encrypted.
        'settings' => [
            'support_email' => null, 'support_from' => '08:00', 'support_until' => '17:00', 'support_days' => '1,2,3,4,5', 'support_close_days' => '5',
            'mailbox_on' => '0', 'mailbox_since' => null, 'imap_host' => null, 'imap_port' => '993', 'imap_username' => null, 'imap_folder' => 'INBOX',
        ],
        // What people outside may attach.
        'files' => 'jpg,jpeg,png,gif,webp,heic,pdf,doc,docx,xls,xlsx,ppt,pptx,odt,ods,csv,txt,log,zip,mp3,m4a,mp4,mov',
        'replies' => [
            ['title' => 'We are looking into it', 'body' => "Dear :name,\n\nThank you for telling us. We are looking into it and will write to you as soon as we know more."],
            ['title' => 'Please send more details', 'body' => "Dear :name,\n\nTo find the cause we need a little more from you:\n\n- What did you do just before it happened?\n- What did you see on the screen? A picture helps.\n- Does it happen every time, and to other people too?"],
            ['title' => 'It is solved', 'body' => "Dear :name,\n\nThis is solved now. Please try it again, and answer this message if anything is still not right."],
        ],
    ],

    'crm' => [
        // Starting values. Sales > Set up changes them. The password of the mailbox is kept apart, encrypted.
        'settings' => [
            'sales_email' => null, 'sales_mailbox_on' => '0', 'sales_mailbox_since' => null, 'sales_imap_host' => null, 'sales_imap_port' => '993', 'sales_imap_username' => null, 'sales_imap_folder' => 'INBOX',
            // Mail servers of a hosting package stop everything when too much goes out in an hour.
            'campaign_per_hour' => '100',
        ],
        'templates' => [
            ['name' => 'Thank you for writing to us', 'subject' => 'Your question to {company}', 'body' => "Dear {first_name|Sir or Madam},\n\nThank you for writing to us. I would like to understand what you need, so that we can propose the right thing.\n\nWhen would a call of 15 minutes suit you this week?"],
            ['name' => 'After a demo', 'subject' => 'Thank you for your time', 'body' => "Dear {first_name|Sir or Madam},\n\nThank you for your time today. As agreed, we will now prepare a proposal for {organization|you}.\n\nIf you think of another question, just answer this email."],
            ['name' => 'What do you think of our quotation?', 'subject' => 'Our quotation', 'body' => "Dear {first_name|Sir or Madam},\n\nA few days ago we sent you our quotation. Have you had time to look at it?\n\nI am happy to explain any part of it, or to change what does not fit."],
        ],
        'scores' => [
            ['name' => 'Gave a phone number', 'points' => 10, 'rules' => [['field' => 'phone', 'op' => 'filled', 'value' => null]]],
            ['name' => 'Came through somebody we know', 'points' => 20, 'rules' => [['field' => 'source', 'op' => 'is', 'value' => 'referral']]],
            ['name' => 'Answered an email', 'points' => 25, 'rules' => [['field' => 'answered', 'op' => 'yes', 'value' => null]]],
            ['name' => 'Is worth more than TZS 5,000,000', 'points' => 20, 'rules' => [['field' => 'value', 'op' => 'more', 'value' => 5000000]]],
            ['name' => 'Is with us for more than 60 days', 'points' => -20, 'rules' => [['field' => 'created', 'op' => 'older_than', 'value' => 60]]],
        ],
        'sequences' => [
            ['name' => 'Enquiry from the website', 'auto' => true, 'rules' => [['field' => 'source', 'op' => 'is', 'value' => 'website']], 'steps' => [
                ['kind' => 'email', 'wait_days' => 0, 'subject' => 'Your question to {company}', 'body' => "Dear {first_name|Sir or Madam},\n\nThank you for writing to us. We have read your message and will call you soon.\n\nIs there a time that suits you best?"],
                ['kind' => 'call', 'wait_days' => 1, 'subject' => 'Call {name}'],
                ['kind' => 'email', 'wait_days' => 3, 'subject' => 'Can we still help you?', 'body' => "Dear {first_name|Sir or Madam},\n\nWe have not been able to speak yet. If you still need help, just answer this email and tell us when we may call."],
            ]],
        ],
    ],

    // Starting values of the rules for buying. Finance changes them on the page Purchases, Report.
    // Without "quotes_from" there is no smallest number of offers.
    'purchasing' => ['quotes' => '3', 'quotes_from' => null, 'order_terms' => "Please write our order number on the delivery note and on the invoice.\nWe pay for goods that were delivered and accepted."],

    // What the "from" of an approval level is counted in. Kinds of requests without an entry have no size.
    'approval_units' => ['leave' => 'days', 'overtime' => 'hours', 'expense' => 'TZS', 'purchase' => 'TZS', 'order' => 'TZS', 'bill' => 'TZS', 'loan' => 'TZS', 'payroll' => 'TZS', 'offer' => 'TZS', 'contract' => 'TZS'],

    // The usual levels in a company. A suggestion on the page Approval levels, not in force until somebody saves it.
    'approval_levels' => [
        'leave' => [['name' => 'Manager', 'kind' => 'manager'], ['name' => 'Human resources', 'kind' => 'role', 'role' => 'HR']],
        'overtime' => [['name' => 'Manager', 'kind' => 'manager']],
        'correction' => [['name' => 'Manager', 'kind' => 'manager']],
        'expense' => [['name' => 'Manager', 'kind' => 'manager'], ['name' => 'Finance', 'kind' => 'role', 'role' => 'Finance'], ['name' => 'Director', 'kind' => 'role', 'role' => 'Director', 'min_size' => 1000000, 'signature' => true]],
        'purchase' => [['name' => 'Manager', 'kind' => 'manager'], ['name' => 'Finance', 'kind' => 'role', 'role' => 'Finance'], ['name' => 'Director', 'kind' => 'role', 'role' => 'Director', 'min_size' => 5000000, 'signature' => true]],
        'order' => [['name' => 'Manager', 'kind' => 'role', 'role' => 'Manager'], ['name' => 'Director', 'kind' => 'role', 'role' => 'Director', 'min_size' => 5000000, 'signature' => true]],
        'bill' => [['name' => 'Manager', 'kind' => 'role', 'role' => 'Manager'], ['name' => 'Director', 'kind' => 'role', 'role' => 'Director', 'min_size' => 5000000, 'signature' => true]],
        'loan' => [['name' => 'Human resources', 'kind' => 'role', 'role' => 'HR'], ['name' => 'Director', 'kind' => 'role', 'role' => 'Director', 'signature' => true]],
        'payroll' => [['name' => 'Finance', 'kind' => 'role', 'role' => 'Finance'], ['name' => 'Director', 'kind' => 'role', 'role' => 'Director', 'signature' => true]],
        'offer' => [['name' => 'Director', 'kind' => 'role', 'role' => 'Director', 'signature' => true]],
        'contract' => [['name' => 'Director', 'kind' => 'role', 'role' => 'Director', 'signature' => true]],
        'equipment' => [['name' => 'Manager', 'kind' => 'manager'], ['name' => 'Equipment desk', 'kind' => 'permission']],
    ],

    'modules' => $modules,
    'permissions' => $permissions,

    // What a new installation starts with. Administrators change roles and add new ones on the page Access.
    // Admin always has everything.
    'roles' => [
        'Admin' => ['*'],
        'Director' => [...$everybody, 'finance.view', 'leave.approve', 'spending.approve', 'projects.view-all', 'reports.view', 'payroll.view', 'payroll.approve', 'audit.view', 'contracts.view', 'contracts.approve'],
        'Manager' => [...$everybody, 'leave.approve', 'spending.approve', 'crm.manage', 'crm.admin', 'contracts.view', 'projects.create', 'projects.view-all', 'content.manage', 'careers.manage', 'office.manage', 'reception.manage', 'documents.manage', 'reports.view', 'support.manage'],
        'HR' => [...$everybody, 'people.manage', 'careers.manage', 'leave.approve', 'documents.manage', 'assets.manage', 'office.manage', 'reception.manage', 'reports.view', 'payroll.view', 'payroll.manage'],
        'Finance' => [...$everybody, 'finance.view', 'contracts.view', 'finance.manage', 'spending.approve', 'assets.manage', 'reports.view', 'payroll.view', 'payroll.manage'],
        'Receptionist' => [...$everybody, 'reception.manage'],
        'Staff' => $everybody,
    ],
];
