import { useState } from 'react';
import { Modal } from '@/components/office/ui';
import { formatDateTime } from '@/lib/format';
import { t } from '@/lib/i18n';

const pad = (n: number) => String(n).padStart(2, '0');

/** The form a "datetime-local" field wants, in local time. */
export const localInput = (d: Date) =>
    `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;

function choices(): [string, Date][] {
    const inHours = (h: number) => new Date(Date.now() + h * 3600000);
    const morning = (days: number) => {
        const d = new Date();
        d.setDate(d.getDate() + days);
        d.setHours(9, 0, 0, 0);

        return d;
    };
    const toMonday = (8 - new Date().getDay()) % 7 || 7;

    return [
        ['In one hour', inHours(1)],
        ['In three hours', inHours(3)],
        ['Tomorrow morning', morning(1)],
        ...(toMonday > 1
            ? ([['Monday morning', morning(toMonday)]] as [string, Date][])
            : []),
    ];
}

/** Asks for a moment in the future. */
export function LaterDialog({
    title,
    onClose,
    onPick,
}: {
    title: string;
    onClose: () => void;
    onPick: (when: Date) => void;
}) {
    const [own, setOwn] = useState('');
    const [options] = useState(choices);

    return (
        <Modal open onClose={onClose} title={title}>
            <ul className="space-y-2">
                {options.map(([name, when]) => (
                    <li key={name}>
                        <button
                            type="button"
                            className="flex w-full items-center justify-between rounded-xl border border-(--o-border) px-4 py-3 text-left hover:border-(--o-primary) hover:bg-(--o-tint)"
                            onClick={() => onPick(when)}
                        >
                            <span className="font-medium">{t(name)}</span>
                            <span className="text-xs text-(--o-muted)">
                                {formatDateTime(when.toISOString())}
                            </span>
                        </button>
                    </li>
                ))}
            </ul>
            <form
                className="mt-4 flex items-end gap-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    onPick(new Date(own));
                }}
            >
                <label className="min-w-0 flex-1">
                    <span className="form-label block">
                        {t('Another time')}
                    </span>
                    <input
                        type="datetime-local"
                        required
                        className="form-input"
                        min={localInput(new Date(Date.now() + 60000))}
                        value={own}
                        onChange={(e) => setOwn(e.target.value)}
                    />
                </label>
                <button className="btn-primary">{t('Choose')}</button>
            </form>
        </Modal>
    );
}
