import { router } from '@inertiajs/react';
import { DonutChart } from '@/components/donut';
import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import { choices, taskStatuses } from '@/components/office/project/fields';
import {
    LabelChips,
    Progress,
    hours,
} from '@/components/office/project/parts';
import { PeopleProgress } from '@/components/office/project/pace';
import type { Money, ProjectProps } from '@/components/office/project/types';
import {
    ActionButton,
    Avatar,
    Panel,
    Status,
    showErrors,
} from '@/components/office/ui';
import { formatDate, formatDateTime, formatMoney } from '@/lib/format';
import { label, t } from '@/lib/i18n';

const statusColors: Record<string, string> = {
    todo: '#c3cfe0',
    in_progress: '#109fe3',
    review: '#8fd0f2',
    done: '#2c3892',
};
const milestoneFields: FieldDef[] = [
    { name: 'name', label: 'Name', required: true },
    { name: 'due_on', label: 'Due', type: 'date' },
    { name: 'description', label: 'Description', type: 'textarea', rows: 2 },
];
const labelFields: FieldDef[] = [
    { name: 'name', label: 'Name', required: true, max: '40' },
    {
        name: 'color',
        label: 'Colour',
        type: 'select',
        options: choices(['blue', 'green', 'amber', 'red', 'gray']),
    },
];
const levels = [
    { id: 1, name: 'Low' },
    { id: 2, name: 'Medium' },
    { id: 3, name: 'High' },
];
const tzs = (n: number) => formatMoney(n, 'TZS');
const all = (m: Money) =>
    Object.entries(m)
        .map(([c, n]) => formatMoney(n, c))
        .join(' + ') || tzs(0);

