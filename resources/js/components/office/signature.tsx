import { usePage } from '@inertiajs/react';
import type { PointerEvent } from 'react';
import { useRef, useState } from 'react';
import { Icon } from '@/components/icon';
import { formatDateTime } from '@/lib/format';
import { t } from '@/lib/i18n';

export type SignatureData = {
    id: number;
    purpose: string;
    name: string;
    strokes: number[][] | null;
    created_at: string;
    code?: string | null;
};

/** The sheet people sign on. App\Rules\SignatureRule expects the same size. */
const W = 600;
const H = 200;

const points = (line: number[]) =>
    line.reduce(
        (out, n, i) => out + n + (i % 2 ? ' ' : ','),
        '',
    );

function Lines({ strokes }: { strokes: number[][] }) {
    return (
        <g
            fill="none"
            stroke="#17233f"
            strokeWidth={4}
            strokeLinecap="round"
            strokeLinejoin="round"
        >
            {strokes.map((s, i) => (
                <polyline key={i} points={points(s)} />
            ))}
        </g>
    );
}

/** Draw with a finger, pen or mouse. The value is JSON, ready for the server. */
export function SignaturePad({
    value,
    onChange,
    label,
    name,
    fresh = false,
}: {
    value: string;
    onChange: (value: string) => void;
    label: string;
    /** Who signs, when it is not the person signed in. */
    name?: string;
    /** Only by hand, without the saved signature. */
    fresh?: boolean;
}) {
    const { user, signature: hasSaved } = usePage().props.auth;
    const canUseSaved = !!hasSaved && !name && !fresh;
    const [saved, setSaved] = useState(canUseSaved);
    const signer = name ?? user?.name ?? '';
    const [strokes, setStrokes] = useState<number[][]>([]);
    const [typing, setTyping] = useState(false);
    const drawing = useRef<number[] | null>(null);

    const at = (e: PointerEvent<SVGSVGElement>) => {
        const box = e.currentTarget.getBoundingClientRect();
        const fit = (n: number, max: number) =>
            Math.round(Math.min(max, Math.max(0, n * max)));

        return [
            fit((e.clientX - box.left) / box.width, W),
            fit((e.clientY - box.top) / box.height, H),
        ];
    };
    const set = (lines: number[][]) => {
        setStrokes(lines);
        onChange(lines.length ? JSON.stringify(lines) : '');
    };
    const end = () => {
        if (drawing.current) {
            // A dot needs two points to be visible.
            const line =
                drawing.current.length === 2
                    ? [...drawing.current, ...drawing.current]
                    : drawing.current;
            drawing.current = null;
            set([...strokes.slice(0, -1), line]);
        }
    };

    if (saved) {
        const password = value ? (JSON.parse(value) as { password: string }).password : '';

        return (
            <div>
                <p className="mb-2 flex items-center gap-2 text-sm">
                    <Icon name="PenNib" /> {t('Your saved signature is used.')}
                </p>
                <input
                    type="password"
                    className="form-input"
                    autoComplete="current-password"
                    aria-label={t('Your password')}
                    placeholder={t('Your password')}
                    value={password}
                    onChange={(e) => onChange(e.target.value ? JSON.stringify({ saved: true, password: e.target.value }) : '')}
                />
                <button
                    type="button"
                    className="mt-1.5 text-xs font-medium text-(--o-primary-dark) hover:underline"
                    onClick={() => {
                        setSaved(false);
                        set([]);
                    }}
                >
                    {t('Sign by hand instead')}
                </button>
            </div>
        );
    }

    if (typing) {
        const typed = value ? (JSON.parse(value) as { typed: string }).typed : '';

        return (
            <div>
                <input
                    className="form-input"
                    aria-label={label}
                    placeholder={signer}
                    value={typed}
                    onChange={(e) =>
                        onChange(
                            e.target.value
                                ? JSON.stringify({ typed: e.target.value })
                                : '',
                        )
                    }
                />
                <p className="form-hint">
                    {t('Type your full name: :name', { name: signer })}
                </p>
                <button
                    type="button"
                    className="mt-1 text-xs font-medium text-(--o-primary-dark) hover:underline"
                    onClick={() => {
                        setTyping(false);
                        set([]);
                    }}
                >
                    {t('Draw instead')}
                </button>
            </div>
        );
    }

    return (
        <div>
            <div className="relative overflow-hidden rounded-[14px] border border-(--o-input-border) bg-white">
                <svg
                    viewBox={`0 0 ${W} ${H}`}
                    className="block w-full cursor-crosshair touch-none"
                    role="img"
                    aria-label={label}
                    onPointerDown={(e) => {
                        e.currentTarget.setPointerCapture(e.pointerId);
                        drawing.current = at(e);
                        setStrokes([...strokes, drawing.current]);
                    }}
                    onPointerMove={(e) => {
                        const line = drawing.current;

                        if (!line) {
                            return;
                        }

                        const [x, y] = at(e);

                        // Skipping tiny moves keeps the signature small.
                        if (
                            Math.abs(x - line[line.length - 2]) +
                                Math.abs(y - line[line.length - 1]) >=
                            4
                        ) {
                            drawing.current = [...line, x, y];
                            setStrokes([
                                ...strokes.slice(0, -1),
                                drawing.current,
                            ]);
                        }
                    }}
                    onPointerUp={end}
                    onPointerCancel={end}
                >
                    <line
                        x1={40}
                        x2={W - 40}
                        y1={160}
                        y2={160}
                        stroke="#c3cfe0"
                        strokeWidth={1.5}
                        strokeDasharray="6 6"
                    />
                    <Lines strokes={strokes} />
                </svg>
                {strokes.length === 0 && (
                    <span className="pointer-events-none absolute inset-0 grid place-content-center text-(--o-muted)">
                        {t('Sign here')}
                    </span>
                )}
            </div>
            <div className="mt-1.5 flex flex-wrap justify-between gap-x-4 gap-y-1 text-xs font-medium text-(--o-primary-dark)">
                {canUseSaved && (
                    <button
                        type="button"
                        className="hover:underline"
                        onClick={() => {
                            set([]);
                            setSaved(true);
                        }}
                    >
                        {t('Use my saved signature')}
                    </button>
                )}
                {!fresh && <button
                    type="button"
                    className="hover:underline"
                    onClick={() => {
                        set([]);
                        setTyping(true);
                    }}
                >
                    {t('Type my name instead')}
                </button>}
                <button
                    type="button"
                    className="inline-flex items-center gap-1 hover:underline"
                    onClick={() => set([])}
                >
                    <Icon name="ArrowClockwise" />
                    {t('Clear')}
                </button>
            </div>
        </div>
    );
}

