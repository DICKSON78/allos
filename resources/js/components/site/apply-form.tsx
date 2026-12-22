import { useForm } from '@inertiajs/react';
import { useId, useState } from 'react';
import type { FormEvent } from 'react';
import { Icon } from '@/components/icon';
import { label } from '@/lib/i18n';

const box =
    'mt-2 w-full rounded-xl border border-[#d5dde8] bg-white px-4 py-3 outline-none focus:border-cyan-brand focus:ring-2 focus:ring-cyan-brand/20';

export function ApplyForm({ slug, sources }: { slug: string; sources: string[] }) {
    const id = useId();
    const [sent, setSent] = useState(false);
    const form = useForm<{
        name: string;
        email: string;
        phone: string;
        message: string;
        cv: File | null;
        source: string;
        website: string;
    }>({ name: '', email: '', phone: '', message: '', cv: null, source: 'website', website: '' });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(`/careers/${slug}`, {
            preserveScroll: true,
            onSuccess: () => setSent(true),
        });
    };

    if (sent) {
        return (
            <p
                role="status"
                className="mt-4 flex items-center gap-2.5 text-lg font-medium"
            >
                <Icon
                    name="CheckCircle"
                    size={26}
                    className="text-cyan-brand"
                />
                Your application has been sent. Thank you.
            </p>
        );
    }

    const error = (name: keyof typeof form.data) =>
        form.errors[name] && (
            <span role="alert" className="mt-1.5 block text-sm text-red-600">
                {form.errors[name]}
            </span>
        );

    return (
        <form onSubmit={submit} className="mt-6 grid gap-5 sm:grid-cols-2">
            <label className="font-medium sm:col-span-2">
                Full name
                <input
                    required
                    autoComplete="name"
                    className={box}
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                />
                {error('name')}
            </label>
            <label className="font-medium">
                Email
                <input
                    required
                    type="email"
                    autoComplete="email"
                    className={box}
                    value={form.data.email}
                    onChange={(e) => form.setData('email', e.target.value)}
                />
                {error('email')}
            </label>
            <label className="font-medium">
                Phone
                <input
                    required
                    type="tel"
                    autoComplete="tel"
                    className={box}
                    value={form.data.phone}
                    onChange={(e) => form.setData('phone', e.target.value)}
                />
                {error('phone')}
            </label>
            <label className="font-medium sm:col-span-2">
                Why this position? (optional)
                <textarea
                    rows={5}
                    className={box}
                    value={form.data.message}
                    onChange={(e) => form.setData('message', e.target.value)}
                />
                {error('message')}
            </label>
            <label className="font-medium sm:col-span-2">
                How did you hear about this position?
                <select
                    className={box}
                    value={form.data.source}
                    onChange={(e) => form.setData('source', e.target.value)}
                >
                    {sources.map((s) => (
                        <option key={s} value={s}>
                            {s === 'website' ? 'This website' : label(s)}
                        </option>
                    ))}
                </select>
                {error('source')}
            </label>
            <div className="sm:col-span-2">
                <label htmlFor={`${id}-cv`} className="font-medium">
                    CV
                </label>
                <input
                    id={`${id}-cv`}
                    required
                    type="file"
                    accept=".pdf,.doc,.docx"
                    className={box}
                    onChange={(e) =>
                        form.setData('cv', e.target.files?.[0] ?? null)
                    }
                />
                <p className="mt-1.5 text-sm text-body">
                    PDF or Word, up to 5 MB.
                </p>
                {error('cv')}
            </div>
            <input
                name="website"
                tabIndex={-1}
                autoComplete="off"
                aria-hidden="true"
                className="hidden"
                value={form.data.website}
                onChange={(e) => form.setData('website', e.target.value)}
            />
            <button
                type="submit"
                disabled={form.processing}
                className="justify-self-start rounded-xl bg-brand px-7 py-3.5 font-semibold text-white transition hover:bg-[#232d78] disabled:opacity-60"
            >
                {form.processing ? 'Sending…' : 'Send application'}
            </button>
        </form>
    );
}
