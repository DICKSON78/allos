import { api } from '@/lib/api';

type Handler = (data: never) => void;
type Answer = {
    after: number;
    members: Record<string, { id: number }[]>;
    refused: string[];
    events: { id: number; channel: string; event: string; data: unknown }[];
};

const NOTIFICATION = 'Illuminate\\Notifications\\Events\\BroadcastNotificationCreated';

/** The part of an Echo channel that the office uses. */
class PollChannel {
    handlers: Record<string, Set<Handler>> = {};
    known: Map<number, unknown> | null = null;

    constructor(
        readonly full: string,
        private outbox: (event: string, data: unknown) => void,
    ) {}

    get name(): string {
        return this.full.slice(this.full.indexOf('-') + 1);
    }

    private on(event: string, fn: Handler): this {
        (this.handlers[event] ??= new Set()).add(fn);

        return this;
    }

    fire(event: string, data: unknown): void {
        this.handlers[event]?.forEach((fn) => fn(data as never));
    }

    listen(event: string, fn: Handler): this {
        return this.on(event.replace(/^\./, ''), fn);
    }

    notification(fn: Handler): this {
        return this.on(NOTIFICATION, fn);
    }

    listenForWhisper(event: string, fn: Handler): this {
        return this.on(`client-${event}`, fn);
    }

    here(fn: Handler): this {
        return this.on(':here', fn);
    }

    joining(fn: Handler): this {
        return this.on(':joining', fn);
    }

    leaving(fn: Handler): this {
        return this.on(':leaving', fn);
    }

    error(fn: Handler): this {
        return this.on(':error', fn);
    }

    whisper(event: string, data: unknown): this {
        this.outbox(event, data);

        return this;
    }

    present(people: { id: number }[]): void {
        const now = new Map(people.map((p) => [p.id, p]));

        if (this.known === null) {
            this.known = now;
            this.fire(':here', people);

            return;
        }

        const before = this.known;
        this.known = now;
        now.forEach((p, id) => before.has(id) || this.fire(':joining', p));
        before.forEach((p, id) => now.has(id) || this.fire(':leaving', p));
    }
}

/**
 * Does the work of Laravel Echo on a server where no socket is possible: asks every few seconds,
 * faster during a call, slower while the page is hidden.
 */
export class PollEcho {
    private page = crypto.randomUUID?.() ?? Array.from(crypto.getRandomValues(new Uint8Array(16)), (b) => b.toString(16).padStart(2, '0')).join('');
    private channels = new Map<string, PollChannel>();
    private outbox: { channel: string; event: string; data: unknown }[] = [];
    private seen = new Set<number>();
    private after: number | null = null;
    private timer: ReturnType<typeof setTimeout> | undefined;
    private busy = false;
    private soon = false;
    private lost = false;
    private connected = new Set<() => void>();

    readonly connector = {
        pusher: {
            connection: {
                bind: (_event: string, fn: () => void) => void this.connected.add(fn),
                unbind: (_event: string, fn: () => void) => void this.connected.delete(fn),
            },
        },
    };

    constructor() {
        document.addEventListener('visibilitychange', () => document.hidden || this.plan(0));
    }

    private(name: string): PollChannel {
        return this.open(`private-${name}`);
    }

    join(name: string): PollChannel {
        return this.open(`presence-${name}`);
    }

    leave(name: string): void {
        this.channels.delete(`private-${name}`);
        this.channels.delete(`presence-${name}`);
    }

    private open(full: string): PollChannel {
        let channel = this.channels.get(full);

        if (!channel) {
            channel = new PollChannel(full, (event, data) => {
                this.outbox.push({ channel: full.slice(full.indexOf('-') + 1), event, data });
                this.plan(150);
            });
            this.channels.set(full, channel);
            this.plan(50);
        }

        return channel;
    }

    private plan(wait: number): void {
        // A question is on its way: ask again right after it.
        if (this.busy) {
            this.soon = true;

            return;
        }

        clearTimeout(this.timer);
        this.timer = setTimeout(() => void this.ask(), wait);
    }

    private pause(): number {
        if (this.soon) {
            return 150;
        }

        if ([...this.channels.keys()].some((c) => c.startsWith('presence-call.'))) {
            return 1000;
        }

        return document.hidden ? 20000 : 3500;
    }

    private async ask(): Promise<void> {
        if (!this.channels.size) {
            return;
        }

        this.busy = true;
        this.soon = false;
        const sent = this.outbox.splice(0, 50);

        try {
            const answer = await api<Answer>('/office/live', 'POST', { page: this.page, after: this.after, channels: [...this.channels.keys()], sent });
            this.after = answer.after;

            // The first answer, and the first one after the network was gone.
            if (this.lost || !this.seen.size) {
                this.seen.add(0);
                this.connected.forEach((fn) => fn());
            }

            this.lost = false;
            answer.refused.forEach((name) => {
                this.channels.get(name)?.fire(':error', null);
                this.channels.delete(name);
            });
            Object.entries(answer.members).forEach(([name, people]) => this.channels.get(name)?.present(people));

            for (const e of answer.events) {
                if (!this.seen.has(e.id)) {
                    this.seen.add(e.id);
                    this.channels.get(`private-${e.channel}`)?.fire(e.event, e.data);
                    this.channels.get(`presence-${e.channel}`)?.fire(e.event, e.data);
                }
            }

            if (this.seen.size > 2000) {
                this.seen = new Set([0, ...[...this.seen].slice(-1000)]);
            }
        } catch {
            this.lost = true;
            this.outbox.unshift(...sent.filter((s) => s.event !== 'typing'));
            this.outbox.length = Math.min(this.outbox.length, 100);
        } finally {
            this.busy = false;
            clearTimeout(this.timer);
            this.timer = setTimeout(() => void this.ask(), this.lost ? 10000 : this.pause());
        }
    }
}
