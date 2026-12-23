import { router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { Icon } from '@/components/icon';
import { EmojiPicker } from '@/components/office/chat/emoji';
import { useShared } from '@/components/office/chat/types';
import type { PersonStatus } from '@/components/office/chat/types';
import { Modal, showErrors } from '@/components/office/ui';
import { canPush, pushIsOn, turnPushOff, turnPushOn } from '@/lib/device';
import { formatDateTime } from '@/lib/format';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';

export const statusText = (s: PersonStatus) =>
    [
        s.text,
        s.until && t('until :time', { time: formatDateTime(s.until) }),
        s.quiet && t('notifications off'),
    ]
        .filter(Boolean)
        .join(', ');

/** The small emoji next to a name. */
export function StatusMark({ userId }: { userId: number }) {
    const status = useShared().statuses[userId];

    return status ? (
        <span
            title={statusText(status)}
            className="inline-flex items-center gap-1 text-sm font-normal"
        >
            {status.emoji}
            {status.quiet && (
                <Icon
                    name="Moon"
                    size={14}
                    label={t('Notifications off')}
                    className="text-(--o-muted)"
                />
            )}
            <span className="sr-only">{status.text}</span>
        </span>
    ) : null;
}

const usual: [string, string, number | 'day' | null][] = [
    ['📅', 'In a meeting', 60],
    ['🍲', 'At lunch', 60],
    ['🚗', 'On the way', 30],
    ['🤒', 'Not feeling well', 'day'],
    ['🏠', 'Working from home', 'day'],
    ['🎧', 'Focusing', 120],
];

const lengths: [string, string][] = [
    ['', 'Until I clear it'],
    ['30', '30 minutes'],
    ['60', 'One hour'],
    ['120', 'Two hours'],
    ['240', 'Four hours'],
    ['day', 'Until tonight'],
    ['week', 'Until the end of the week'],
];

function end(length: string): string | null {
    if (!length) {
        return null;
    }

    const d = new Date();

    if (length === 'day' || length === 'week') {
        d.setDate(d.getDate() + (length === 'week' ? (7 - d.getDay()) % 7 : 0));
        d.setHours(23, 59, 0, 0);
    } else {
        d.setMinutes(d.getMinutes() + Number(length));
    }

    return d.toISOString();
}

export function StatusDialog({ onClose }: { onClose: () => void }) {
    const { status } = usePage().props.auth;
    const [emoji, setEmoji] = useState(status?.emoji ?? '💬');
    const [text, setText] = useState(status?.text ?? '');
    const [length, setLength] = useState('60');
    const [picking, setPicking] = useState(false);
    const send = (data: Record<string, string | null>) =>
        router.put('/office/chat/status', data, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: onClose,
            onError: showErrors,
        });

    return (
        <Modal open onClose={onClose} title={t('Set your status')}>
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    send({
                        status_emoji: emoji,
                        status_text: text.trim() || null,
                        status_until: end(length),
                    });
                }}
            >
                <div className="flex gap-2">
                    <button
                        type="button"
                        className="btn-outline text-xl"
                        aria-label={t('Choose an emoji')}
                        aria-expanded={picking}
                        onClick={() => setPicking(!picking)}
                    >
                        {emoji}
                    </button>
                    <input
                        className="form-input"
                        maxLength={100}
                        aria-label={t('What are you doing?')}
                        placeholder={t('What are you doing?')}
                        value={text}
                        onChange={(e) => setText(e.target.value)}
                    />
                </div>
                {picking && (
                    <div className="mt-2 rounded-2xl border border-(--o-border) p-2">
                        <EmojiPicker
                            onPick={(sign) => {
                                setEmoji(sign);
                                setPicking(false);
                            }}
                        />
                    </div>
                )}
                <div className="mt-3 flex flex-wrap gap-2">
                    {usual.map(([sign, name, minutes]) => (
                        <button
                            key={name}
                            type="button"
                            className="btn-outline btn-xs"
                            onClick={() => {
                                setEmoji(sign);
                                setText(t(name));
                                setLength(String(minutes ?? ''));
                            }}
                        >
                            {sign} {t(name)}
                        </button>
                    ))}
                </div>
                <label className="mt-4 block">
                    <span className="form-label block">{t('Clear it')}</span>
                    <select
                        className="form-select"
                        value={length}
                        onChange={(e) => setLength(e.target.value)}
                    >
                        {lengths.map(([value, name]) => (
                            <option key={value} value={value}>
                                {t(name)}
                            </option>
                        ))}
                    </select>
                </label>
                <p className="form-hint">
                    {t(
                        'Without a status, colleagues see it by themselves when you are on leave or in a meeting.',
                    )}
                </p>
                <div className="modal-footer">
                    {status?.emoji && (
                        <button
                            type="button"
                            className="btn-outline"
                            onClick={() =>
                                send({ status_emoji: null, status_text: null })
                            }
                        >
                            {t('Clear status')}
                        </button>
                    )}
                    <button className="btn-primary">{t('Save')}</button>
                </div>
            </form>
        </Modal>
    );
}

