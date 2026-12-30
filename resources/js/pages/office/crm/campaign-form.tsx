import { useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { SegmentBar } from '@/components/office/crm';
import { TextEditor, fillWords } from '@/components/office/mail';
import type { Text } from '@/components/office/mail';
import { RuleRows } from '@/components/office/rules';
import type { Rule } from '@/components/office/rules';
import { SalesNav } from '@/components/office/sales';
import { PageHeader, Panel } from '@/components/office/ui';
import { api } from '@/lib/api';
import { t } from '@/lib/i18n';

type Campaign = { id?: number; name: string; subject: string; body: string; on: 'lead' | 'client'; rules: Rule[]; match: string; everybody: boolean };
type Props = { campaign: Campaign; bars: Record<'lead' | 'client', SegmentBar>; templates: Text[]; sender: { name: string; job_title: string | null }; company: Record<string, string | null> };
type Found = { count: number; out: number; without: number; some: string[] };

export default function CampaignForm({ campaign: c, bars, templates, sender, company }: Props) {
    const form = useForm({ name: c.name, subject: c.subject, body: c.body, on: c.on, rules: c.rules, match: c.match, everybody: c.everybody });
    const { data, setData } = form;
    const errors = form.errors as Partial<Record<string, string>>;
    const bar = bars[data.on];
    const example = { first_name: 'Asha', name: 'Asha Juma', organization: 'Example Ltd', service: 'Software Development', sender: sender.name, company: company.name ?? '' };

    return (
        <>
            <PageHeader title={t(c.id ? 'Edit campaign' : 'New campaign')} subtitle={t('Nothing goes out before you start it on the next page')} icon="Megaphone" back={c.id ? `/office/crm/campaigns/${c.id}` : '/office/crm/campaigns'} />
            <SalesNav />
            <form
                className="grid items-start gap-5 *:min-w-0 xl:grid-cols-[1fr_420px]"
                onSubmit={(e) => {
                    e.preventDefault();
                    form[c.id ? 'put' : 'post'](`/office/crm/campaigns${c.id ? `/${c.id}` : ''}`);
                }}
            >
                <div className="grid gap-5">
                    <Panel title={t('Who')} icon="Users">
                        <div className="mb-4 flex flex-wrap items-center gap-3">
                            <span className="tabs" role="group" aria-label={t('Who')}>
                                {(['client', 'lead'] as const).map((on) => <button key={on} type="button" className="tab" aria-pressed={data.on === on} onClick={() => setData({ ...data, on, rules: [], match: 'all' })}>{t(on === 'lead' ? 'Leads' : 'Clients')}</button>)}
                            </span>
                            {bar.saved.length > 0 && (
                                <select className="form-select w-auto!" aria-label={t('Take a saved segment')} value="" onChange={(e) => { const s = bar.saved.find((x) => String(x.id) === e.target.value)!; setData({ ...data, rules: s.rules, match: s.match }); }}>
                                    <option value="">{t('Take a saved segment')}</option>
                                    {bar.saved.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                                </select>
                            )}
                        </div>
                        {data.rules.length === 0 && <p className="text-(--o-muted)">{t(data.on === 'lead' ? 'All leads. Add a condition to choose.' : 'All clients. Add a condition to choose.')}</p>}
                        <RuleRows fields={bar.fields} rules={data.rules} match={data.match} onChange={(rules, match) => setData({ ...data, rules, match })} />
                        {errors.rules && <p role="alert" className="mt-2 text-xs text-(--o-danger)">{errors.rules}</p>}
                        {data.on === 'client' && <label className="mt-4 flex items-center gap-2.5"><input type="checkbox" className="size-4 accent-(--o-primary)" checked={data.everybody} onChange={(e) => setData('everybody', e.target.checked)} /> {t('To every person at the client, not only the first')}</label>}
                        <Audience on={data.on} rules={data.rules} match={data.match} everybody={data.everybody} />
                    </Panel>
                    <Panel title={t('What')} icon="PenNib">
                        <div className="grid gap-4">
                            <label><span className="form-label block">{t('Name, only for us')} <span className="text-(--o-danger)">*</span></span><input className="form-input" required maxLength={150} value={data.name} onChange={(e) => setData('name', e.target.value)} />{errors.name && <span role="alert" className="mt-1 block text-xs text-(--o-danger)">{errors.name}</span>}</label>
                            {templates.length > 0 && (
                                <select className="form-select" aria-label={t('Start from a ready text')} value="" onChange={(e) => { const x = templates.find((y) => String(y.id) === e.target.value)!; setData({ ...data, subject: x.subject, body: x.body }); }}>
                                    <option value="">{t('Start from a ready text')}</option>
                                    {templates.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}
                                </select>
                            )}
                            <label><span className="form-label block">{t('Subject')} <span className="text-(--o-danger)">*</span></span><input className="form-input" required maxLength={200} value={data.subject} onChange={(e) => setData('subject', e.target.value)} />{errors.subject && <span role="alert" className="mt-1 block text-xs text-(--o-danger)">{errors.subject}</span>}</label>
                            <TextEditor name="Text" rows={14} value={data.body} onChange={(v) => setData('body', v)} error={errors.body} />
                        </div>
                    </Panel>
                    <div className="flex justify-end"><button type="submit" className="btn-primary" disabled={form.processing}>{t('Save')}</button></div>
                </div>
                <Panel title={t('How one person reads it')} icon="Eye" className="xl:sticky xl:top-24">
                    <p className="font-semibold break-words">{fillWords(data.subject, example) || t('Subject')}</p>
                    <div className="mt-3 rounded-2xl bg-(--o-tint) p-4">
                        <p className="font-semibold text-[#0b1550]">{company.name}</p>
                        <p className="mt-3 break-words whitespace-pre-line">{fillWords(data.body, example) || t('Your text')}</p>
                        <p className="mt-4">{sender.name}<br />{sender.job_title && <>{sender.job_title}<br /></>}{company.name}<br />{company.phone}</p>
                        <p className="mt-4 border-t border-(--o-border) pt-3 text-xs text-(--o-muted)">{t('Below it stands our address, and a link with which everybody can stop these emails.')}</p>
                    </div>
                </Panel>
            </form>
        </>
    );
}

/** Counts again a moment after the last change. */
function Audience(p: { on: string; rules: Rule[]; match: string; everybody: boolean }) {
    const [found, setFound] = useState<Found | string | null>(null);
    const ask = JSON.stringify(p);

    useEffect(() => {
        const timer = setTimeout(() => {
            api<Found>('/office/crm/campaigns/audience', 'POST', JSON.parse(ask) as Record<string, unknown>).then(setFound, (e: Error) => setFound(e.message));
        }, 500);

        return () => clearTimeout(timer);
    }, [ask]);

    return (
        <p className="mt-4 rounded-xl bg-(--o-tint) px-3 py-2.5" aria-live="polite">
            {found === null ? t('Counting…') : typeof found === 'string' ? found : (
                <>
                    <strong className="font-semibold">{t(found.count === 1 ? '1 person' : ':n people', { n: found.count.toLocaleString('en-US') })}</strong>
                    {found.some.length > 0 && <span className="text-(--o-muted)">: {found.some.join(', ')}{found.count > found.some.length && ' …'}</span>}
                    {(found.out > 0 || found.without > 0) && <span className="block text-xs text-(--o-muted)">{[found.out > 0 && t('Left out: :n who do not want mailings', { n: found.out }), found.without > 0 && t(':n without an email address', { n: found.without })].filter(Boolean).join(', ')}</span>}
                </>
            )}
        </p>
    );
}
