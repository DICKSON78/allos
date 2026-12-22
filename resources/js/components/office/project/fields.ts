import type { FieldDef } from '@/components/office/form';
import { label } from '@/lib/i18n';
import type { Label, Option, Task } from '@/types/office';

export const choices = (values: string[]): Option[] =>
    values.map((v) => ({ id: v, name: label(v) }));

export const taskStatuses = ['todo', 'in_progress', 'review', 'done'];
export const taskKinds = ['task', 'bug', 'feature', 'research'];
export const priorities = ['medium', 'low', 'high', 'urgent'];

export const projectFields = (
    users: Option[],
    clients: Option[],
    /** Projects whose plan can be copied into a new one. */
    sources?: Option[],
): FieldDef[] => [
    { name: 'name', label: 'Name', required: true },
    ...(sources?.length
        ? [
              {
                  name: 'copy_from',
                  label: 'Copy the plan of',
                  type: 'select' as const,
                  options: sources,
                  none: 'Start empty',
                  hint: 'Copies milestones, labels, tasks and checklists. Dates move along with the start date.',
              },
          ]
        : []),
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
        half: true,
        options: clients,
        none: 'Internal project',
    },
    {
        name: 'owner_id',
        label: 'Owner',
        type: 'select',
        half: true,
        options: users,
        none: 'Me',
    },
    { name: 'starts_on', label: 'Start', type: 'date', half: true },
    { name: 'due_on', label: 'Due', type: 'date', half: true },
    { name: 'budget', label: 'Budget (TZS)', half: true },
    {
        name: 'hour_cost',
        label: 'Cost of one working hour (TZS)',
        half: true,
        hint: 'Turns logged time into money. Only project leads see it.',
    },
    { name: 'description', label: 'Description', type: 'textarea', rows: 3 },
    {
        name: 'member_ids',
        label: 'Members',
        type: 'people',
        options: users,
        hint: 'Members also join the project channel in Chat.',
    },
    {
        name: 'notify_chat',
        label: 'Post finished tasks, sprints and status reports in the project channel',
        type: 'checkbox',
    },
    {
        name: 'is_template',
        label: 'This is a template for other projects',
        type: 'checkbox',
    },
];

export type TaskContext = {
    projectKey: string;
    members: Option[];
    milestones: Option[];
    sprints: Option[];
    labels: Label[];
    /** The other tasks of the project. */
    others: {
        id: number;
        number: number;
        title: string;
        parent_id: number | null;
    }[];
};

export const taskFields = (c: TaskContext): FieldDef[] => {
    const named = (x: TaskContext['others'][number]) => ({
        id: x.id,
        name: `${c.projectKey}-${x.number} ${x.title}`,
    });

    return [
        { name: 'title', label: 'Title', required: true },
        {
            name: 'description',
            label: 'Description',
            type: 'textarea',
            rows: 4,
        },
        {
            name: 'kind',
            label: 'Type',
            type: 'select',
            half: true,
            options: choices(taskKinds),
        },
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
            options: choices(priorities),
        },
        {
            name: 'assignee_id',
            label: 'Assignee',
            type: 'select',
            half: true,
            options: c.members,
            none: 'Nobody yet',
        },
        { name: 'starts_on', label: 'Start', type: 'date', half: true },
        { name: 'due_on', label: 'Due', type: 'date', half: true },
        {
            name: 'estimate_hours',
            label: 'Estimate in hours',
            type: 'number',
            step: '0.25',
            min: '0',
            half: true,
        },
        {
            name: 'repeats',
            label: 'Repeats',
            type: 'select',
            half: true,
            options: choices(['daily', 'weekly', 'monthly']),
            none: 'Does not repeat',
        },
        {
            name: 'milestone_id',
            label: 'Milestone',
            type: 'select',
            half: true,
            options: c.milestones,
            none: 'No milestone',
        },
        {
            name: 'sprint_id',
            label: 'Sprint',
            type: 'select',
            half: true,
            options: c.sprints,
            none: 'Backlog',
        },
        {
            name: 'parent_id',
            label: 'Part of',
            type: 'select',
            options: c.others.filter((x) => !x.parent_id).map(named),
            none: 'Stands on its own',
        },
        ...(c.labels.length
            ? [
                  {
                      name: 'label_ids',
                      label: 'Labels',
                      type: 'people' as const,
                      options: c.labels,
                      half: true,
                  },
              ]
            : []),
        ...(c.others.length
            ? [
                  {
                      name: 'blocker_ids',
                      label: 'Waits for',
                      type: 'people' as const,
                      options: c.others.map(named),
                      half: c.labels.length > 0,
                  },
              ]
            : []),
    ];
};

/** What the server always needs; other fields stay as they are. */
export const taskBase = (x: Task) => ({
    title: x.title,
    status: x.status,
    priority: x.priority,
});
