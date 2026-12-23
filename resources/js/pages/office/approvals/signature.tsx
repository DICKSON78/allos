import { useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { ApprovalsNav } from '@/components/office/approvals';
import { SignaturePad, SignatureView } from '@/components/office/signature';
import { ActionButton, DataTable, PageHeader, Pagination, Panel } from '@/components/office/ui';
import { formatDateTime } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Paginated } from '@/types/office';

type Signed = { id: number; label: string | null; purpose: string; method: string | null; code: string | null; created_at: string };

export default function MySignature({ saved, signed }: { saved: { strokes: number[][]; updated_at: string } | null; signed: Paginated<Signed> }) {
    const { user } = usePage().props.auth;
    const [drawing, setDrawing] = useState(!saved);
    const form = useForm({ signature: '', password: '' });
    const save = (e: FormEvent) => {
        e.preventDefault();
        form.post('/office/my-signature', {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setDrawing(false);
            },
            onError: () => form.reset('password'),
        });
    };

    return (
        <>
            <PageHeader title={t('My signature')} subtitle={t('Draw it once, then sign with your password')} icon="PenNib" />
            <ApprovalsNav />
            <div className="grid items-start gap-5 xl:grid-cols-[420px_minmax(0,1fr)]">
                <Panel title={t('Saved signature')} icon="PenNib">
                    {saved && !drawing ? (
                        <>
                            <SignatureView signature={{ id: 0, purpose: '', name: user.name, strokes: saved.strokes, created_at: saved.updated_at }} />
                            <div className="mt-4 flex gap-2">
                                <button type="button" className="btn-outline btn-xs" onClick={() => setDrawing(true)}>{t('Draw a new one')}</button>
                                <ActionButton href="/office/my-signature" method="delete" icon="Trash" confirm={t('Remove your saved signature? You can still sign by hand.')}>{t('Remove')}</ActionButton>
                            </div>
                        </>
                    ) : (
                        <form onSubmit={save} className="grid gap-3">
                            <SignaturePad fresh value={form.data.signature} onChange={(v) => form.setData('signature', v)} label={t('Your signature')} />
                            {form.errors.signature && <p role="alert" className="text-xs text-(--o-danger)">{form.errors.signature}</p>}
                            <label>
                                <span className="form-label block">{t('Your password')}</span>
                                <input type="password" className="form-input" autoComplete="current-password" required value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} />
                                {form.errors.password && <span role="alert" className="mt-1 block text-xs text-(--o-danger)">{form.errors.password}</span>}
                            </label>
                            <div className="flex gap-2">
                                <button type="submit" className="btn-primary" disabled={form.processing || !form.data.signature}>{t('Save signature')}</button>
                                {saved && <button type="button" className="btn-outline" onClick={() => setDrawing(false)}>{t('Keep the old one')}</button>}
                            </div>
                        </form>
                    )}
                    <p className="form-hint mt-4">{t('Every signature gets a code and a seal. The code shows whether the signature is genuine and whether what you signed is still the same.')}</p>
                </Panel>
                <div className="min-w-0">
                    <DataTable
                        rows={signed.data}
                        icon="PenNib"
                        empty={t('You have not signed anything yet.')}
                        columns={[
                            { label: 'What you signed', cell: (s) => <span className="font-medium">{s.label ?? '–'}</span> },
                            { label: 'As', cell: (s) => label(s.purpose) },
                            { label: 'When', cell: (s) => formatDateTime(s.created_at) },
                            { label: 'Check', cell: (s) => (s.code ? <a href={`/verify/${s.code}`} target="_blank" rel="noopener" className="text-(--o-primary-dark) hover:underline">{t('Check')}</a> : '–') },
                        ]}
                    />
                    <Pagination page={signed} />
                </div>
            </div>
        </>
    );
}
