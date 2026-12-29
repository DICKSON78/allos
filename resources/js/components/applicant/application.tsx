import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Button, Card, Field, buttonClass } from '@/components/applicant/ui';
import { Icon } from '@/components/icon';
import { formatDate, formatTime } from '@/lib/format';
import { label } from '@/lib/i18n';

export type Summary = { id: number; status: string; open: boolean; applied_at: string; unread: number; job: { title: string; slug: string; location: string; type: string; public: boolean } };
export type Interview = { id: number; kind: string; status: string; starts_at: string; ends_at: string; place: string; link: string | null; candidate_answer: string | null; candidate_note: string | null; can_answer: boolean };
export type Offer = { number: string; job_title: string; valid_until: string; status: string; url: string };

const answers: Record<string, string> = { yes: 'You said that you will come.', no: 'You said that you cannot come.', other_time: 'You asked for another time.' };

export function InterviewCard({ interview: i, application, job }: { interview: Interview; application: number; job?: string }) {
    const form = useForm({ answer: '', note: '' });
    const [asking, setAsking] = useState<'other_time' | 'no' | null>(null);
    const [changing, setChanging] = useState(false);
    const send = (answer: string) => {
        form.transform((d) => ({ ...d, answer }));
        form.post(`/applicant/applications/${application}/interviews/${i.id}`, { preserveScroll: true, onSuccess: () => { setAsking(null); setChanging(false); form.reset(); } });
    };

    return (
        <Card title={job ? `Interview: ${job}` : 'Interview'} icon="CalendarCheck">
            <p className="text-lg font-semibold">{formatDate(i.starts_at)}, {formatTime(i.starts_at)} – {formatTime(i.ends_at)}</p>
            <p className="mt-1.5 leading-relaxed text-body">
                {label(i.kind)}. {i.link ? <a href={i.link} target="_blank" rel="noopener noreferrer" className="font-medium break-all text-brand underline">{i.link}</a> : i.place}
            </p>
            {i.candidate_answer && !changing && (
                <p className="mt-4 flex flex-wrap items-center gap-x-3 gap-y-1">
                    <span className="flex items-center gap-2 font-medium"><Icon name="CheckCircle" size={20} className="text-cyan-brand" /> {answers[i.candidate_answer]}</span>
                    {i.can_answer && <button type="button" className="font-medium text-brand underline" onClick={() => setChanging(true)}>Change my answer</button>}
                </p>
            )}
            {i.can_answer && (!i.candidate_answer || changing) && (
                <div className="mt-5">
                    <div className="flex flex-wrap gap-2.5">
                        <Button small disabled={form.processing} onClick={() => send('yes')}>I will come</Button>
                        <Button small variant="outline" aria-expanded={asking === 'other_time'} onClick={() => setAsking('other_time')}>I need another time</Button>
                        <Button small variant="outline" aria-expanded={asking === 'no'} onClick={() => setAsking('no')}>I cannot come</Button>
                    </div>
                    {asking && (
                        <div className="mt-5">
                            <Field as="textarea" rows={2} maxLength={1000} required={asking === 'other_time'} label={asking === 'no' ? 'Would you like to tell us why?' : 'When can you come?'} value={form.data.note} onChange={(v) => form.setData('note', v)} error={form.errors.note} />
                            <Button small className="mt-3" disabled={form.processing} onClick={() => send(asking)}>Send my answer</Button>
                        </div>
                    )}
                    {form.errors.answer && <p role="alert" className="mt-3 text-sm text-red-600">{form.errors.answer}</p>}
                </div>
            )}
        </Card>
    );
}

export function OfferCard({ offer: o }: { offer: Offer }) {
    const open = o.status === 'sent';

    return (
        <section className="flex flex-wrap items-center justify-between gap-5 rounded-3xl bg-brand p-6 text-white sm:p-8">
            <div>
                <h2 className="text-xl font-semibold">Job offer: {o.job_title}</h2>
                <p className="mt-1.5 text-white/80">{open ? `Please answer by ${formatDate(o.valid_until)}.` : `${label(o.status)}.`}</p>
            </div>
            <Link href={new URL(o.url).pathname} className={buttonClass('cyan', true)}>{open ? 'Read and answer' : 'Open the offer'}</Link>
        </section>
    );
}
