import type Echo from 'laravel-echo';
import { useSyncExternalStore } from 'react';
import { toast } from 'sonner';
import { api } from '@/lib/api';
import { t } from '@/lib/i18n';
import { getEcho } from '@/lib/realtime';
import type { Person } from '@/types/office';

/**
 * Voice and video calls. Sound and picture go straight between the browsers (WebRTC); our own
 * server only passes on the notes they need to find each other.
 *
 * Each connection carries one sound and one picture from the start, so switching the camera or
 * the shared screen only swaps the picture and nothing has to be agreed on again.
 */

type Media = { mic: boolean; camera: boolean; screen: boolean };
export type Peer = Person &
    Media & { stream: MediaStream; connected: boolean };
export type CallState = Media & {
    id: number;
    channelId: number;
    name: string;
    picture: MediaStream | null;
    peers: Peer[];
};

type Entry = {
    id: number;
    channel_id: number;
    name: string;
    servers: RTCIceServer[];
};
type Signal = {
    from: number;
    /** Empty means everybody. */
    to?: number;
    /** Which attempt to connect this belongs to. */
    link?: string;
    offer?: RTCSessionDescriptionInit;
    answer?: RTCSessionDescriptionInit;
    candidate?: RTCIceCandidateInit;
    media?: Media;
};
type Link = {
    id: string;
    pc: RTCPeerConnection;
    waiting: RTCIceCandidateInit[];
};

let state: CallState | null = null;
const subscribers = new Set<() => void>();
const links = new Map<number, Link>();
let me = 0;
let servers: RTCIceServer[] = [];
let sound: MediaStreamTrack | null = null;
let picture: MediaStreamTrack | null = null;
let room: ReturnType<Echo<'reverb'>['join']> | null = null;
let pulse: ReturnType<typeof setInterval> | undefined;

function set(change: Partial<CallState>): void {
    if (state) {
        state = { ...state, ...change };
        subscribers.forEach((fn) => fn());
    }
}

function setPeer(person: Person, change: Partial<Peer>): void {
    if (!state) {
        return;
    }

    const known = state.peers.find((p) => p.id === person.id);
    const next: Peer = {
        mic: true,
        camera: false,
        screen: false,
        connected: false,
        stream: new MediaStream(),
        ...known,
        ...person,
        ...change,
    };
    set({
        peers: known
            ? state.peers.map((p) => (p.id === person.id ? next : p))
            : [...state.peers, next],
    });
}

export function useCall(): CallState | null {
    return useSyncExternalStore(
        (notify) => {
            subscribers.add(notify);

            return () => subscribers.delete(notify);
        },
        () => state,
        () => null,
    );
}

/** The office layout tells who is signed in. */
export const setCaller = (id: number) => {
    me = id;
};

export const startCall = (channelId: number) =>
    enter(`/office/chat/${channelId}/call`);

export const joinCall = (id: number) => enter(`/office/chat/calls/${id}/join`);

async function enter(url: string): Promise<void> {
    if (state) {
        toast.error(t('Leave the call you are in first.'));

        return;
    }

    if (!navigator.mediaDevices || !window.RTCPeerConnection) {
        toast.error(t('Calls need a secure (https) address and a new browser.'));

        return;
    }

    try {
        sound = (await navigator.mediaDevices.getUserMedia({ audio: true }))
            .getAudioTracks()[0];
    } catch {
        sound = null;
        toast.warning(
            t('The browser cannot use the microphone, so you can only listen.'),
        );
    }

    try {
        const call = await api<Entry>(url, 'POST');
        servers = call.servers;
        state = {
            id: call.id,
            channelId: call.channel_id,
            name: call.name,
            mic: sound !== null,
            camera: false,
            screen: false,
            picture: null,
            peers: [],
        };
        subscribers.forEach((fn) => fn());
        listen(call.id);
    } catch (e) {
        sound?.stop();
        sound = null;
        toast.error(e instanceof Error ? e.message : t('Something went wrong.'));
    }
}

const send = (signal: Omit<Signal, 'from'>) =>
    room?.whisper('signal', { ...signal, from: me });

const media = (): Media => ({
    mic: state?.mic ?? false,
    camera: state?.camera ?? false,
    screen: state?.screen ?? false,
});

function listen(id: number): void {
    room = getEcho().join(`call.${id}`);
    room.here((people: Person[]) => {
        // Whoever comes in calls the ones who are there already.
        for (const person of people) {
            if (person.id !== me && !links.has(person.id)) {
                setPeer(person, {});
                void offer(person);
            }
        }

        send({ media: media() });
    })
        .joining((person: Person) => {
            drop(person.id);
            setPeer(person, { connected: false });
            send({ to: person.id, media: media() });
        })
        .leaving((person: Person) => {
            drop(person.id);
            set({ peers: state?.peers.filter((p) => p.id !== person.id) });
        })
        .listenForWhisper('signal', (s: Signal) => {
            if (s.from !== me && (s.to === undefined || s.to === me)) {
                receive(s).catch(() => undefined);
            }
        })
        .error(() => {
            toast.error(t('The connection for this call was refused.'));
            void leaveCall();
        });
    pulse = setInterval(() => {
        api<{ ended: boolean }>(`/office/chat/calls/${id}/alive`, 'POST')
            .then((x) => x.ended && void leaveCall())
            .catch(() => undefined);
    }, 30000);
    window.addEventListener('pagehide', closing);
}

const closing = () => void leaveCall();

