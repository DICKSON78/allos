import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import { FormDialog } from '@/components/office/form';
import { projectFields } from '@/components/office/project/fields';
import { percent } from '@/components/office/project/pace';
import type { Pace } from '@/components/office/project/pace';
import { ProjectNav, Progress } from '@/components/office/project/parts';
import { Empty, PageHeader, Status } from '@/components/office/ui';
import { formatDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Option, Person } from '@/types/office';

type Project = {
    id: number;
    name: string;
    key: string;
    status: string;
    due_on: string | null;
    client: Person | null;
    owner: Person;
    tasks_count: number;
    done_count: number;
    members_count: number;
    late_count: number;
    health: string | null;
    is_template: boolean;
    pace: Pace;
};

export default function Projects({
    projects,
    users,
    clients,
}: {
    projects: Project[];
    users: Option[];
    clients: Option[];
}) {
    const { can } = usePage().props.auth;
    const [text, setText] = useState('');
    const [status, setStatus] = useState('');
    const shown = projects.filter(
        (p) =>
            (status === 'template'
                ? p.is_template
                : !p.is_template &&
                  (status ? p.status === status : p.status !== 'archived')) &&
            `${p.key} ${p.name} ${p.client?.name ?? ''}`
                .toLowerCase()
                .includes(text.toLowerCase()),
    );

    return (
        <>
            <PageHeader
                title={t('Projects')}
                subtitle={t('Plan the work and follow its progress')}
                icon="Kanban"
            >
                {can.includes('projects.create') && (
                    <FormDialog
                        trigger={t('New project')}
                        icon="Plus"
                        title={t('New project')}
                        wide
                        fields={projectFields(users, clients, projects)}
                        initial={{ notify_chat: true }}
                        action="/office/projects"
                        submit="Create project"
                    />
                )}
            </PageHeader>
            <ProjectNav />
            <div className="mb-4 flex flex-wrap gap-2.5">
                <input
                    type="search"
                    className="form-input max-w-64"
                    placeholder={t('Find a project')}
                    aria-label={t('Find a project')}
                    value={text}
                    onChange={(e) => setText(e.target.value)}
                />
                <select
                    className="form-select w-auto!"
                    aria-label={t('Status')}
                    value={status}
                    onChange={(e) => setStatus(e.target.value)}
                >
                    <option value="">{t('All current projects')}</option>
                    {[
                        'active',
                        'planning',
                        'on_hold',
                        'completed',
                        'archived',
                    ].map((s) => (
                        <option key={s} value={s}>
                            {label(s)}
                        </option>
                    ))}
                    <option value="template">{t('Templates')}</option>
                </select>
            </div>
            {shown.length === 0 && (
                <div className="card">
                    <Empty
                        icon="Kanban"
                        message={t(
                            projects.length
                                ? 'No projects found.'
                                : 'You are not in any project yet.',
                        )}
                    />
                </div>
            )}
            <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                {shown.map((p) => {
                    return (
                        <Link
                            key={p.id}
                            href={`/office/projects/${p.id}`}
                            className="card block transition hover:border-(--o-primary)!"
                        >
                            <div className="flex items-start justify-between gap-3">
                                <div className="min-w-0">
                                    <p className="text-xs font-semibold text-(--o-primary)">
                                        {p.key}
                                    </p>
                                    <h2 className="truncate text-base font-semibold">
                                        {p.name}
                                    </h2>
                                    <p className="truncate text-xs text-(--o-muted)">
                                        {p.client?.name ??
                                            t('Internal project')}
                                    </p>
                                </div>
                                <span className="flex flex-col items-end gap-1">
                                    <Status value={p.status} />
                                    {p.health && <Status value={p.health} />}
                                </span>
                            </div>
                            {p.pace.state && !p.is_template && (
                                <p className="mt-4 flex flex-wrap items-center gap-2 text-xs">
                                    <Status value={p.pace.state} />
                                    <span className="text-(--o-muted)">
                                        {t(p.pace.reason ?? '')}
                                    </span>
                                </p>
                            )}
                            <div className="mt-4">
                                <Progress
                                    done={p.done_count}
                                    all={p.tasks_count}
                                />
                            </div>
                            <div className="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-(--o-muted)">
                                <span>
                                    {percent(p.done_count, p.tasks_count)}% ·{' '}
                                    {t(':done of :all tasks done', {
                                        done: p.done_count,
                                        all: p.tasks_count,
                                    })}
                                </span>
                                {p.late_count > 0 && (
                                    <span className="text-(--o-danger)">
                                        {t('Late: :n', { n: p.late_count })}
                                    </span>
                                )}
                                <span className="inline-flex items-center gap-1">
                                    <Icon name="Users" /> {p.members_count}
                                </span>
                                {p.due_on && (
                                    <span className="inline-flex items-center gap-1">
                                        <Icon name="CalendarBlank" />{' '}
                                        {formatDate(p.due_on)}
                                    </span>
                                )}
                            </div>
                        </Link>
                    );
                })}
            </div>
        </>
    );
}
