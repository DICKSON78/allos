import { Link } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import { Avatar } from '@/components/office/ui';
import {
    leaveCall,
    toggleCamera,
    toggleMic,
    toggleScreen,
    useCall,
} from '@/lib/call';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';

/** The call somebody is in. It stays open while they use the rest of the office. */
export function CallDock() {
    const call = useCall();
    const [large, setLarge] = useState(false);

    if (!call) {
        return null;
    }

    const sharing = call.peers.find((p) => p.screen);
    const many = call.peers.length + 1;

    return (
        <section
            aria-label={t('Call')}
            className={cn(
                'fixed z-40 flex flex-col overflow-hidden rounded-3xl border border-white/10 bg-(--o-shell-surface) text-white shadow-lg',
                large
                    ? 'inset-3 md:inset-8'
                    : 'top-36 right-3 w-[calc(100vw-24px)] max-w-88',
            )}
        >
            <header className="flex items-center gap-2 px-4 pt-3">
                <Link
                    href={`/office/chat/${call.channelId}`}
                    className="min-w-0 flex-1 truncate font-semibold hover:underline"
                >
                    {call.name}
                </Link>
                <span className="text-xs text-white/70">
                    {many === 1
                        ? t('Waiting for others')
                        : t(':n people', { n: many })}
                </span>
                <button
                    type="button"
                    className="p-1.5 text-white/70 hover:text-white"
                    aria-label={t(large ? 'Make smaller' : 'Make larger')}
                    title={t(large ? 'Make smaller' : 'Make larger')}
                    onClick={() => setLarge(!large)}
                >
                    <Icon name={large ? 'CornersIn' : 'CornersOut'} size={18} />
                </button>
            </header>
            <div
                className={cn(
                    'grid min-h-0 flex-1 gap-2 p-3',
                    large ? 'auto-rows-fr' : 'max-h-72 overflow-y-auto',
                    many > 1 && 'grid-cols-2',
                    large && many > 4 && 'md:grid-cols-3',
                )}
            >
                <Tile
                    name={t('You')}
                    fullName={t('You')}
                    picture={call.picture}
                    mic={call.mic}
                    mirror={call.camera}
                    connected
                    fit={call.screen}
                />
                {call.peers.map((p) => (
                    <Tile
                        key={p.id}
                        name={p.name}
                        fullName={p.name}
                        sound={p.stream}
                        picture={p.camera || p.screen ? p.stream : null}
                        mic={p.mic}
                        connected={p.connected}
                        fit={p.screen}
                        wide={p.id === sharing?.id}
                    />
                ))}
            </div>
            <footer className="flex justify-center gap-2 px-4 pb-4">
                <Control
                    icon={call.mic ? 'Microphone' : 'MicrophoneSlash'}
                    name={call.mic ? 'Turn microphone off' : 'Turn microphone on'}
                    on={call.mic}
                    onClick={toggleMic}
                />
                <Control
                    icon={call.camera ? 'VideoCamera' : 'VideoCameraSlash'}
                    name={call.camera ? 'Turn camera off' : 'Turn camera on'}
                    on={call.camera}
                    onClick={() => void toggleCamera()}
                />
                {'getDisplayMedia' in (navigator.mediaDevices ?? {}) && (
                    <Control
                        icon="Screencast"
                        name={call.screen ? 'Stop sharing' : 'Share your screen'}
                        on={call.screen}
                        onClick={() => void toggleScreen()}
                    />
                )}
                <button
                    type="button"
                    className="grid size-11 place-items-center rounded-full bg-(--o-danger) text-white"
                    aria-label={t('Leave the call')}
                    title={t('Leave the call')}
                    onClick={() => void leaveCall()}
                >
                    <Icon name="PhoneDisconnect" size={20} />
                </button>
            </footer>
        </section>
    );
}

function Control({
    icon,
    name,
    on,
    onClick,
}: {
    icon: IconName;
    name: string;
    on: boolean;
    onClick: () => void;
}) {
    return (
        <button
            type="button"
            aria-label={t(name)}
            title={t(name)}
            aria-pressed={on}
            onClick={onClick}
            className={cn(
                'grid size-11 place-items-center rounded-full',
                on ? 'bg-white text-(--o-primary-dark)' : 'bg-white/15',
            )}
        >
            <Icon name={icon} size={20} />
        </button>
    );
}

function Tile({
    name,
    fullName,
    sound,
    picture,
    mic,
    connected,
    mirror,
    fit,
    wide,
}: {
    name: string;
    fullName: string;
    sound?: MediaStream;
    picture: MediaStream | null;
    mic: boolean;
    connected: boolean;
    mirror?: boolean;
    fit?: boolean;
    wide?: boolean;
}) {
    const video = useRef<HTMLVideoElement>(null);
    const audio = useRef<HTMLAudioElement>(null);
    useEffect(() => {
        if (video.current) {
            video.current.srcObject = picture;
        }
    }, [picture]);
    useEffect(() => {
        if (audio.current && sound) {
            audio.current.srcObject = sound;
            audio.current.play().catch(() => undefined);
        }
    }, [sound]);

    return (
        <div
            className={cn(
                'relative grid min-h-28 place-items-center overflow-hidden rounded-2xl bg-white/10',
                wide && 'order-first col-span-full row-span-3 min-h-40',
            )}
        >
            {sound && <audio ref={audio} autoPlay />}
            {picture ? (
                <video
                    ref={video}
                    autoPlay
                    playsInline
                    muted
                    className={cn(
                        'absolute inset-0 size-full',
                        fit ? 'object-contain' : 'object-cover',
                        mirror && '-scale-x-100',
                    )}
                />
            ) : (
                <Avatar name={fullName} size={52} />
            )}
            <span className="absolute bottom-1.5 left-1.5 inline-flex max-w-[calc(100%-12px)] items-center gap-1 rounded-lg bg-black/50 px-2 py-0.5 text-xs">
                {!mic && (
                    <Icon name="MicrophoneSlash" label={t('Microphone off')} />
                )}
                <span className="truncate">
                    {connected ? name : t(':name, connecting…', { name })}
                </span>
            </span>
        </div>
    );
}
