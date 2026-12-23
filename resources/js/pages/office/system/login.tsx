import { Link } from '@inertiajs/react';
import { toast } from 'sonner';
import { Icon } from '@/components/icon';
import { DialogForm, FormDialog } from '@/components/office/form';
import { SystemNav } from '@/components/office/system';
import { ActionButton, DataTable, PageHeader, Pagination, Panel, StatTile } from '@/components/office/ui';
import { formatDateTime } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Paginated } from '@/types/office';

type Block = {
    id: number;
    kind: 'address' | 'account' | 'device';
    name: string;
    automatic: boolean;
    tries: number;
    refused: number;
    ip: string | null;
    reason: string | null;
    until: string | null;
    created_at: string;
    lifted_at: string | null;
    by: string | null;
    lifter: string | null;
};
type Props = {
    blocks: Paginated<Block>;
    status: 'blocked' | 'past';
    limits: Record<string, number>;
    address: string;
    mine: string;
    counts: { blocked: number; wrong: number; refused: number };
};

const kinds = { address: 'Address (IP)', account: 'Account, from new devices', device: 'Account, from a device it knows' };

export default function Login({ blocks, status, limits, address, mine, counts }: Props) {
    return (
        <>
            <PageHeader title={t('Login management')} subtitle={t('Where people sign in, and who is kept out')} icon="SignIn">
                <FormDialog
                    trigger={t('Block an address')}
                    icon="LockSimple"
                    title={t('Block an address')}
                    fields={[
                        { name: 'ip', label: 'Address (IP)', required: true, placeholder: '203.0.113.7', hint: t('Yours is :mine', { mine }) },
                        { name: 'reason', label: 'Reason', required: true },
                        { name: 'until', label: 'Until', type: 'datetime-local', hint: t('Empty means until somebody removes it.') },
                    ]}
                    action="/office/system/login/blocks"
                />
            </PageHeader>
            <SystemNav />
            <div className="mb-5 grid gap-4 sm:grid-cols-3">
                <StatTile name={t('Blocked now')} value={counts.blocked} icon="LockSimple" />
                <StatTile name={t('Wrong tries, last 24 hours')} value={counts.wrong} icon="WarningCircle" href="/office/audit/sign-ins?result=wrong_password" />
                <StatTile name={t('Stopped at the door, last 7 days')} value={counts.refused} icon="ShieldCheck" />
            </div>
            <div className="mb-5 grid items-start gap-5 lg:grid-cols-2">
                <Panel title={t('Sign-in page')} icon="Globe">
                    <div className="flex flex-wrap items-center gap-2">
                        <code className="min-w-0 flex-1 rounded-xl bg-(--o-tint) px-3 py-2 wrap-anywhere">{address}</code>
                        <button type="button" className="btn-outline" onClick={() => void navigator.clipboard.writeText(address).then(() => toast.success(t('Copied.')))}>
                            <Icon name="Copy" size={16} />
                            {t('Copy')}
                        </button>
                    </div>
                    <p className="mt-4 text-(--o-muted)">{t('Give this address to staff only. The website has no link to it, and a browser that never signed in gets "page not found" at every office address.')}</p>
                    <p className="mt-3 text-(--o-muted)">{t('A browser that signed in once is remembered for a year. Attacks from elsewhere cannot lock a person out of it.')}</p>
                </Panel>
                <Panel title={t('Wrong tries')} icon="LockSimple">
                    <DialogForm
                        fields={[
                            { name: 'login_account_tries', label: 'Wrong tries for one account in an hour', type: 'number', min: '3', max: '50', required: true },
                            { name: 'login_address_tries', label: 'Wrong tries from one address in an hour', type: 'number', min: '5', max: '500', required: true },
                            { name: 'login_minutes', label: 'Minutes to wait after that', type: 'number', min: '5', max: '1440', required: true, hint: t('Doubles each time it happens again within a week, up to one day.') },
                        ]}
                        initial={limits}
                        action="/office/system/login"
                        method="put"
                        onDone={() => {}}
                    />
                </Panel>
            </div>
            <nav className="tabs mb-4" aria-label={t('Status')}>
                {(['blocked', 'past'] as const).map((s) => (
                    <Link key={s} href={`/office/system/login?status=${s}`} className="tab" aria-pressed={status === s} preserveScroll>
                        {t(s === 'blocked' ? 'Blocked now' : 'Earlier')}
                    </Link>
                ))}
            </nav>
            <DataTable
                rows={blocks.data}
                icon="ShieldCheck"
                empty={status === 'blocked' ? t('Nobody is blocked.') : t('Nothing here yet.')}
                columns={[
                    {
                        label: 'Blocked',
                        cell: (b) => (
                            <>
                                <span className="font-medium wrap-anywhere">{b.name}</span>
                                <span className="block text-xs text-(--o-muted)">{t(kinds[b.kind])}</span>
                            </>
                        ),
                    },
                    {
                        label: 'Why',
                        cell: (b) => (
                            <>
                                {b.automatic ? t(':count wrong tries', { count: b.tries }) : b.reason}
                                <span className="block text-xs text-(--o-muted)">{b.automatic ? b.kind !== 'address' && t('Last from :ip', { ip: b.ip ?? '–' }) : b.by}</span>
                            </>
                        ),
                    },
                    { label: 'Tried again', cell: (b) => b.refused },
                    { label: 'Since', cell: (b) => formatDateTime(b.created_at) },
                    {
                        label: status === 'blocked' ? 'Until' : 'Ended',
                        cell: (b) => (
                            <>
                                {b.lifted_at ? formatDateTime(b.lifted_at) : b.until ? formatDateTime(b.until) : t('Removed by hand')}
                                {b.lifter && <span className="block text-xs text-(--o-muted)">{b.lifter}</span>}
                            </>
                        ),
                    },
                    {
                        label: 'Actions',
                        cell: (b) =>
                            status === 'blocked' && (
                                <ActionButton href={`/office/system/login/blocks/${b.id}`} method="delete" icon="ArrowCounterClockwise" confirm={t('Let :name try again now?', { name: b.name })}>
                                    {t('Unblock')}
                                </ActionButton>
                            ),
                    },
                ]}
            />
            <Pagination page={blocks} />
        </>
    );
}