export function SignatureView({
    signature,
    title,
}: {
    signature?: SignatureData;
    title?: string;
}) {
    return (
        <figure className="min-w-0">
            {title && (
                <figcaption className="mb-1 text-xs text-(--o-muted)">
                    {title}
                </figcaption>
            )}
            {!signature ? (
                <p className="py-6 text-(--o-muted)">{t('Not signed yet')}</p>
            ) : (
                <>
                    {signature.strokes ? (
                        <svg
                            viewBox={`0 0 ${W} ${H}`}
                            className="block w-full max-w-60"
                            role="img"
                            aria-label={t('Signature of :name', {
                                name: signature.name,
                            })}
                        >
                            <Lines strokes={signature.strokes} />
                        </svg>
                    ) : (
                        <p className="py-4 text-2xl italic">{signature.name}</p>
                    )}
                    <p className="border-t border-(--o-border) pt-1.5 font-medium">
                        {signature.name}
                    </p>
                    <p className="text-xs text-(--o-muted)">
                        {formatDateTime(signature.created_at)}
                        {signature.code && <> · <a href={`/verify/${signature.code}`} target="_blank" rel="noopener" className="text-(--o-primary-dark) hover:underline">{t('Check')}</a></>}
                    </p>
                </>
            )}
        </figure>
    );
}