export function Overview(
    props: ProjectProps & { onPerson: (id: string) => void },
) {
    const { project, tasks, milestones, canManage, canContribute } = props;
    const base = `/office/projects/${project.id}`;
    const facts: [string, string][] = [
        ['Owner', project.owner.name],
        ['Client', project.client?.name ?? t('Internal project')],
        ['Start', formatDate(project.starts_on)],
        ['Due', formatDate(project.due_on)],
        ['Time logged', hours(props.minutes)],
        ['Estimate', hours(tasks.reduce((n, x) => n + x.estimate_minutes, 0))],
    ];
    const riskFields: FieldDef[] = [
        { name: 'title', label: 'What could go wrong?', required: true },
        {
            name: 'likelihood',
            label: 'Likelihood',
            type: 'select',
            half: true,
            options: levels,
        },
        {
            name: 'impact',
            label: 'Impact',
            type: 'select',
            half: true,
            options: levels,
        },
        {
            name: 'response',
            label: 'What do we do about it?',
            type: 'textarea',
            rows: 2,
        },
        {
            name: 'owner_id',
            label: 'Watched by',
            type: 'select',
            half: true,
            options: project.members,
            none: 'Nobody yet',
        },
        {
            name: 'status',
            label: 'Status',
            type: 'select',
            half: true,
            options: choices(['open', 'closed']),
        },
    ];

    return (
        <div className="grid items-start gap-5 xl:grid-cols-2">
            <div className="grid gap-5">
                <PeopleProgress
                    tasks={tasks}
                    members={project.members}
                    onOpen={props.onPerson}
                />
                <Panel title={t('About')} icon="Info">
                    {project.description && (
                        <p className="mb-4 whitespace-pre-line">
                            {project.description}
                        </p>
                    )}
                    <dl className="grid grid-cols-2 gap-4 sm:grid-cols-3">
                        {facts.map(([k, v]) => (
                            <div key={k}>
                                <dt className="text-xs text-(--o-muted)">
                                    {t(k)}
                                </dt>
                                <dd className="font-medium">{v}</dd>
                            </div>
                        ))}
                    </dl>
                </Panel>
                <Panel title={t('Progress')} icon="ChartBar">
                    <DonutChart
                        label={t('Tasks by status')}
                        total={tasks.length}
                        unit={t('tasks')}
                        parts={taskStatuses.map((s) => ({
                            name: label(s),
                            value: tasks.filter((x) => x.status === s).length,
                            color: statusColors[s],
                        }))}
                    />
                </Panel>
                {props.money && <MoneyPanel {...props} money={props.money} />}
                <Panel
                    title={t('Milestones')}
                    icon="Flag"
                    actions={
                        canManage && (
                            <FormDialog
                                trigger={t('Add')}
                                icon="Plus"
                                small
                                title={t('New milestone')}
                                fields={milestoneFields}
                                action={`${base}/milestones`}
                            />
                        )
                    }
                >
                    {milestones.length === 0 && <None />}
                    <ul className="divide-y divide-(--o-border)">
                        {milestones.map((m) => (
                            <li key={m.id} className="py-3">
                                <div className="flex items-start gap-2">
                                    <div className="min-w-0 flex-1">
                                        <p className="font-medium">{m.name}</p>
                                        <p className="text-xs text-(--o-muted)">
                                            {formatDate(m.due_on)} ·{' '}
                                            {t(':done of :all tasks done', {
                                                done: m.done_count,
                                                all: m.tasks_count,
                                            })}
                                        </p>
                                        {m.description && (
                                            <p className="mt-1">
                                                {m.description}
                                            </p>
                                        )}
                                    </div>
                                    {m.completed_at && (
                                        <Status value="completed" />
                                    )}
                                    {canManage && (
                                        <>
                                            <ActionButton
                                                href={`${base}/milestones/${m.id}/toggle`}
                                                icon={
                                                    m.completed_at
                                                        ? 'ArrowUUpLeft'
                                                        : 'Check'
                                                }
                                                title={t(
                                                    m.completed_at
                                                        ? 'Reopen'
                                                        : 'Mark as completed',
                                                )}
                                            />
                                            <Edit
                                                title="Edit milestone"
                                                fields={milestoneFields}
                                                initial={{
                                                    name: m.name,
                                                    due_on: m.due_on,
                                                    description: m.description,
                                                }}
                                                action={`${base}/milestones/${m.id}`}
                                            />
                                            <Remove
                                                href={`${base}/milestones/${m.id}`}
                                                confirm="Delete this milestone? Its tasks stay in the project."
                                            />
                                        </>
                                    )}
                                </div>
                                <div className="mt-2">
                                    <Progress
                                        done={m.done_count}
                                        all={m.tasks_count}
                                    />
                                </div>
                            </li>
                        ))}
                    </ul>
                </Panel>
                <Panel
                    title={t('Risks')}
                    icon="Warning"
                    actions={
                        canContribute && (
                            <FormDialog
                                trigger={t('Add')}
                                icon="Plus"
                                small
                                title={t('New risk')}
                                fields={riskFields}
                                action={`${base}/risks`}
                            />
                        )
                    }
                >
                    {props.risks.length === 0 && <None />}
                    <ul className="divide-y divide-(--o-border)">
                        {props.risks.map((r) => (
                            <li
                                key={r.id}
                                className="flex items-start gap-2 py-3"
                            >
                                <div className="min-w-0 flex-1">
                                    <p className="font-medium">{r.title}</p>
                                    <p className="text-xs text-(--o-muted)">
                                        {t('Likelihood')}:{' '}
                                        {t(levels[r.likelihood - 1].name)} ·{' '}
                                        {t('Impact')}:{' '}
                                        {t(levels[r.impact - 1].name)}
                                        {r.owner && ` · ${r.owner.name}`}
                                    </p>
                                    {r.response && (
                                        <p className="mt-1">{r.response}</p>
                                    )}
                                </div>
                                <span
                                    className={`badge badge-${r.status === 'closed' ? 'gray' : r.likelihood * r.impact >= 6 ? 'danger' : r.likelihood * r.impact >= 3 ? 'warning' : 'info'}`}
                                >
                                    {r.status === 'closed'
                                        ? t('Closed')
                                        : t(
                                              r.likelihood * r.impact >= 6
                                                  ? 'Serious'
                                                  : r.likelihood * r.impact >= 3
                                                    ? 'Watch'
                                                    : 'Small',
                                          )}
                                </span>
                                {canContribute && (
                                    <Edit
                                        title="Edit risk"
                                        fields={riskFields}
                                        initial={{
                                            title: r.title,
                                            likelihood: r.likelihood,
                                            impact: r.impact,
                                            response: r.response,
                                            owner_id: r.owner_id,
                                            status: r.status,
                                        }}
                                        action={`${base}/risks/${r.id}`}
                                    />
                                )}
                                {canManage && (
                                    <Remove
                                        href={`${base}/risks/${r.id}`}
                                        confirm="Remove this risk?"
                                    />
                                )}
                            </li>
                        ))}
                    </ul>
                </Panel>
            </div>
            <div className="grid gap-5">
                <Panel
                    title={t('Status reports')}
                    icon="Megaphone"
                    actions={
                        canManage && (
                            <FormDialog
                                trigger={t('Report')}
                                icon="Plus"
                                small
                                title={t('Status report')}
                                subtitle={t(
                                    'All members get it, and it goes to the project channel.',
                                )}
                                fields={[
                                    {
                                        name: 'health',
                                        label: 'How is it going?',
                                        type: 'select',
                                        options: choices([
                                            'on_track',
                                            'at_risk',
                                            'off_track',
                                        ]),
                                    },
                                    {
                                        name: 'body',
                                        label: 'What happened, and what comes next?',
                                        type: 'textarea',
                                        rows: 5,
                                        required: true,
                                    },
                                ]}
                                action={`${base}/updates`}
                                submit="Send report"
                            />
                        )
                    }
                >
                    {props.updates.length === 0 && <None />}
                    <ul className="divide-y divide-(--o-border)">
                        {props.updates.map((u) => (
                            <li key={u.id} className="py-3">
                                <div className="flex items-center gap-2">
                                    <Status value={u.health} />
                                    <span className="flex-1 text-xs text-(--o-muted)">
                                        {u.user?.name},{' '}
                                        {formatDateTime(u.created_at)}
                                    </span>
                                    {canManage && (
                                        <Remove
                                            href={`${base}/updates/${u.id}`}
                                            confirm="Remove this status report?"
                                        />
                                    )}
                                </div>
                                <p className="mt-2 whitespace-pre-line">
                                    {u.body}
                                </p>
                            </li>
                        ))}
                    </ul>
                </Panel>
                <Panel title={t('Members')} icon="UsersThree">
                    <ul className="divide-y divide-(--o-border)">
                        {project.members.map((m) => (
                            <li
                                key={m.id}
                                className="flex items-center gap-3 py-2.5"
                            >
                                <Avatar name={m.name} />
                                <span className="min-w-0 flex-1">
                                    <span className="block truncate font-medium">
                                        {m.name}
                                    </span>
                                    <span className="block truncate text-xs text-(--o-muted)">
                                        {m.job_title}
                                    </span>
                                </span>
                                {canManage && m.id !== project.owner_id ? (
                                    <select
                                        className="form-select w-32!"
                                        aria-label={t('Role of :name', {
                                            name: m.name,
                                        })}
                                        value={m.pivot.role}
                                        onChange={(e) =>
                                            router.put(
                                                `${base}/members/${m.id}`,
                                                { role: e.target.value },
                                                {
                                                    preserveScroll: true,
                                                    onError: showErrors,
                                                },
                                            )
                                        }
                                    >
                                        {['lead', 'member', 'viewer'].map(
                                            (r) => (
                                                <option key={r} value={r}>
                                                    {label(r)}
                                                </option>
                                            ),
                                        )}
                                    </select>
                                ) : (
                                    <Status
                                        value={
                                            m.id === project.owner_id
                                                ? 'owner'
                                                : m.pivot.role
                                        }
                                    />
                                )}
                            </li>
                        ))}
                    </ul>
                </Panel>
                <Panel
                    title={t('Labels')}
                    icon="Tag"
                    actions={
                        canContribute && (
                            <FormDialog
                                trigger={t('Add')}
                                icon="Plus"
                                small
                                title={t('New label')}
                                fields={labelFields}
                                action={`${base}/labels`}
                            />
                        )
                    }
                >
                    {props.labels.length === 0 && <None />}
                    <ul className="divide-y divide-(--o-border)">
                        {props.labels.map((l) => (
                            <li
                                key={l.id}
                                className="flex items-center gap-2 py-2"
                            >
                                <LabelChips labels={[l]} />
                                <span className="flex-1 text-xs text-(--o-muted)">
                                    {t('Tasks: :n', { n: l.tasks_count })}
                                </span>
                                {canContribute && (
                                    <Edit
                                        title="Edit label"
                                        fields={labelFields}
                                        initial={{
                                            name: l.name,
                                            color: l.color,
                                        }}
                                        action={`${base}/labels/${l.id}`}
                                    />
                                )}
                                {canManage && (
                                    <Remove
                                        href={`${base}/labels/${l.id}`}
                                        confirm="Remove this label from the project and its tasks?"
                                    />
                                )}
                            </li>
                        ))}
                    </ul>
                </Panel>
                <Panel title={t('Activity')} icon="Clock">
                    <ActivityFeed items={props.activities} />
                </Panel>
                {canManage && (
                    <Panel title={t('Delete project')} icon="Trash">
                        <p className="mb-4 text-(--o-muted)">
                            {t(
                                'Only possible while nobody logged time or money on it. Otherwise archive it with Edit.',
                            )}
                        </p>
                        <FormDialog
                            trigger={t('Delete project')}
                            icon="Trash"
                            small
                            variant="outline"
                            title={t('Delete :name', { name: project.name })}
                            subtitle={t(
                                'Its tasks, files and chat channel go with it. This cannot be undone.',
                            )}
                            fields={[
                                {
                                    name: 'key',
                                    label: t('Write :key to confirm', {
                                        key: project.key,
                                    }),
                                    required: true,
                                },
                            ]}
                            extra={{ _method: 'delete' }}
                            action={base}
                            submit="Delete for good"
                        />
                    </Panel>
                )}
            </div>
        </div>
    );
}

