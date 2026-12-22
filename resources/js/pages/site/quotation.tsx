import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Icon } from '@/components/icon';
import { SignaturePad } from '@/components/office/signature';
import { Container } from '@/components/site/ui';
import { formatDate, formatDateTime, formatMoney } from '@/lib/format';

type Props = {
    token: string;
    quotation: {
        number: string;
        title: string;
        to_name: string;
        currency: string;
        subtotal: number;
        discount: number;
        discount_basis_points: number;
        tax: number;
        tax_basis_points: number;
        total: number;
        intro: string | null;
        terms: string | null;
        issued_on: string;
        valid_until: string;
        decided_name: string | null;
        decided_at: string | null;
        status: string;
        items: { id: number; description: string; quantity: number; unit_price: number }[];
    };
};

/** What the client sees. The address is secret, so search engines are kept out. */
export default function PublicQuotation({ quotation: q, token }: Props) {
    const money = (n: number) => formatMoney(n, q.currency);
    const totals: [string, string][] = [
        ['Subtotal', money(q.subtotal)],
        ...(q.discount ? ([[`Discount (${q.discount_basis_points / 100}%)`, `-${money(q.discount)}`]] as [string, string][]) : []),
        [`Tax (${q.tax_basis_points / 100}%)`, money(q.tax)],
    ];

    return (
        <>
            <Head title={`Quotation ${q.number}`}>
                <meta name="robots" content="noindex, nofollow" />
            </Head>
            <Container className="max-w-4xl py-14 lg:py-20">
                <p className="text-body">
                    Quotation {q.number} for {q.to_name}
                </p>
                <h1 className="mt-2 text-3xl font-bold tracking-tight text-balance text-brand sm:text-4xl">{q.title}</h1>
                <div className="mt-5 flex flex-wrap items-center gap-x-6 gap-y-2 text-body">
                    <span>Issued {formatDate(q.issued_on)}</span>
                    <span>Valid until {formatDate(q.valid_until)}</span>
                    <a href={`/quotation/${token}/pdf`} className="inline-flex items-center gap-1.5 font-medium text-brand hover:underline">
                        <Icon name="DownloadSimple" size={18} /> Download PDF
                    </a>
                </div>
                {q.intro && <p className="mt-8 text-lg leading-relaxed break-words whitespace-pre-line">{q.intro}</p>}
                <ul className="mt-10 divide-y divide-slate-200 border-y border-slate-200">
                    {q.items.map((i) => (
                        <li key={i.id} className="flex flex-wrap justify-between gap-x-6 gap-y-1 py-4">
                            <span className="min-w-0 flex-1 basis-60 font-medium break-words">
                                {i.description}
                                <span className="block text-sm font-normal text-body">
                                    {i.quantity} × {money(i.unit_price)}
                                </span>
                            </span>
                            <span className="font-medium tabular-nums">{money(i.quantity * i.unit_price)}</span>
                        </li>
                    ))}
                </ul>
                <dl className="mt-5 ml-auto max-w-sm space-y-2">
                    {totals.map(([k, v]) => (
                        <div key={k} className="flex justify-between gap-4 text-body">
                            <dt>{k}</dt>
                            <dd className="tabular-nums">{v}</dd>
                        </div>
                    ))}
                    <div className="flex justify-between gap-4 border-t border-slate-200 pt-3 text-xl font-bold">
                        <dt>Total</dt>
                        <dd className="tabular-nums">{money(q.total)}</dd>
                    </div>
                </dl>
                {q.terms && (
                    <section className="mt-10">
                        <h2 className="text-xl font-semibold">Terms</h2>
                        <p className="mt-3 leading-relaxed break-words whitespace-pre-line text-body">{q.terms}</p>
                    </section>
                )}
                <div className="mt-12 rounded-3xl bg-ice p-6 sm:p-9">
                    {q.status === 'sent' ? (
                        <Answer token={token} />
                    ) : (
                        <p className="text-lg font-medium">
                            {q.status === 'accepted' && `Accepted by ${q.decided_name} on ${formatDateTime(q.decided_at)}. We will contact you about the next steps.`}
                            {q.status === 'declined' && `Declined by ${q.decided_name} on ${formatDateTime(q.decided_at)}.`}
                            {q.status === 'expired' && 'This quotation is no longer valid. Contact us for a new one.'}
                        </p>
                    )}
                </div>
            </Container>
        </>
    );
}

function Answer({ token }: { token: string }) {
    const [declining, setDeclining] = useState(false);
    const form = useForm({ name: '', signature: '', note: '' });
    const errors = form.errors as Partial<Record<string, string>>;
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(`/quotation/${token}/${declining ? 'decline' : 'accept'}`, { preserveScroll: true });
    };
    const field = 'mt-1.5 w-full rounded-2xl border border-slate-300 bg-white px-4 py-3 outline-none focus:border-brand';

    return (
        <form onSubmit={submit} className="grid max-w-xl gap-5">
            <h2 className="text-xl font-semibold">{declining ? 'Decline this quotation' : 'Accept this quotation'}</h2>
            <label className="block">
                <span className="font-medium">Your full name</span>
                <input required maxLength={255} autoComplete="name" className={field} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                {errors.name && <span role="alert" className="mt-1 block text-sm text-red-700">{errors.name}</span>}
            </label>
            {declining ? (
                <label className="block">
                    <span className="font-medium">What should be different? (optional)</span>
                    <textarea rows={4} maxLength={1000} className={field} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
                </label>
            ) : (
                <div>
                    <p className="mb-1.5 font-medium">Your signature</p>
                    <SignaturePad value={form.data.signature} onChange={(v) => form.setData('signature', v)} label="Your signature" name={form.data.name} />
                    {errors.signature && <p role="alert" className="mt-1 text-sm text-red-700">{errors.signature}</p>}
                </div>
            )}
            {errors.decision && <p role="alert" className="text-sm text-red-700">{errors.decision}</p>}
            <div className="flex flex-wrap items-center gap-5">
                <button type="submit" disabled={form.processing} className="rounded-full bg-brand px-7 py-3 font-medium text-white hover:opacity-90 disabled:opacity-60">
                    {declining ? 'Send answer' : 'Accept and sign'}
                </button>
                <button type="button" className="font-medium text-brand hover:underline" onClick={() => setDeclining(!declining)}>
                    {declining ? 'Go back' : 'Decline'}
                </button>
            </div>
        </form>
    );
}
