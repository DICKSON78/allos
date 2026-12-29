import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { Button, Card, Field } from '@/components/applicant/ui';
import { Icon } from '@/components/icon';
import { formatDate } from '@/lib/format';
import { label } from '@/lib/i18n';

type School = { school: string; degree: string; from: string; to: string };
type Work = { company: string; title: string; from: string; to: string; text: string };
type Language = { name: string; level: string };
type Raw<T> = { [K in keyof T]?: string | number | null };
type Props = {
    profile: {
        name: string; phone: string; city: string | null; headline: string | null; about: string | null;
        links: string[] | null; skills: string[] | null; languages: Language[] | null; education: Raw<School>[] | null; experience: Raw<Work>[] | null;
        cv: { id: number; name: string; created_at: string } | null;
    };
    levels: string[];
    complete: number;
};

const text = <T extends object>(empty: T, row: Raw<T>) => Object.fromEntries(Object.keys(empty).map((k) => [k, String(row[k as keyof T] ?? '')])) as T;
const school: School = { school: '', degree: '', from: '', to: '' };
const work: Work = { company: '', title: '', from: '', to: '', text: '' };

export default function Profile({ profile: p, levels }: Props) {
    const form = useForm({
        name: p.name, phone: p.phone, city: p.city ?? '', headline: p.headline ?? '', about: p.about ?? '', links: p.links ?? [], skills: p.skills ?? [], languages: p.languages ?? [],
        education: (p.education ?? []).map((r) => text(school, r)), experience: (p.experience ?? []).map((r) => text(work, r)),
    });
    const { data, setData } = form;
    const errors = form.errors as Record<string, string | undefined>;
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put('/applicant/profile', { preserveScroll: true, onError: () => window.setTimeout(() => document.querySelector('[aria-invalid=true]')?.scrollIntoView({ block: 'center' }), 50) });
    };

    return (
        <>
            <Head title="My profile" />
            <h1 className="text-4xl font-bold tracking-tight text-brand">My profile</h1>
            <p className="mt-3 text-lg text-body">Every application takes a copy of it, so you write it only once.</p>
            <div className="mt-8 grid gap-6">
                <Cv cv={p.cv} />
                <form onSubmit={submit} className="grid gap-6">
                    <Card title="About you" icon="IdentificationCard">
                        <div className="grid gap-5 sm:grid-cols-2">
                            <Field label="Full name" autoComplete="name" required value={data.name} onChange={(v) => setData('name', v)} error={errors.name} />
                            <Field label="Phone" type="tel" autoComplete="tel" required value={data.phone} onChange={(v) => setData('phone', v)} error={errors.phone} />
                            <Field label="City" autoComplete="address-level2" value={data.city} onChange={(v) => setData('city', v)} error={errors.city} />
                            <Field label="Headline" placeholder="Laravel developer" maxLength={150} value={data.headline} onChange={(v) => setData('headline', v)} error={errors.headline} />
                            <Field as="textarea" rows={5} maxLength={3000} className="sm:col-span-2" label="In a few words" value={data.about} onChange={(v) => setData('about', v)} error={errors.about} />
                        </div>
                    </Card>
                    <Card title="Skills" icon="Lightbulb"><Skills value={data.skills} onChange={(v) => setData('skills', v)} error={Object.entries(errors).find(([k]) => k.startsWith('skills'))?.[1]} /></Card>
                    <Rows title="Experience" icon="Briefcase" add="Add a job" rows={data.experience} empty={work} onChange={(v) => setData('experience', v)}>
                        {(r, set, i) => (
                            <>
                                <Field label="Job title" required maxLength={150} value={r.title} onChange={(v) => set({ title: v })} error={errors[`experience.${i}.title`]} />
                                <Field label="Company" required maxLength={150} value={r.company} onChange={(v) => set({ company: v })} error={errors[`experience.${i}.company`]} />
                                <Field label="From" type="month" placeholder="YYYY-MM" value={r.from} onChange={(v) => set({ from: v })} error={errors[`experience.${i}.from`]} />
                                <Field label="To" type="month" placeholder="YYYY-MM" hint="Leave it empty if you still work there." value={r.to} onChange={(v) => set({ to: v })} error={errors[`experience.${i}.to`]} />
                                <Field as="textarea" rows={3} maxLength={2000} className="sm:col-span-2" label="What you did" value={r.text} onChange={(v) => set({ text: v })} error={errors[`experience.${i}.text`]} />
                            </>
                        )}
                    </Rows>
                    <Rows title="Education" icon="GraduationCap" add="Add a school" rows={data.education} empty={school} onChange={(v) => setData('education', v)}>
                        {(r, set, i) => (
                            <>
                                <Field label="School or university" required maxLength={150} value={r.school} onChange={(v) => set({ school: v })} error={errors[`education.${i}.school`]} />
                                <Field label="Degree or certificate" maxLength={150} value={r.degree} onChange={(v) => set({ degree: v })} error={errors[`education.${i}.degree`]} />
                                <Field label="From (year)" type="number" min={1950} max={2100} value={r.from} onChange={(v) => set({ from: v })} error={errors[`education.${i}.from`]} />
                                <Field label="To (year)" type="number" min={1950} max={2100} value={r.to} onChange={(v) => set({ to: v })} error={errors[`education.${i}.to`]} />
                            </>
                        )}
                    </Rows>
                    <Rows title="Languages" icon="Globe" add="Add a language" rows={data.languages} empty={{ name: '', level: 'good' }} onChange={(v) => setData('languages', v)}>
                        {(r, set, i) => (
                            <>
                                <Field label="Language" required maxLength={60} value={r.name} onChange={(v) => set({ name: v })} error={errors[`languages.${i}.name`]} />
                                <Field as="select" label="How well" required options={levels.map((l) => ({ id: l, name: label(l) }))} value={r.level} onChange={(v) => set({ level: v })} error={errors[`languages.${i}.level`]} />
                            </>
                        )}
                    </Rows>
                    <Rows title="Links" icon="LinkSimple" add="Add a link" rows={data.links.map((url) => ({ url }))} empty={{ url: '' }} onChange={(v) => setData('links', v.map((x) => x.url))}>
                        {(r, set, i) => <Field className="sm:col-span-2" label="Address" type="url" required placeholder="https://github.com/…" value={r.url} onChange={(v) => set({ url: v })} error={errors[`links.${i}`]} />}
                    </Rows>
                    <div className="sticky bottom-4 z-10 flex items-center justify-between gap-4 rounded-2xl border border-[#e2e8f0] bg-white/90 p-3 pl-5 backdrop-blur">
                        <p className="text-sm text-body">{form.isDirty ? 'You have changes that are not saved.' : 'Everything is saved.'}</p>
                        <Button type="submit" small disabled={form.processing || !form.isDirty}>{form.processing ? 'Saving…' : 'Save profile'}</Button>
                    </div>
                </form>
            </div>
        </>
    );
}

