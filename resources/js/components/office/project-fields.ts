import type { FieldDef } from '@/components/office/form';
import { label } from '@/lib/i18n';
import type { Option } from '@/types/office';

const choices = (values: string[]): Option[] =>
    values.map((v) => ({ id: v, name: label(v) }));

export const taskStatuses = ['todo', 'in_progress', 'review', 'done'];

export const projectFields = (
    users: Option[],
    clients: Option[],
): FieldDef[] => [
    { name: 'name', label: 'Name', required: true },
    {
        name: 'key',
        label: 'Short code',
        required: true,
        half: true,
        max: '8',
        hint: 'Up to 8 letters or numbers. Tasks are numbered with it, such as WEB-12.',
    },
    {
        name: 'status',
        label: 'Status',
        type: 'select',
        half: true,
        options: choices([
            'active',
            'planning',
            'on_hold',
            'completed',
            'archived',
        ]),
    },
    {
        name: 'client_id',
        label: 'Client',
        type: 'select',
        options: clients,
        none: 'Internal project',
    },
    { name: 'starts_on', label: 'Start', type: 'date', half: true },
    { name: 'due_on', label: 'Due', type: 'date', half: true },
    { name: 'description', label: 'Description', type: 'textarea', rows: 3 },
    {
        name: 'member_ids',
        label: 'Members',
        type: 'people',
        options: users,
        hint: 'Members also join the project channel in Chat.',
    },
];

export const taskFields = (
    members: Option[],
    milestones: Option[],
): FieldDef[] => [
    { name: 'title', label: 'Title', required: true },
    { name: 'description', label: 'Description', type: 'textarea', rows: 5 },
    {
        name: 'status',
        label: 'Status',
        type: 'select',
        half: true,
        options: choices(taskStatuses),
    },
    {
        name: 'priority',
        label: 'Priority',
        type: 'select',
        half: true,
        options: choices(['medium', 'low', 'high', 'urgent']),
    },
    {
        name: 'assignee_id',
        label: 'Assignee',
        type: 'select',
        half: true,
        options: members,
        none: 'Nobody yet',
    },
    { name: 'due_on', label: 'Due', type: 'date', half: true },
    {
        name: 'milestone_id',
        label: 'Milestone',
        type: 'select',
        options: milestones,
        none: 'No milestone',
    },
];