function MoneyPanel({
    project,
    money,
}: ProjectProps & { money: NonNullable<ProjectProps['money']> }) {
    const spent =
        money.labour + (money.expenses.TZS ?? 0) + (money.purchases.TZS ?? 0) + (money.bills.TZS ?? 0);
    const budget = project.budget ?? 0;
    const rows: [string, string][] = [
        ['Work, from logged time', tzs(money.labour)],
        ['Expenses', all(money.expenses)],
        ['Purchases', all(money.purchases)],
        ['Bills without a purchase', all(money.bills)],
        ['Invoiced to the client', all(money.invoiced)],
        ...(Object.keys(money.credited).length ? ([['Credit notes', all(money.credited)]] as [string, string][]) : []),
        ['Received from the client', all(money.received)],
    ];

    return (
        <Panel title={t('Budget')} icon="Coins">
            <p className="text-xl font-semibold">
                {tzs(spent)}
                {budget > 0 && (
                    <span className="text-sm font-normal text-(--o-muted)">
                        {' '}
                        {t('of :budget', { budget: tzs(budget) })}
                    </span>
                )}
            </p>
            {budget > 0 ? (
                <>
                    <div className="my-3">
                        <Progress done={spent} all={budget} />
                    </div>
                    <p
                        className={
                            spent > budget
                                ? 'font-medium text-(--o-danger)'
                                : 'text-(--o-muted)'
                        }
                    >
                        {spent > budget
                            ? t(':amount over budget', {
                                  amount: tzs(spent - budget),
                              })
                            : t(':amount left', {
                                  amount: tzs(budget - spent),
                              })}
                    </p>
                </>
            ) : (
                <p className="text-(--o-muted)">
                    {t('Set a budget with Edit to compare.')}
                </p>
            )}
            <dl className="mt-4 divide-y divide-(--o-border)">
                {rows.map(([k, v]) => (
                    <div key={k} className="flex justify-between gap-4 py-2">
                        <dt className="text-(--o-muted)">{t(k)}</dt>
                        <dd className="text-right font-medium tabular-nums">
                            {v}
                        </dd>
                    </div>
                ))}
            </dl>
            {!project.hour_cost && (
                <p className="mt-2 text-xs text-(--o-muted)">
                    {t(
                        'Work counts as zero until you set the cost of one hour.',
                    )}
                </p>
            )}
        </Panel>
    );
}

export function ActivityFeed({ items }: { items: ProjectProps['activities'] }) {
    return (
        <ul className="max-h-96 space-y-3.5 overflow-y-auto">
            {items.map((a) => (
                <li key={a.id}>
                    <span className="font-medium">
                        {a.user?.name ?? t('System')}
                    </span>{' '}
                    {a.description}
                    <span className="block text-xs text-(--o-muted)">
                        {formatDateTime(a.created_at)}
                    </span>
                </li>
            ))}
        </ul>
    );
}

const None = () => <p className="text-(--o-muted)">{t('None yet.')}</p>;

function Edit(props: {
    title: string;
    fields: FieldDef[];
    initial: Record<string, string | number | null>;
    action: string;
}) {
    return (
        <FormDialog
            icon="PencilSimple"
            small
            variant="outline"
            triggerTitle={t('Edit')}
            {...props}
            title={t(props.title)}
            method="put"
        />
    );
}

function Remove({ href, confirm }: { href: string; confirm: string }) {
    return (
        <ActionButton
            href={href}
            method="delete"
            icon="Trash"
            title={t('Remove')}
            confirm={t(confirm)}
        />
    );
}
