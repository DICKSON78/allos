import { api } from '@/lib/api';

const sent = new Set<string>();

/** Tells the office when something breaks in the browser of a person, so that it does not depend on them to say so. */
export function watchErrors(): void {
    const send = (error: unknown) => {
        const message = error instanceof Error ? `${error.name}: ${error.message}` : String(error);

        // Lost connections and the noise of browser extensions are not mistakes of the program.
        if (!location.pathname.startsWith('/office') || sent.has(message) || sent.size > 5 || /ResizeObserver|The request failed|Failed to fetch|NetworkError|Load failed|AbortError|extension:\/\//.test(message + (error instanceof Error ? error.stack : ''))) {
            return;
        }

        sent.add(message);
        void api('/office/system/errors/report', 'POST', {
            message: message.slice(0, 2000),
            stack: error instanceof Error ? error.stack?.slice(0, 20000) : null,
            url: location.pathname,
        }).catch(() => {});
    };

    window.addEventListener('error', (e) => send(e.error ?? e.message));
    window.addEventListener('unhandledrejection', (e) => send(e.reason));
}
