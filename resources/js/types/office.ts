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
    decider: Person;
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
    attendees: Person[];
};
