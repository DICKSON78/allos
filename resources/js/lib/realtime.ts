import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { useEffect, useSyncExternalStore } from 'react';
import { PollEcho } from '@/lib/poll-echo';

export type ChatEvent = {
    action: 'created' | 'updated' | 'deleted';
    channel_id: number;
    message_id: number;
    parent_id: number | null;
    user_id: number;
};

export type NotificationEvent = {
    title: string;
    body: string;
    url: string;
    /** "Do not disturb" is on, so nothing pops up. */
    quiet?: boolean;
};

let echo: Echo<'reverb'> | null = null;

/** One connection per tab, opened the first time the office needs it. */
export function getEcho(): Echo<'reverb'> {
    // The server says how it sends live events. PollEcho has the same methods as far as the office uses them.
    if (!echo && document.querySelector('meta[name="live"]')?.getAttribute('content') === 'poll') {
        echo = new PollEcho() as unknown as Echo<'reverb'>;
    }

    echo ??= new Echo({
        broadcaster: 'reverb',
        Pusher,
        key: import.meta.env.VITE_REVERB_APP_KEY,
        wsHost: import.meta.env.VITE_REVERB_HOST,
        wsPort: Number(import.meta.env.VITE_REVERB_PORT ?? 80),
        wssPort: Number(import.meta.env.VITE_REVERB_PORT ?? 443),
        forceTLS: import.meta.env.VITE_REVERB_SCHEME === 'https',
        enabledTransports: ['ws', 'wss'],
    });

    return echo;
}

type Listeners = {
    chat: (event: ChatEvent) => void;
    notification: (event: NotificationEvent) => void;
    reconnected: () => void;
    status: () => void;
};

const listeners: { [K in keyof Listeners]: Set<Listeners[K]> } = {
    chat: new Set(),
    notification: new Set(),
    reconnected: new Set(),
    status: new Set(),
};

export function useRealtime<K extends keyof Listeners>(
    name: K,
    handler: Listeners[K],
): void {
    useEffect(() => {
        listeners[name].add(handler);

        return () => {
            listeners[name].delete(handler);
        };
    }, [name, handler]);
}

let online: number[] = [];
const onlineSubscribers = new Set<() => void>();

function setOnline(ids: number[]): void {
    online = ids;
    onlineSubscribers.forEach((notify) => notify());
}

export function useOnline(): number[] {
    return useSyncExternalStore(
        (notify) => {
            onlineSubscribers.add(notify);

            return () => onlineSubscribers.delete(notify);
        },
        () => online,
    );
}

/** Called once by the office layout. */
export function useOfficeConnection(userId: number): void {
    useEffect(() => {
        const connection = getEcho();
        const name = `App.Models.User.${userId}`;
        connection
            .private(name)
            .listen('.chat', (event: ChatEvent) =>
                listeners.chat.forEach((fn) => fn(event)),
            )
            .notification((event: NotificationEvent) =>
                listeners.notification.forEach((fn) => fn(event)),
            );
        connection
            .join('office')
            .listen('.status', () => listeners.status.forEach((fn) => fn()))
            .here((people: { id: number }[]) =>
                setOnline(people.map((p) => p.id)),
            )
            .joining((p: { id: number }) => setOnline([...online, p.id]))
            .leaving((p: { id: number }) =>
                setOnline(online.filter((id) => id !== p.id)),
            );

        // Anything sent while offline was missed, so pages reload their data.
        let connectedBefore = false;
        const socket = (connection.connector as { pusher: Pusher }).pusher
            .connection;
        const onConnected = () => {
            if (connectedBefore) {
                listeners.reconnected.forEach((fn) => fn());
            }

            connectedBefore = true;
        };
        socket.bind('connected', onConnected);

        return () => {
            socket.unbind('connected', onConnected);
            connection.leave(name);
            connection.leave('office');
        };
    }, [userId]);
}
