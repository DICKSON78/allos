import { Icon } from '@/components/icon';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { useId, useState } from 'react';
import { PageHero } from '@/components/site/page-parts';
import { Container } from '@/components/site/ui';
import { services, solutions } from '@/data/site';
import { useCompany } from '@/hooks/use-company';

const field =
    'mt-2 w-full rounded-xl border border-[#d5dde8] bg-white px-4 py-3 outline-none focus:border-cyan-brand focus:ring-2 focus:ring-cyan-brand/20';

export default function Contact() {
    const company = useCompany();
    const query = usePage().url.split('?')[1] ?? '';
    const [sent, setSent] = useState(false);
    const form = useForm({
        name: '',
        email: '',
        phone: '',
        organization: '',
        service: new URLSearchParams(query).get('service') ?? '',
        message: '',
        website: '',
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/contact', {
            preserveScroll: true,
            onSuccess: () => {
                setSent(true);
                form.reset();
            },
        });
    };

    return (
        <>
            <Head title="Contact Us" />
            <PageHero
                shape="loop"
                short
                title="Let’s Build Something That Matters."
                text="Share your vision or operational challenge — our engineers will help you shape the right technology solution."
            />
            <Container className="grid gap-12 pt-16 pb-24 lg:pt-24 lg:grid-cols-[1.6fr_1fr] lg:gap-16">
                {sent ? (
                    <div
                        role="status"
                        className="self-start rounded-3xl border border-[#d3e9f8] bg-ice p-10"
                    >
                        <Icon
                            name="CheckCircle"
                            className="text-3xl text-cyan-brand"
                        />
                        <h2 className="mt-4 text-2xl font-bold">
                            Thank you. Your message has been sent.
                        </h2>
                        <p className="mt-2 text-body">
                            Our team will reply to the email address you gave.
                        </p>
                        <button
                            type="button"
                            onClick={() => setSent(false)}
                            className="mt-6 font-semibold text-cyan-brand"
                        >
                            Send another message
                        </button>
                    </div>
                ) : (
                    <form
                        onSubmit={submit}
                        className="grid gap-5 rounded-3xl border border-[#e2e8f0] p-6 sm:grid-cols-2 sm:p-9"
                    >
                        <Field label="Full name" error={form.errors.name}>
                            {(id) => (
                                <input
                                    id={id}
                                    required
                                    autoComplete="name"
                                    className={field}
                                    value={form.data.name}
                                    onChange={(e) =>
                                        form.setData('name', e.target.value)
                                    }
                                />
                            )}
                        </Field>
                        <Field label="Email" error={form.errors.email}>
                            {(id) => (
                                <input
                                    id={id}
                                    required
                                    type="email"
                                    autoComplete="email"
                                    className={field}
                                    value={form.data.email}
                                    onChange={(e) =>
                                        form.setData('email', e.target.value)
                                    }
                                />
                            )}
                        </Field>
                        <Field
                            label="Phone (optional)"
                            error={form.errors.phone}
                        >
                            {(id) => (
                                <input
                                    id={id}
                                    type="tel"
                                    autoComplete="tel"
                                    className={field}
                                    value={form.data.phone}
                                    onChange={(e) =>
                                        form.setData('phone', e.target.value)
                                    }
                                />
                            )}
                        </Field>
                        <Field
                            label="Organization (optional)"
                            error={form.errors.organization}
                        >
                            {(id) => (
                                <input
                                    id={id}
                                    autoComplete="organization"
                                    className={field}
                                    value={form.data.organization}
                                    onChange={(e) =>
                                        form.setData(
                                            'organization',
                                            e.target.value,
                                        )
                                    }
                                />
                            )}
                        </Field>
                        <div className="sm:col-span-2">
                            <Field
                                label="What do you need?"
                                error={form.errors.service}
                            >
                                {(id) => (
                                    <select
                                        id={id}
                                        className={field}
                                        value={form.data.service}
                                        onChange={(e) =>
                                            form.setData(
                                                'service',
                                                e.target.value,
                                            )
                                        }
                                    >
                                        <option value="">Not sure yet</option>
                                        {[...services, ...solutions].map(
                                            (s) => (
                                                <option key={s.id}>
                                                    {s.title}
                                                </option>
                                            ),
                                        )}
                                    </select>
                                )}
                            </Field>
                        </div>
                        <div className="sm:col-span-2">
                            <Field label="Message" error={form.errors.message}>
                                {(id) => (
                                    <textarea
                                        id={id}
                                        required
                                        rows={6}
                                        className={field}
                                        value={form.data.message}
                                        onChange={(e) =>
                                            form.setData(
                                                'message',
                                                e.target.value,
                                            )
                                        }
                                    />
                                )}
                            </Field>
                        </div>
                        <input
                            type="text"
                            name="website"
                            tabIndex={-1}
                            autoComplete="off"
                            aria-hidden="true"
                            className="hidden"
                            value={form.data.website}
                            onChange={(e) =>
                                form.setData('website', e.target.value)
                            }
                        />
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="inline-flex items-center justify-center gap-2.5 rounded-xl bg-brand px-7 py-4 font-semibold text-white transition hover:bg-[#232d78] disabled:opacity-60 sm:justify-self-start"
                        >
                            {form.processing ? 'Sending…' : 'Send message'}
                            <Icon name="ArrowRight" />
                        </button>
                    </form>
                )}
                <aside className="space-y-8 self-start rounded-3xl bg-navy p-9 text-white/75">
                    <Link href="/support" className="flex items-center gap-4 rounded-2xl bg-white/8 p-5 transition hover:bg-white/14">
                        <Icon name="Lifebuoy" size={28} className="text-cyan-brand" />
                        <span><strong className="block text-white">Already working with us?</strong> Ask our support team for help</span>
                    </Link>
                    <h2 className="text-xl font-bold text-white">
                        Contact Information
                    </h2>
                    <p className="flex gap-4">
                        <Icon
                            name="EnvelopeSimple"
                            className="mt-1 text-cyan-brand"
                        />
                        <a
                            href={`mailto:${company.email}`}
                            className="hover:text-white"
                        >
                            {company.email}
                        </a>
                    </p>
                    <p className="flex gap-4">
                        <Icon name="Phone" className="mt-1 text-cyan-brand" />
                        <a
                            href={`tel:${company.phone.replaceAll(' ', '')}`}
                            className="hover:text-white"
                        >
                            {company.phone}
                        </a>
                    </p>
                    <div className="flex gap-4">
                        <Icon
                            name="MapPin"
                            className="mt-1 text-cyan-brand"
                        />
                        <address className="leading-relaxed not-italic">
                            {company.address.split('\n').map((l) => (
                                <span key={l} className="block">
                                    {l}
                                </span>
                            ))}
                        </address>
                    </div>
                </aside>
            </Container>
        </>
    );
}

function Field({
    label,
    error,
    children,
}: {
    label: string;
    error?: string;
    children: (id: string) => ReactNode;
}) {
    const id = useId();

    return (
        <div>
            <label htmlFor={id} className="text-sm font-semibold">
                {label}
            </label>
            {children(id)}
            {error && (
                <p role="alert" className="mt-1.5 text-sm text-red-600">
                    {error}
                </p>
            )}
        </div>
    );
}
