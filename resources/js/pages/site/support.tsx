import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Icon } from '@/components/icon';
import { PageHero } from '@/components/site/page-parts';
import { SiteFiles, Labelled, siteField } from '@/components/site/request';
import { Container } from '@/components/site/ui';
import { useCompany } from '@/hooks/use-company';

type Sent = { number: string; link: string | null };

const kinds: Record<string, [string, string]> = {
    incident: ['Something does not work', 'A fault, an error or a system that is down'],
    question: ['I have a question', 'How to use something, or how it works'],
    request: ['I need a change', 'A new user, a report or another function'],
};

export default function Support({ kinds: list, accept }: { kinds: string[]; accept: string }) {
    const company = useCompany();
    const [sent, setSent] = useState<Sent | null>(null);
    const form = useForm<{ name: string; email: string; phone: string; organization: string; kind: string; subject: string; message: string; website: string; files: File[] }>({ name: '', email: '', phone: '', organization: '', kind: list[0], subject: '', message: '', website: '', files: [] });
    const { data, setData } = form;
    const errors = form.errors as Partial<Record<string, string>>;
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/support', {
            preserveScroll: true,
            onFlash: (flash) => {
                const ticket = (flash as { ticket?: Sent }).ticket;

                if (ticket) {
                    setSent(ticket);
                    form.reset();
                }
            },
        });
    };

    return (
        <>
            <Head title="Support" />
            <PageHero shape="shield" short title="We Keep It Running." text="Tell us what is wrong or what you need. You get a number, and you can follow every step." />
            <Container className="grid gap-12 pt-16 pb-24 lg:grid-cols-[1.6fr_1fr] lg:gap-16 lg:pt-24">
                {sent ? (
                    <div role="status" className="self-start rounded-3xl border border-[#d3e9f8] bg-ice p-8 sm:p-10">
                        <Icon name="CheckCircle" size={40} className="text-cyan-brand" />
                        <h2 className="mt-4 text-2xl font-bold">We have your request</h2>
                        <p className="mt-2 text-body">Its number is <strong className="text-ink">{sent.number}</strong>. {sent.link ? 'Keep this link. You read our answers there.' : 'We sent you an email with a link where you can follow it and answer.'}</p>
                        {sent.link && <a href={sent.link} className="mt-4 inline-flex items-center gap-2 font-semibold break-all text-brand hover:underline"><Icon name="LinkSimple" size={18} /> {sent.link}</a>}
                        <button type="button" onClick={() => setSent(null)} className="mt-6 block font-semibold text-cyan-brand">Send another request</button>
                    </div>
                ) : (
                    <form onSubmit={submit} className="grid gap-5 rounded-3xl border border-[#e2e8f0] p-6 sm:grid-cols-2 sm:p-9">
                        <fieldset className="sm:col-span-2">
                            <legend className="font-medium">What is it about?</legend>
                            <div className="mt-2 grid gap-3 sm:grid-cols-3">
                                {list.map((k) => (
                                    <label key={k} className="cursor-pointer rounded-2xl border border-[#d5dde8] p-4 has-checked:border-cyan-brand has-checked:bg-ice has-focus-visible:ring-2 has-focus-visible:ring-cyan-brand/40">
                                        <input type="radio" name="kind" value={k} checked={data.kind === k} onChange={() => setData('kind', k)} className="sr-only" />
                                        <span className="block font-medium">{kinds[k]?.[0] ?? k}</span>
                                        <span className="mt-1 block text-sm text-body">{kinds[k]?.[1]}</span>
                                    </label>
                                ))}
                            </div>
                        </fieldset>
                        <Labelled label="Full name" error={errors.name}>{(id) => <input id={id} required maxLength={255} autoComplete="name" className={siteField} value={data.name} onChange={(e) => setData('name', e.target.value)} />}</Labelled>
                        <Labelled label="Email" error={errors.email}>{(id) => <input id={id} required type="email" maxLength={255} autoComplete="email" className={siteField} value={data.email} onChange={(e) => setData('email', e.target.value)} />}</Labelled>
                        <Labelled label="Organization (optional)" error={errors.organization}>{(id) => <input id={id} maxLength={255} autoComplete="organization" className={siteField} value={data.organization} onChange={(e) => setData('organization', e.target.value)} />}</Labelled>
                        <Labelled label="Phone (optional)" error={errors.phone}>{(id) => <input id={id} type="tel" maxLength={40} autoComplete="tel" className={siteField} value={data.phone} onChange={(e) => setData('phone', e.target.value)} />}</Labelled>
                        <div className="sm:col-span-2"><Labelled label="In a few words" error={errors.subject}>{(id) => <input id={id} required maxLength={200} className={siteField} value={data.subject} onChange={(e) => setData('subject', e.target.value)} />}</Labelled></div>
                        <div className="sm:col-span-2"><Labelled label="What happened, or what do you need?" error={errors.message}>{(id) => <textarea id={id} required rows={6} maxLength={10000} className={siteField} value={data.message} onChange={(e) => setData('message', e.target.value)} />}</Labelled></div>
                        <div className="sm:col-span-2"><SiteFiles files={data.files} onChange={(f) => setData('files', f)} accept={accept} errors={errors} /></div>
                        <input type="text" name="website" tabIndex={-1} autoComplete="off" aria-hidden="true" className="hidden" value={data.website} onChange={(e) => setData('website', e.target.value)} />
                        <button type="submit" disabled={form.processing} className="inline-flex items-center justify-center gap-2.5 rounded-xl bg-brand px-7 py-4 font-semibold text-white transition hover:bg-[#232d78] disabled:opacity-60 sm:justify-self-start">
                            {form.processing ? 'Sending…' : 'Send request'} <Icon name="ArrowRight" />
                        </button>
                    </form>
                )}
                <aside className="space-y-7 self-start rounded-3xl bg-navy p-8 text-white/75 sm:p-9">
                    <h2 className="text-xl font-bold text-white">What happens next</h2>
                    <ol className="space-y-5">
                        {['You get a number and a secret link by email.', 'Somebody from our team looks at it and answers you.', 'You answer, send pictures and see the progress on the same page.', 'When it is solved, tell us how we did.'].map((x, i) => (
                            <li key={x} className="flex gap-4"><span className="grid size-7 shrink-0 place-items-center rounded-full bg-cyan-brand/15 text-sm font-semibold text-cyan-brand">{i + 1}</span>{x}</li>
                        ))}
                    </ol>
                    <p className="border-t border-white/10 pt-6">Is your whole system down? Call us: <a href={`tel:${company.phone.replaceAll(' ', '')}`} className="font-semibold whitespace-nowrap text-white hover:underline">{company.phone}</a></p>
                </aside>
            </Container>
        </>
    );
}
