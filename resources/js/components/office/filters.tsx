import { router } from '@inertiajs/react';
import { useState } from 'react';
import { FormFields } from '@/components/office/form';
import type { FieldDef, FormValues } from '@/components/office/form';
import { t } from '@/lib/i18n';

/** A row of choices above a list. Empty ones stay out of the address. */
export function Filters({ url, fields, value }: { url: string; fields: FieldDef[]; value: Record<string, string | number | null | undefined> }) {
    const [data, setData] = useState<FormValues>(() => Object.fromEntries(fields.map((f) => [f.name, value[f.name] ?? ''])));
    const go = (values: FormValues) => router.get(url, Object.fromEntries(Object.entries(values).filter(([, v]) => v !== '' && v !== null)) as Record<string, string>, { preserveState: true, preserveScroll: true });

    return (
        <form
            className="card mb-5"
            onSubmit={(e) => {
                e.preventDefault();
                go(data);
            }}
        >
            <FormFields fields={fields.map((f) => ({ ...f, half: true }))} data={data} errors={{}} onChange={(name, v) => setData((d) => ({ ...d, [name]: v }))} />
            <div className="mt-4 flex gap-2">
                <button type="submit" className="btn-primary">{t('Show')}</button>
                <button
                    type="button"
                    className="btn-outline"
                    onClick={() => {
                        const empty = Object.fromEntries(fields.map((f) => [f.name, '']));
                        setData(empty);
                        go(empty);
                    }}
                >
                    {t('Clear')}
                </button>
            </div>
        </form>
    );
}
