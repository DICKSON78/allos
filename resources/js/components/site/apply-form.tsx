import { Link, useForm } from '@inertiajs/react';
import { useId } from 'react';
import type { FormEvent } from 'react';
import { Button, Field, Note } from '@/components/applicant/ui';
import { label } from '@/lib/i18n';

export type Question = { text: string; kind: string; required: boolean; options: string[] };
export type Me = { name: string; email: string; phone: string; cv: { id: number; name: string } | null; verify: boolean; complete: number; applied: number | null };

export function ApplyForm({ slug, sources, questions, me }: { slug: string; sources: string[]; questions: Question[]; me: Me }) {
    const id = useId();
    const form = useForm<{ message: string; cv: File | null; source: string; answers: string[] }>({ message: '', cv: null, source: 'website', answers: questions.map(() => '') });
    const errors = form.errors as Record<string, string | undefined>;
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(`/careers/${slug}`, { preserveScroll: true });
    };
    const answer = (i: number, value: string) => form.setData('answers', form.data.answers.map((a, n) => (n === i ? value : a)));

    return (
        <form onSubmit={submit} className="mt-6 grid gap-6">
            <Note icon="UserCircle">
                <p className="min-w-0 flex-1 basis-60 break-words"><strong className="font-semibold">{me.name}</strong>, {me.email}, {me.phone}</p>
                <Link href="/applicant/profile" className="font-medium text-brand underline">{me.complete < 100 ? `Complete my profile (${me.complete}%)` : 'Change my profile'}</Link>
            </Note>
            {questions.map((q, i) => {
                const common = { label: q.text, required: q.required, value: form.data.answers[i], onChange: (v: string) => answer(i, v), error: errors[`answers.${i}`] };

                return q.kind === 'yes_no' || q.kind === 'choice' ? (
                    <Field key={q.text} as="select" {...common} options={[{ id: '', name: 'Choose' }, ...(q.kind === 'yes_no' ? ['yes', 'no'].map((o) => ({ id: o, name: label(o) })) : q.options.map((o) => ({ id: o, name: o })))]} />
                ) : (
                    <Field key={q.text} as={q.kind === 'long' ? 'textarea' : 'input'} maxLength={q.kind === 'long' ? 3000 : 255} {...common} />
                );
            })}
            <Field as="textarea" rows={5} maxLength={5000} label="Why this position?" value={form.data.message} onChange={(v) => form.setData('message', v)} error={errors.message} />
            <Field as="select" label="How did you hear about this position?" required options={sources.map((s) => ({ id: s, name: s === 'website' ? 'This website' : label(s) }))} value={form.data.source} onChange={(v) => form.setData('source', v)} error={errors.source} />
            <div>
                <label htmlFor={`${id}-cv`} className="mb-2 block font-medium">CV</label>
                {me.cv && <p className="mb-2.5 text-body">We use <strong className="font-medium break-all text-ink">{me.cv.name}</strong> from your profile, unless you choose another file.</p>}
                <input id={`${id}-cv`} required={!me.cv} type="file" accept=".pdf,.doc,.docx" onChange={(e) => form.setData('cv', e.target.files?.[0] ?? null)} className="w-full rounded-xl border border-[#d5dde8] bg-white px-4 py-3 outline-none focus:border-cyan-brand" />
                <p className="mt-1.5 text-sm text-body">PDF or Word, up to 5 MB.</p>
                {errors.cv && <p role="alert" className="mt-1.5 text-sm text-red-600">{errors.cv}</p>}
            </div>
            <Button type="submit" className="justify-self-start" disabled={form.processing}>{form.processing ? 'Sending…' : 'Send application'}</Button>
        </form>
    );
}