/** A list in which every entry has the same few fields. */
function Rows<T extends object>({ title, icon, add, rows, empty, onChange, children }: { title: string; icon: Parameters<typeof Icon>[0]['name']; add: string; rows: T[]; empty: T; onChange: (rows: T[]) => void; children: (row: T, set: (change: Partial<T>) => void, index: number) => ReactNode }) {
    return (
        <Card title={title} icon={icon} actions={<Button small variant="outline" onClick={() => onChange([...rows, empty])}><Icon name="Plus" /> {add}</Button>}>
            {rows.length === 0 && <p className="text-body">Nothing here yet.</p>}
            <ul className="grid gap-6">
                {rows.map((r, i) => (
                    <li key={i} className="grid gap-5 border-t border-[#e2e8f0] pt-6 first:border-0 first:pt-0 sm:grid-cols-2">
                        {children(r, (change) => onChange(rows.map((x, n) => (n === i ? { ...x, ...change } : x))), i)}
                        <button type="button" className="flex items-center gap-2 justify-self-start text-sm font-medium text-red-700 hover:underline sm:col-span-2" onClick={() => onChange(rows.filter((_, n) => n !== i))}><Icon name="Trash" /> Remove</button>
                    </li>
                ))}
            </ul>
        </Card>
    );
}

