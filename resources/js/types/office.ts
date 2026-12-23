export type Person = { id: number; name: string };
export type Option = { id: number | string; name: string };

export type Paginated<T> = {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    total: number;
    last_page: number;
};

export type Attachment = {
    id: number;
    name: string;
    mime: string | null;
    size: number;
    version?: number;
    created_at?: string;
    user?: Person | null;
};

export type Approval = {
    id: number;
    decision: string;
    comment: string | null;
    level?: string | null;
    decider: Person;
};

/** One level of a request. */
export type ApprovalStep = { id: number; name: string; status: string };

export type Label = { id: number; name: string; color: string };
export type TaskLink = {
    id: number;
    number: number;
    title: string;
    status: string;
};

export type Sprint = {
    id: number;
    name: string;
    goal: string | null;
    starts_on: string;
    ends_on: string;
    status: string;
    total_count: number;
    done_count: number;
};

export type Task = {
    id: number;
    project_id: number;
    number: number;
    title: string;
    description: string | null;
    status: string;
    priority: string;
    due_on: string | null;
    assignee_id: number | null;
    milestone_id: number | null;
    sprint_id: number | null;
    parent_id: number | null;
    kind: string;
    starts_on: string | null;
    estimate_minutes: number;
    repeats: string | null;
    completed_at: string | null;
    parent?: { id: number; number: number; title: string } | null;
    labels?: Label[];
    blockers?: TaskLink[];
    logged_minutes?: number | string | null;
    assignee?: Person | null;
    milestone?: { id: number; name: string } | null;
    project?: { id: number; name: string; key: string };
    comments_count?: number;
    checklist_count?: number;
    checklist_done_count?: number;
};

export type Meeting = {
    id: number;
    title: string;
    agenda: string | null;
    minutes: string | null;
    link: string | null;
    room_id: number | null;
    organizer_id: number;
    starts_at: string;
    ends_at: string;
    room: { id: number; name: string } | null;
    organizer: Person;
    attendees: Attendee[];
    interview?: { id: number } | null;
    series: string | null;
    minutes_sent_at: string | null;
};

export type Attendee = Person & {
    pivot: {
        answer: 'yes' | 'maybe' | 'no' | null;
        note: string | null;
        attended: boolean | number | null;
    };
};

export type Room = {
    id: number;
    name: string;
    capacity: number | null;
    location: string | null;
};

/** Sums over the payslips. They are null while a payroll has no payslips. */
export type PayrollAmounts<T = number> = Record<
    | 'basic'
    | 'gross'
    | 'taxable'
    | 'pensionable'
    | 'paye'
    | 'nssf_employee'
    | 'nssf_employer'
    | 'wcf'
    | 'heslb'
    | 'other_deductions'
    | 'net',
    T
>;

export type PayrollRun = PayrollAmounts<number | null> & {
    id: number;
    month: string;
    status: string;
    sdl: number;
    paid_on: string | null;
    payment_reference: string | null;
    note: string | null;
    calculated_at: string | null;
    prepared_by: number;
    payslips_count: number;
    preparer: Person;
    approver: Person | null;
    approved_at: string | null;
    warnings?:
        | { user_id: number; name: string; message: string; blocks: boolean }[]
        | null;
    activities?: OfficeActivity[];
};

export type OfficeActivity = {
    id: number;
    description: string;
    created_at: string;
    user: Person | null;
};

export type PayLine = {
    type: 'earning' | 'deduction';
    name: string;
    amount: number;
    loan_id?: number;
};

export type Payslip = PayrollAmounts & {
    id: number;
    user_id: number;
    name: string;
    job_title: string | null;
    department: string | null;
    lines: PayLine[];
};

export type PayComponent = Option & {
    id: number;
    kind: 'allowance' | 'deduction';
    calculation: 'fixed' | 'percent';
    value: number;
    taxable: boolean;
    pensionable: boolean;
    before_tax: boolean;
    active: boolean;
};
