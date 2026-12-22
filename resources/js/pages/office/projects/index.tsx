import { Link, usePage } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { FormDialog } from '@/components/office/form';
import { projectFields } from '@/components/office/project-fields';
import { Empty, PageHeader, Status } from '@/components/office/ui';
import { formatDate } from '@/lib/format';
import { t } from '@/lib/i18n';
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
                        fields={projectFields(users, clients)}
                        action="/office/projects"
                        submit="Create project"
                    />
                )}
            </PageHeader>
            {projects.length === 0 && (
                <div className="card">
                    <Empty
                        icon="Kanban"
                        message={t('You are not in any project yet.')}
                    />
                </div>
            )}
            <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                {projects.map((p) => {
                    const percent = p.tasks_count
                        ? Math.round((p.done_count / p.tasks_count) * 100)
                        : 0;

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
                                <Status value={p.status} />
                            </div>
                            <div className="mt-5 h-1.5 rounded-full bg-(--o-tint)">
                                <div
                                    className="h-full rounded-full bg-(--o-primary)"
                                    style={{ width: `${percent}%` }}
                                />
                            </div>
                            <div className="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-(--o-muted)">
                                <span>
                                    {t(':done of :all tasks done', {
                                        done: p.done_count,
                                        all: p.tasks_count,
                                    })}
                                </span>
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
