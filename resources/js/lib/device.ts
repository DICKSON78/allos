import { useSyncExternalStore } from 'react';
import { api } from '@/lib/api';
import { t } from '@/lib/i18n';

/** Installing the office like an app, and its notifications while it is closed. */

type InstallEvent = Event & { prompt: () => Promise<unknown> };

let install: InstallEvent | null = null;
const subscribers = new Set<() => void>();
const tell = () => subscribers.forEach((fn) => fn());

/** Called once by the office layout. */
export function prepareDevice(): () => void {
    const offered = (e: Event) => {
        e.preventDefault();
        install = e as InstallEvent;
        tell();
    };
    const installed = () => {
        install = null;
        tell();
    };
    window.addEventListener('beforeinstallprompt', offered);
    window.addEventListener('appinstalled', installed);
    navigator.serviceWorker?.register('/sw.js').catch(() => undefined);

    return () => {
        window.removeEventListener('beforeinstallprompt', offered);
        window.removeEventListener('appinstalled', installed);
    };
}

/** Opens the browser's own question. Empty when the browser does not offer it. */
export function useInstall(): (() => void) | null {
    const event = useSyncExternalStore(
        (notify) => {
            subscribers.add(notify);

            return () => subscribers.delete(notify);
        },
        () => install,
        () => null,
    );

    return event
        ? () => {
              void event.prompt();
              install = null;
              tell();
          }
        : null;
}

const bytes = (key: string) =>
    Uint8Array.from(
        atob(key.replace(/-/g, '+').replace(/_/g, '/')),
        (c) => c.charCodeAt(0),
    );

export const canPush = () =>
    'serviceWorker' in navigator &&
    'PushManager' in window &&
    'Notification' in window;

export async function pushIsOn(): Promise<boolean> {
    if (!canPush() || Notification.permission !== 'granted') {
        return false;
    }

    const ready = await navigator.serviceWorker.getRegistration();

    return !!(await ready?.pushManager.getSubscription());
}

export async function turnPushOn(): Promise<void> {
    if ((await Notification.requestPermission()) !== 'granted') {
        throw new Error(
            t('The browser blocks notifications for this site. Allow them in its settings.'),
        );
    }

    const ready = await navigator.serviceWorker.ready;
    const { key } = await api<{ key: string }>('/office/push');
    // A subscription made for other keys has to go first.
    await (await ready.pushManager.getSubscription())?.unsubscribe();
    const device = await ready.pushManager.subscribe({
        userVisibleOnly: true,
        applicationServerKey: bytes(key),
    });

    try {
        await api(
            '/office/push',
            'POST',
            device.toJSON() as Record<string, unknown>,
        );
    } catch (e) {
        await device.unsubscribe();

        throw e;
    }
}

export async function turnPushOff(): Promise<void> {
    const ready = await navigator.serviceWorker?.getRegistration();
    const device = await ready?.pushManager?.getSubscription();

    if (device) {
        await api('/office/push', 'DELETE', { endpoint: device.endpoint });
        await device.unsubscribe();
    }
}