function drop(id: number): void {
    links.get(id)?.pc.close();
    links.delete(id);
}

function connect(person: Person, id: string): Link {
    drop(person.id);
    const pc = new RTCPeerConnection({ iceServers: servers });
    const link: Link = { id, pc, waiting: [] };
    links.set(person.id, link);
    pc.onicecandidate = (e) => {
        if (e.candidate) {
            send({
                to: person.id,
                link: id,
                candidate: e.candidate.toJSON(),
            });
        }
    };
    pc.ontrack = (e) => {
        const old = state?.peers.find((p) => p.id === person.id);
        setPeer(person, {
            stream: new MediaStream([
                ...(old?.stream
                    .getTracks()
                    .filter((x) => x.kind !== e.track.kind) ?? []),
                e.track,
            ]),
        });
    };
    pc.onconnectionstatechange = () => {
        if (links.get(person.id) !== link) {
            return;
        }

        setPeer(person, { connected: pc.connectionState === 'connected' });

        // One side tries again, or both would do it at the same time.
        if (pc.connectionState === 'failed' && me < person.id) {
            setTimeout(() => {
                if (state && links.get(person.id) === link) {
                    void offer(person);
                }
            }, 1000);
        }
    };

    return link;
}

async function offer(person: Person): Promise<void> {
    const link = connect(
        person,
        `${me}-${Math.random().toString(36).slice(2)}`,
    );
    link.pc.addTransceiver(sound ?? 'audio', { direction: 'sendrecv' });
    link.pc.addTransceiver(picture ?? 'video', { direction: 'sendrecv' });
    await link.pc.setLocalDescription();
    send({
        to: person.id,
        link: link.id,
        offer: link.pc.localDescription?.toJSON() as RTCSessionDescriptionInit,
    });
}

async function receive(s: Signal): Promise<void> {
    const person = state?.peers.find((p) => p.id === s.from);

    if (!person) {
        return;
    }

    if (s.media) {
        setPeer({ id: person.id, name: person.name }, s.media);
    }

    if (s.offer && s.link) {
        const link = connect({ id: person.id, name: person.name }, s.link);
        await link.pc.setRemoteDescription(s.offer);

        for (const slot of link.pc.getTransceivers()) {
            slot.direction = 'sendrecv';
            await slot.sender.replaceTrack(
                slot.receiver.track.kind === 'audio' ? sound : picture,
            );
        }

        await link.pc.setLocalDescription();
        send({
            to: s.from,
            link: link.id,
            answer: link.pc.localDescription?.toJSON() as RTCSessionDescriptionInit,
        });
        await flush(link);
    }

    const link = links.get(s.from);

    if (!link || link.id !== s.link) {
        return;
    }

    if (s.answer) {
        await link.pc.setRemoteDescription(s.answer);
        await flush(link);
    }

    if (s.candidate) {
        if (link.pc.remoteDescription) {
            await link.pc.addIceCandidate(s.candidate);
        } else {
            link.waiting.push(s.candidate);
        }
    }
}

async function flush(link: Link): Promise<void> {
    for (const candidate of link.waiting.splice(0)) {
        await link.pc.addIceCandidate(candidate);
    }
}

export function toggleMic(): void {
    if (!sound) {
        toast.error(t('The browser cannot use the microphone.'));

        return;
    }

    sound.enabled = !sound.enabled;
    set({ mic: sound.enabled });
    send({ media: media() });
}

export const toggleCamera = () =>
    state?.camera
        ? show(null, {})
        : capture(
              () =>
                  navigator.mediaDevices.getUserMedia({
                      video: { width: { ideal: 640 }, height: { ideal: 480 } },
                  }),
              { camera: true },
          );

export const toggleScreen = () =>
    state?.screen
        ? show(null, {})
        : capture(() => navigator.mediaDevices.getDisplayMedia({ video: true }), {
              screen: true,
          });

async function capture(
    get: () => Promise<MediaStream>,
    kind: Partial<Media>,
): Promise<void> {
    try {
        const track = (await get()).getVideoTracks()[0];

        if (!state) {
            track.stop();

            return;
        }

        // The browser has its own button to stop sharing.
        track.onended = () => {
            if (picture === track) {
                void show(null, {});
            }
        };
        await show(track, kind);
    } catch {
        toast.error(
            t(
                kind.screen
                    ? 'The screen was not shared.'
                    : 'The browser cannot use the camera.',
            ),
        );
    }
}

async function show(
    track: MediaStreamTrack | null,
    kind: Partial<Media>,
): Promise<void> {
    picture?.stop();
    picture = track;
    set({
        camera: false,
        screen: false,
        ...kind,
        picture: track ? new MediaStream([track]) : null,
    });
    send({ media: media() });
    await Promise.all(
        [...links.values()].map((link) =>
            link.pc
                .getTransceivers()
                .find((x) => x.receiver.track.kind === 'video')
                ?.sender.replaceTrack(track),
        ),
    );
}

export async function leaveCall(): Promise<void> {
    if (!state) {
        return;
    }

    const { id } = state;
    state = null;
    clearInterval(pulse);
    window.removeEventListener('pagehide', closing);
    [...links.keys()].forEach(drop);
    sound?.stop();
    picture?.stop();
    sound = null;
    picture = null;
    room = null;
    getEcho().leave(`call.${id}`);
    subscribers.forEach((fn) => fn());
    await api(`/office/chat/calls/${id}/leave`, 'POST').catch(() => undefined);
}
