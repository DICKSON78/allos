import { useEffect, useMemo, useState } from 'react';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';

type Emoji = { sign: string; name: string };

const KEY = 'allos-emoji';

/** The ones this person used last, kept in the browser. */
const recent = (): string[] => {
    try {
        return JSON.parse(localStorage.getItem(KEY) ?? '[]') as string[];
    } catch {
        return [];
    }
};

export const remember = (sign: string) => {
    try {
        localStorage.setItem(
            KEY,
            JSON.stringify(
                [sign, ...recent().filter((x) => x !== sign)].slice(0, 16),
            ),
        );
    } catch {
        // A browser that keeps nothing still lets people choose.
    }
};

const tabs: Record<string, string> = {
    Smileys: '😀',
    People: '👋',
    Nature: '🐻',
    Food: '🍔',
    Travel: '✈️',
    Activities: '⚽',
    Objects: '💡',
    Symbols: '❤️',
    Flags: '🇹🇿',
};

export function EmojiPicker({
    onPick,
    quick = [],
}: {
    onPick: (sign: string) => void;
    quick?: string[];
}) {
    const [all, setAll] = useState<Record<string, Emoji[]> | null>(null);
    const [query, setQuery] = useState('');
    const [group, setGroup] = useState('Smileys');
    const [used] = useState(recent);

    useEffect(() => {
        let current = true;
        // The list is long, so it loads only when somebody opens the picker.
        void import('@/lib/emoji-data').then(({ emojiData }) => {
            if (current) {
                setAll(
                    Object.fromEntries(
                        Object.entries(emojiData).map(([name, list]) => [
                            name,
                            list.split('|').map((x) => {
                                const cut = x.indexOf(' ');

                                return {
                                    sign: x.slice(0, cut),
                                    name: x.slice(cut + 1),
                                };
                            }),
                        ]),
                    ),
                );
            }
        });

        return () => {
            current = false;
        };
    }, []);

    const shown = useMemo(() => {
        if (!all) {
            return [];
        }

        const words = query.toLowerCase().trim().split(/\s+/).filter(Boolean);

        return words.length
            ? Object.values(all)
                  .flat()
                  .filter((e) =>
                      words.every((w) => e.name.toLowerCase().includes(w)),
                  )
                  .slice(0, 120)
            : all[group];
    }, [all, query, group]);
    const pick = (sign: string) => {
        remember(sign);
        onPick(sign);
    };
    const first = [...new Set([...used, ...quick])].slice(0, 16);

    return (
        <div className="w-72 max-w-full">
            <input
                autoFocus
                type="search"
                className="form-input mb-1.5"
                placeholder={t('Search emoji')}
                aria-label={t('Search emoji')}
                value={query}
                onChange={(e) => setQuery(e.target.value)}
                onKeyDown={(e) => {
                    if (e.key === 'Enter') {
                        e.preventDefault();

                        if (query && shown[0]) {
                            pick(shown[0].sign);
                        }
                    }
                }}
            />
            {!query && first.length > 0 && (
                <div className="mb-1.5 grid grid-cols-8 border-b border-(--o-border) pb-1.5">
                    {first.map((sign) => (
                        <Sign key={sign} sign={sign} onPick={pick} />
                    ))}
                </div>
            )}
            <div className="grid h-48 auto-rows-min grid-cols-8 overflow-y-auto">
                {shown.map((e) => (
                    <Sign
                        key={e.sign}
                        sign={e.sign}
                        name={e.name}
                        onPick={pick}
                    />
                ))}
                {all && shown.length === 0 && (
                    <p className="col-span-8 p-4 text-center text-(--o-muted)">
                        {t('Nothing found.')}
                    </p>
                )}
            </div>
            {!query && (
                <div className="mt-1.5 flex justify-between border-t border-(--o-border) pt-1.5">
                    {Object.entries(tabs).map(([name, sign]) => (
                        <button
                            key={name}
                            type="button"
                            title={t(name)}
                            aria-label={t(name)}
                            aria-pressed={group === name}
                            onClick={() => setGroup(name)}
                            className={cn(
                                'rounded-lg p-1 text-base',
                                group === name
                                    ? 'bg-(--o-primary-light)'
                                    : 'hover:bg-(--o-tint)',
                            )}
                        >
                            {sign}
                        </button>
                    ))}
                </div>
            )}
        </div>
    );
}

function Sign({
    sign,
    name,
    onPick,
}: {
    sign: string;
    name?: string;
    onPick: (sign: string) => void;
}) {
    return (
        <button
            type="button"
            title={name}
            aria-label={name ?? sign}
            className="rounded-lg p-1 text-xl leading-7 hover:bg-(--o-tint)"
            onClick={() => onPick(sign)}
        >
            {sign}
        </button>
    );
}