export function QuietDialog({ onClose }: { onClose: () => void }) {
    const { status } = usePage().props.auth;
    const [from, setFrom] = useState(status?.quiet_from ?? '');
    const [to, setTo] = useState(status?.quiet_to ?? '');
    const send = (data: Record<string, string | number | null>) =>
        router.put('/office/chat/quiet', data, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: onClose,
            onError: showErrors,
        });

    return (
        <Modal
            open
            onClose={onClose}
            title={t('Notifications')}
        >
            <ThisDevice />
            <h3 className="mt-6 border-t border-(--o-border) pt-4 font-semibold">
                {t('Do not disturb')}
            </h3>
            <p className="mb-4 text-xs text-(--o-muted)">
                {t(
                    'Nothing pops up and no chat emails are sent. Everything still waits for you under the bell.',
                )}
            </p>
            {status?.quiet && (
                <div className="mb-4 flex items-center justify-between gap-3 rounded-2xl bg-(--o-tint) p-4">
                    <span>
                        {status.dnd_until
                            ? t('On until :time.', {
                                  time: formatDateTime(status.dnd_until),
                              })
                            : t('On now, because of your quiet hours.')}
                    </span>
                    {status.dnd_until && (
                        <button
                            type="button"
                            className="btn-primary btn-xs"
                            onClick={() => send({ minutes: 0 })}
                        >
                            {t('Turn off')}
                        </button>
                    )}
                </div>
            )}
            <p className="form-label">{t('Turn on for')}</p>
            <div className="flex flex-wrap gap-2">
                {[
                    [30, '30 minutes'],
                    [60, 'One hour'],
                    [120, 'Two hours'],
                    [480, 'Eight hours'],
                ].map(([minutes, name]) => (
                    <button
                        key={minutes}
                        type="button"
                        className="btn-outline btn-xs"
                        onClick={() => send({ minutes })}
                    >
                        {t(String(name))}
                    </button>
                ))}
            </div>
            <form
                className="mt-6 border-t border-(--o-border) pt-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    send({ quiet_from: from || null, quiet_to: to || null });
                }}
            >
                <p className="form-label">{t('Quiet hours every day')}</p>
                <div className="flex flex-wrap items-center gap-2">
                    <input
                        type="time"
                        className="form-input w-auto!"
                        aria-label={t('From')}
                        value={from}
                        onChange={(e) => setFrom(e.target.value)}
                    />
                    <span>{t('to')}</span>
                    <input
                        type="time"
                        className="form-input w-auto!"
                        aria-label={t('To')}
                        value={to}
                        onChange={(e) => setTo(e.target.value)}
                    />
                    <button className="btn-primary">{t('Save')}</button>
                    <button
                        type="button"
                        className={cn(
                            'btn-outline',
                            !status?.quiet_from && 'hidden',
                        )}
                        onClick={() =>
                            send({ quiet_from: null, quiet_to: null })
                        }
                    >
                        {t('Remove')}
                    </button>
                </div>
            </form>
        </Modal>
    );
}

/** Notifications that arrive while the office is closed. */
function ThisDevice() {
    const [on, setOn] = useState<boolean | null>(null);
    const [busy, setBusy] = useState(false);
    useEffect(() => {
        void pushIsOn().then(setOn);
    }, []);
    const change = async () => {
        setBusy(true);

        try {
            await (on ? turnPushOff() : turnPushOn());
            setOn(!on);
        } catch (e) {
            toast.error(
                e instanceof Error ? e.message : t('Something went wrong.'),
            );
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className="flex flex-wrap items-center justify-between gap-3">
            <div className="min-w-48 flex-1">
                <h3 className="font-semibold">{t('On this device')}</h3>
                <p className="text-xs text-(--o-muted)">
                    {t(
                        canPush()
                            ? 'Shows messages on this phone or computer, also when the office is closed.'
                            : 'This browser cannot do it. On an iPhone, first add the office to the home screen from the share menu.',
                    )}
                </p>
            </div>
            {canPush() && (
                <button
                    type="button"
                    disabled={busy || on === null}
                    className={on ? 'btn-outline' : 'btn-primary'}
                    onClick={() => void change()}
                >
                    {t(on ? 'Turn off' : 'Turn on')}
                </button>
            )}
        </div>
    );
}