function Skills({ value, onChange, error }: { value: string[]; onChange: (value: string[]) => void; error?: string }) {
    const [next, setNext] = useState('');
    // Several at once, as people paste them.
    const add = () => {
        const seen = new Set(value.map((v) => v.toLowerCase()));
        const fresh = next.split(/[,;\n]/).map((s) => s.trim().slice(0, 60)).filter((s) => s && !seen.has(s.toLowerCase()) && seen.add(s.toLowerCase()));
        onChange([...value, ...fresh]);
        setNext('');
    };

    return (
        <>
            <ul className="mb-4 flex flex-wrap gap-2 empty:hidden">
                {value.map((s) => (
                    <li key={s} className="flex items-center gap-1 rounded-full bg-ice py-1.5 pr-1.5 pl-4 font-medium text-brand">
                        {s}
                        <button type="button" aria-label={`Remove ${s}`} className="grid size-7 place-items-center rounded-full hover:bg-white" onClick={() => onChange(value.filter((v) => v !== s))}><Icon name="X" /></button>
                    </li>
                ))}
            </ul>
            <div className="flex items-end gap-2.5" onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); add(); } }}>
                <Field className="flex-1" plain label="Add a skill" placeholder="PHP, Laravel, React" value={next} onChange={setNext} />
                <Button variant="outline" disabled={!next.trim()} onClick={add}>Add</Button>
            </div>
            {error && <p role="alert" className="mt-2 text-sm text-red-600">{error}</p>}
        </>
    );
}

function Cv({ cv }: { cv: Props['profile']['cv'] }) {
    const [state, setState] = useState<{ busy: boolean; error?: string }>({ busy: false });
    const send = (file?: File) => file && router.post('/applicant/cv', { cv: file }, { preserveScroll: true, preserveState: true, onStart: () => setState({ busy: true }), onError: (e) => setState({ busy: false, error: e.cv }), onSuccess: () => setState({ busy: false }) });

    return (
        <Card title="CV" icon="FileText">
            {cv ? (
                <p className="mb-4 flex flex-wrap items-center gap-x-4 gap-y-1">
                    <a href={`/applicant/files/${cv.id}`} target="_blank" rel="noopener" className="font-medium break-all text-brand underline">{cv.name}</a>
                    <span className="text-sm text-body">{formatDate(cv.created_at)}</span>
                    <button type="button" className="text-sm font-medium text-red-700 hover:underline" onClick={() => router.delete('/applicant/cv', { preserveScroll: true, preserveState: true })}>Remove</button>
                </p>
            ) : <p className="mb-4 text-body">Add your CV once and use it for every application.</p>}
            <label className="inline-flex cursor-pointer items-center gap-2 rounded-xl border border-[#d5dbee] px-4 py-2.5 text-sm font-semibold text-brand focus-within:ring-2 focus-within:ring-cyan-brand hover:bg-ice">
                <Icon name="UploadSimple" /> {state.busy ? 'Sending…' : cv ? 'Replace it' : 'Choose a file'}
                <input type="file" className="sr-only" accept=".pdf,.doc,.docx" disabled={state.busy} onChange={(e) => { send(e.target.files?.[0]); e.target.value = ''; }} />
            </label>
            <p className="mt-2 text-sm text-body">PDF or Word, up to 5 MB.</p>
            {state.error && <p role="alert" className="mt-2 text-sm text-red-600">{state.error}</p>}
        </Card>
    );
}
