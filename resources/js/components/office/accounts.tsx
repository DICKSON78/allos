import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { Icon } from '@/components/icon';
import { Modal } from '@/components/office/ui';
import { t } from '@/lib/i18n';
import { login } from '@/routes';

type Account = { name: string; email: string; password: string };

const text = (a: Account) => `${a.name}\n${window.location.origin}${login().url}\n${t('Email')}: ${a.email}\n${t('First password')}: ${a.password}`;

/** Shows the first passwords of accounts that were just opened. The server cannot show them again. */
export function Accounts() {
    const [accounts, setAccounts] = useState<Account[]>([]);
    const copy = (list: Account[]) => void navigator.clipboard.writeText(list.map(text).join('\n\n')).then(() => toast.success(t('Copied.')));

    useEffect(
        () =>
            router.on('flash', (event) => {
                const flash = (event as CustomEvent).detail?.flash;

                if (flash?.accounts) {
                    setAccounts(flash.accounts as Account[]);
                }
            }),
        [],
    );

    return (
        <Modal
            open={accounts.length > 0}
            onClose={() => setAccounts([])}
            title={accounts.length > 1 ? t('The accounts are open') : t('The account is open')}
            subtitle={t('Hand over the first password yourself. It is shown only now, and everybody chooses their own at the first sign-in.')}
            wide={accounts.length > 1}
        >
            <ul className="max-h-96 divide-y divide-(--o-border) overflow-y-auto">
                {accounts.map((a) => (
                    <li key={a.email} className="flex flex-wrap items-center justify-between gap-3 py-3">
                        <span className="min-w-0">
                            <strong className="block font-medium">{a.name}</strong>
                            <span className="block text-xs break-all text-(--o-muted)">{a.email}</span>
                        </span>
                        <code className="rounded-lg bg-(--o-tint) px-3 py-1.5 text-sm select-all">{a.password}</code>
                    </li>
                ))}
            </ul>
            <div className="modal-footer">
                <button type="button" className="btn-primary" onClick={() => copy(accounts)}>
                    <Icon name="Copy" size={16} /> {t('Copy the sign-in details')}
                </button>
            </div>
        </Modal>
    );
}
