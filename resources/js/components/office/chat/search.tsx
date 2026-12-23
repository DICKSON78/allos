import { Link } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Icon } from '@/components/icon';
import { failed } from '@/components/office/chat/conversation';
import { useShared } from '@/components/office/chat/types';
import type { Channel } from '@/components/office/chat/types';
import { Empty } from '@/components/office/ui';
import { api } from '@/lib/api';
import { formatDateTime } from '@/lib/format';
import { t } from '@/lib/i18n';

type Hit = {
    id: number;
    channel_id: number;
    body: string;
    created_at: string;
    user: string;
    channel: string;
    files: string[];
};

const none = { user_id: '', channel_id: '', from: '', to: '', files: '' };

export function Search({
    channels,
    onOpen,
}: {
    channels: Channel[];
    onOpen: () => void;
}) {
    const { users } = useShared();
    const [query, setQuery] = useState('');
    const [filter, setFilter] = useState(none);
    const [hits, setHits] = useState<Hit[] | null>(null);
    const filtered = Object.values(filter).some(Boolean);

    useEffect(() => {
        if (query.trim().length < 2 && !filtered) {
            setHits(null);

            return;
        }

        let current = true;
        const id = setTimeout(() => {
            const params = new URLSearchParams(
                Object.entries({ q: query, ...filter }).filter(([, v]) => v),
            );
            api<Hit[]>(`/office/chat/search?${params}`)
                .then((x) => current && setHits(x))
                .catch(failed);
        }, 250);

        return () => {
            current = false;
            clearTimeout(id);
        };
    }, [query, filter, filtered]);

    const change = (name: keyof typeof none, value: string) =>
        setFilter({ ...filter, [name]: value });

    return (
        <>
            <input
                autoFocus
                type="search"
                maxLength={100}
                className="form-input"
                aria-label={t('Search messages')}
                placeholder={t('Words or the name of a file')}
                value={query}
                onChange={(e) => setQuery(e.target.value)}
            />
            <div className="mt-3 grid gap-2 sm:grid-cols-2">
                <select
                    className="form-select"
                    aria-label={t('Written by')}
                    value={filter.user_id}
                    onChange={(e) => change('user_id', e.target.value)}
                >
                    <option value="">{t('Written by anybody')}</option>
                    {users.map((u) => (
                        <option key={u.id} value={u.id}>
                            {u.name}
                        </option>
                    ))}
                </select>
                <select
                    className="form-select"
                    aria-label={t('Conversation')}
                    value={filter.channel_id}
                    onChange={(e) => change('channel_id', e.target.value)}
                >
                    <option value="">{t('In every conversation')}</option>
                    {channels.map((c) => (
                        <option key={c.id} value={c.id}>
                            {c.type === 'dm' ? c.name : `#${c.name}`}
                        </option>
                    ))}
                </select>
                <label className="flex items-center gap-2">
                    <span className="w-10 text-(--o-muted)">{t('From')}</span>
                    <input
                        type="date"
                        className="form-input"
                        value={filter.from}
                        onChange={(e) => change('from', e.target.value)}
                    />
                </label>
                <label className="flex items-center gap-2">
                    <span className="w-10 text-(--o-muted)">{t('To')}</span>
                    <input
                        type="date"
                        className="form-input"
                        value={filter.to}
                        onChange={(e) => change('to', e.target.value)}
                    />
                </label>
                <label className="flex items-center gap-2.5">
                    <input
                        type="checkbox"
                        className="size-4 accent-(--o-primary)"
                        checked={!!filter.files}
                        onChange={(e) =>
                            change('files', e.target.checked ? '1' : '')
                        }
                    />
                    {t('Only messages with files')}
                </label>
                {filtered && (
                    <button
                        type="button"
                        className="btn-outline btn-xs justify-self-end"
                        onClick={() => setFilter(none)}
                    >
                        {t('Clear filters')}
                    </button>
                )}
            </div>
            {hits?.length === 0 && <Empty message={t('No messages found.')} />}
            <ul className="mt-3 max-h-96 overflow-y-auto">
                {hits?.map((h) => (
                    <li key={h.id}>
                        <Link
                            href={`/office/chat/${h.channel_id}?message=${h.id}`}
                            onClick={onOpen}
                            className="block rounded-xl p-3 hover:bg-(--o-tint)"
                        >
                            <span className="text-xs text-(--o-muted)">
                                {h.user} · {h.channel} ·{' '}
                                {formatDateTime(h.created_at)}
                            </span>
                            <span className="line-clamp-2 block">{h.body}</span>
                            {h.files.length > 0 && (
                                <span className="flex items-center gap-1.5 text-xs text-(--o-muted)">
                                    <Icon name="Paperclip" />
                                    <span className="truncate">
                                        {h.files.join(', ')}
                                    </span>
                                </span>
                            )}
                        </Link>
                    </li>
                ))}
            </ul>
        </>
    );
}
