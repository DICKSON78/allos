import { useId, useRef } from 'react';
import type { ReactNode } from 'react';
import { Icon } from '@/components/icon';

export const siteField = 'mt-2 w-full rounded-xl border border-[#d5dde8] bg-white px-4 py-3 outline-none focus:border-cyan-brand focus:ring-2 focus:ring-cyan-brand/20';

export function Labelled({ label, error, children }: { label: string; error?: string; children: (id: string) => ReactNode }) {
    const id = useId();

    return (
        <div>
            <label htmlFor={id} className="font-medium">{label}</label>
            {children(id)}
            {error && <p role="alert" className="mt-1.5 text-sm text-red-700">{error}</p>}
        </div>
    );
}

/** Pictures and documents that go with a request to support. */
export function SiteFiles({ files, onChange, accept, errors }: { files: File[]; onChange: (files: File[]) => void; accept: string; errors: Partial<Record<string, string>> }) {
    const input = useRef<HTMLInputElement>(null);
    const wrong = Object.entries(errors).filter(([k]) => k.startsWith('files'));

    return (
        <div>
            <div className="flex flex-wrap items-center gap-2.5">
                <button type="button" onClick={() => input.current?.click()} className="inline-flex items-center gap-2 rounded-xl border border-[#d5dde8] px-4 py-2.5 font-medium text-brand hover:bg-ice"><Icon name="Paperclip" /> Add pictures or files</button>
                <span className="text-sm text-body">Up to 5, each up to 20 MB</span>
            </div>
            <input ref={input} type="file" multiple accept={accept} aria-label="Add pictures or files" className="hidden" onChange={(e) => { onChange([...files, ...Array.from(e.target.files ?? [])].slice(0, 5)); e.target.value = ''; }} />
            {files.length > 0 && (
                <ul className="mt-3 flex flex-wrap gap-2 text-sm">
                    {files.map((f, i) => (
                        <li key={`${f.name}${i}`} className="inline-flex max-w-full items-center gap-2 rounded-full bg-ice px-3.5 py-1.5">
                            <span className="truncate">{f.name}</span>
                            <button type="button" aria-label={`Remove ${f.name}`} onClick={() => onChange(files.filter((_, n) => n !== i))}><Icon name="X" size={13} /></button>
                        </li>
                    ))}
                </ul>
            )}
            {wrong.map(([k, e]) => <p key={k} role="alert" className="mt-1.5 text-sm text-red-700">{e?.replace(/The files\.(\d+) field/, (_, n) => `"${files[Number(n)]?.name ?? 'The file'}"`)}</p>)}
        </div>
    );
}
