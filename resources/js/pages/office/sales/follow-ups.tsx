import { Link } from '@inertiajs/react';
import { ContactList, SalesNav } from '@/components/office/sales';
import type { Contact } from '@/components/office/sales';
import { Empty, PageHeader, Panel } from '@/components/office/ui';
import type { IconName } from '@/components/icon';
import { isoDate, toLocalInput } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Option } from '@/types/office';

type Props = { planned: Contact[]; done: Contact[]; everyone: boolean; types: string[]; users: Option[] };

export default function FollowUps({ planned, done, everyone, types, users }: Props) {
    const day = (c: Contact) => toLocalInput(c.due_at).slice(0, 10);
    const today = isoDate();
    const groups: [string, IconName, Contact[]][] = [
        ['Overdue', 'Warning', planned.filter((c) => day(c) < today)],
        ['Today', 'CalendarCheck', planned.filter((c) => day(c) === today)],
        ['Coming up', 'CalendarBlank', planned.filter((c) => day(c) > today)],
        ['Done in the last 14 days', 'CheckCircle', done],
    ];

    return (
        <>
            <PageHeader title={t('Follow-ups')} subtitle={t('Calls, meetings and visits with leads and clients')} icon="Phone">
                <nav className="tabs" aria-label={t('Whose')}>
                    <Link href="/office/follow-ups" className="tab" aria-pressed={!everyone}>{t('Mine')}</Link>
                    <Link href="/office/follow-ups?everyone=1" className="tab" aria-pressed={everyone}>{t('Everybody')}</Link>
                </nav>
            </PageHeader>
            <SalesNav />
            <div className="grid items-start gap-5 xl:grid-cols-2">
                {groups.map(([name, icon, items]) => (
                    <Panel key={name} title={`${t(name)} (${items.length})`} icon={icon}>
                        {items.length === 0 && <Empty icon={icon} message={t('Nothing here.')} />}
                        <ContactList contacts={items} types={types} users={users} about />
                    </Panel>
                ))}
            </div>
        </>
    );
}
