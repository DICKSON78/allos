import type { Pace } from '@/components/office/project/pace';
import type {
    Attachment,
    Label,
    OfficeActivity,
    Option,
    Person,
    Sprint,
    Task,
} from '@/types/office';

export type Milestone = {
    id: number;
    name: string;
    description: string | null;
    due_on: string | null;
    completed_at: string | null;
    tasks_count: number;
    done_count: number;
};

export type Money = Record<string, number>;

export type ProjectProps = {
    project: {
        id: number;
        name: string;
        key: string;
        description: string | null;
        status: string;
        health: string | null;
        starts_on: string | null;
        due_on: string | null;
        client_id: number | null;
        client: Person | null;
        owner_id: number;
        owner: Person;
        budget?: number;
        hour_cost?: number;
        is_template: boolean;
        notify_chat: boolean;
        members: (Person & {
            job_title: string | null;
            pivot: { role: string };
        })[];
        channel: { id: number; name: string } | null;
    };
    pace: Pace;
    tasks: Task[];
    milestones: Milestone[];
    sprints: Sprint[];
    labels: (Label & { tasks_count: number })[];
    risks: {
        id: number;
        title: string;
        response: string | null;
        likelihood: number;
        impact: number;
        status: string;
        owner_id: number | null;
        owner: Person | null;
    }[];
    updates: {
        id: number;
        health: string;
        body: string;
        created_at: string;
        user: Person | null;
    }[];
    files: (Attachment & { attachable_type: string; attachable_id: number })[];
    activities: OfficeActivity[];
    minutes: number;
    money: {
        labour: number;
        expenses: Money;
        purchases: Money;
        bills: Money;
        invoiced: Money;
        credited: Money;
        received: Money;
    } | null;
    users: Option[];
    clients: Option[];
    canManage: boolean;
    canContribute: boolean;
};
