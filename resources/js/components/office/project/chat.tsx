import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Conversation } from '@/components/office/chat/conversation';
import { SharedContext } from '@/components/office/chat/types';
import type { Open, Shared } from '@/components/office/chat/types';
import { Empty } from '@/components/office/ui';
import { api } from '@/lib/api';
import { t } from '@/lib/i18n';

/** The project's channel, next to its tasks. */
export function ProjectChat({ channelId }: { channelId: number }) {
    const { user } = usePage().props.auth;
    const [data, setData] = useState<(Open & { shared: Shared }) | null>(null);
    const [problem, setProblem] = useState('');

    useEffect(() => {
        let current = true;
        api<Open & { shared: Shared }>(`/office/chat/${channelId}/open`)
            .then((x) => current && setData(x))
            .catch(() => {
                if (current) {
                    setProblem(
                        t('Only members of the project can read its chat.'),
                    );
                }
            });

        return () => {
            current = false;
        };
    }, [channelId, user.id]);

    return (
        <div className="flex h-[calc(100dvh-220px)] min-h-120 overflow-hidden rounded-3xl border border-(--o-border) bg-white">
            {data ? (
                <SharedContext value={data.shared}>
                    <Conversation open={data} embedded />
                </SharedContext>
            ) : (
                <div className="grid flex-1 place-items-center">
                    <Empty
                        icon="ChatsCircle"
                        message={problem || t('Loading…')}
                    />
                </div>
            )}
        </div>
    );
}
