import { useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { useId, useState } from 'react';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import { SignaturePad } from '@/components/office/signature';
import { Modal } from '@/components/office/ui';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { Option } from '@/types/office';

type Value = string | number | boolean | null | File | (string | number)[];
export type FormValues = Record<string, Value>;

export type FieldDef = {
    name: string;
    label: string;
    type?:
        | 'text'
        | 'email'
        | 'password'
        | 'number'
        | 'date'
        | 'month'
        | 'datetime-local'
        | 'url'
        | 'time'
        | 'textarea'
        | 'select'
        | 'people'
        | 'checkbox'
        | 'file'
        | 'signature';
    options?: Option[];
    /** Text of the empty choice in a select. Without it the first option is preselected. */
    none?: string;
    required?: boolean;
    hint?: string;
    placeholder?: string;
    half?: boolean;
    rows?: number;
    step?: string;
    min?: string;
    max?: string;
};

function startValues(fields: FieldDef[], initial: FormValues): FormValues {
    return Object.fromEntries(
        fields.map((f) => {
            const given = initial[f.name];

            if (given !== undefined && given !== null) {
                return [f.name, given];
            }

            if (f.type === 'checkbox') {
                return [f.name, false];
            }

            if (f.type === 'people') {
                return [f.name, []];
            }

            if (f.type === 'file') {
                return [f.name, null];
            }

            return [
                f.name,
                f.type === 'select' && f.none === undefined
                    ? (f.options?.[0]?.id ?? '')
                    : '',
            ];
        }),
    );
}

export function FormFields({
    fields,
    data,
    errors,
    onChange,
}: {
    fields: FieldDef[];
    data: FormValues;
    errors: Partial<Record<string, string>>;
    onChange: (name: string, value: Value) => void;
}) {
    return (
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            {fields.map((f) => (
                <FormField
                    key={f.name}
                    field={f}
                    value={data[f.name]}
                    error={errors[f.name]}
                    onChange={(v) => onChange(f.name, v)}
                />
            ))}
        </div>
    );
}

function FormField({
    field: f,
    value,
    error,
    onChange,
}: {
    field: FieldDef;
    value: Value;
    error?: string;
    onChange: (value: Value) => void;
}) {
    const id = useId();
    const common = {
        id,
        required: f.required,
        'aria-invalid': !!error,
        'aria-describedby': error ? `${id}-error` : undefined,
    };
    const text = typeof value === 'object' ? '' : String(value ?? '');
    let control: ReactNode;

    if (f.type === 'checkbox') {
        control = (
            <label className="flex items-center gap-2.5 text-sm">
                <input
                    {...common}
                    type="checkbox"
                    className="size-4 accent-(--o-primary)"
                    checked={!!value}
                    onChange={(e) => onChange(e.target.checked)}
                />
                {t(f.label)}
            </label>
        );
    } else if (f.type === 'textarea') {
        control = (
            <textarea
                {...common}
                className="form-textarea"
                rows={f.rows ?? 4}
                placeholder={f.placeholder}
                value={text}
                onChange={(e) => onChange(e.target.value)}
            />
        );
    } else if (f.type === 'select') {
        control = (
            <select
                {...common}
                className="form-select"
                value={text}
                onChange={(e) => onChange(e.target.value)}
            >
                {f.none !== undefined && <option value="">{t(f.none)}</option>}
                {f.options?.map((o) => (
                    <option key={o.id} value={o.id}>
                        {o.name}
                    </option>
                ))}
            </select>
        );
    } else if (f.type === 'people') {
        control = (
            <PeoplePicker
                options={f.options ?? []}
                value={Array.isArray(value) ? value : []}
                onChange={onChange}
                name={t(f.label)}
            />
        );
    } else if (f.type === 'signature') {
        control = (
            <SignaturePad value={text} onChange={onChange} label={t(f.label)} />
        );
    } else if (f.type === 'file') {
        control = (
            <input
                {...common}
                type="file"
                className="form-input"
                onChange={(e) => onChange(e.target.files?.[0] ?? null)}
            />
        );
    } else {
        control = (
            <input
                {...common}
                type={f.type ?? 'text'}
                autoComplete={
                    f.type === 'password' ? 'new-password' : undefined
                }
                className="form-input"
                placeholder={
                    f.placeholder ??
                    (f.type === 'month' ? 'YYYY-MM' : undefined)
                }
                step={f.step}
                min={f.min}
                max={f.max}
                value={text}
                onChange={(e) => onChange(e.target.value)}
            />
        );
    }

    return (
        <div className={cn('min-w-0 text-left', !f.half && 'sm:col-span-2')}>
            {f.type !== 'checkbox' && (
                <label htmlFor={id} className="form-label block">
                    {t(f.label)}
                    {f.required && (
                        <span className="text-(--o-danger)"> *</span>
                    )}
                </label>
            )}
            {control}
            {f.hint && <p className="form-hint">{t(f.hint)}</p>}
            {error && (
                <p
                    id={`${id}-error`}
                    role="alert"
                    className="mt-1 text-xs text-(--o-danger)"
                >
                    {error}
                </p>
            )}
        </div>
    );
}

function PeoplePicker({
    options,
    value,
    onChange,
    name,
}: {
    options: Option[];
    value: (string | number)[];
    onChange: (value: (string | number)[]) => void;
    name: string;
}) {
    const [query, setQuery] = useState('');
    const shown = options.filter((o) =>
        o.name.toLowerCase().includes(query.toLowerCase()),
    );

    return (
        <div
            role="group"
            aria-label={name}
            className="rounded-[14px] border border-(--o-input-border) p-2"
        >
            {options.length > 8 && (
                <input
                    type="search"
                    className="mb-1 w-full px-2 py-1.5 text-sm outline-none"
                    placeholder={t('Search')}
                    aria-label={t('Search')}
                    value={query}
                    onChange={(e) => setQuery(e.target.value)}
                />
            )}
            <div className="max-h-44 overflow-y-auto">
                {shown.map((o) => (
                    <label
                        key={o.id}
                        className="flex cursor-pointer items-center gap-2.5 rounded-lg px-2 py-1.5 text-sm hover:bg-(--o-tint)"
                    >
                        <input
                            type="checkbox"
                            className="size-4 accent-(--o-primary)"
                            checked={value.includes(o.id)}
                            onChange={(e) =>
                                onChange(
                                    e.target.checked
                                        ? [...value, o.id]
                                        : value.filter((v) => v !== o.id),
                                )
                            }
                        />
                        {o.name}
                    </label>
                ))}
            </div>
        </div>
    );
}

type FormDialogProps = {
    title: string;
    subtitle?: string;
    fields: FieldDef[];
    initial?: FormValues;
    action: string;
    method?: 'post' | 'put';
    submit?: string;
    wide?: boolean;
    /** Sent with the form without being shown. */
    extra?: FormValues;
};

/** A button that opens a form in a dialog. The form starts fresh every time it opens. */
export function FormDialog({
    trigger,
    icon,
    variant = 'primary',
    small,
    triggerTitle,
    ...form
}: FormDialogProps & {
    trigger?: string;
    icon?: IconName;
    variant?: 'primary' | 'outline';
    small?: boolean;
    triggerTitle?: string;
}) {
    const [open, setOpen] = useState(false);

    return (
        <>
            <button
                type="button"
                title={triggerTitle}
                aria-label={trigger ? undefined : triggerTitle}
                className={cn(`btn-${variant}`, small && 'btn-xs')}
                onClick={() => setOpen(true)}
            >
                {icon && <Icon name={icon} size={small ? 14 : 16} />}
                {trigger}
            </button>
            <Modal
                open={open}
                onClose={() => setOpen(false)}
                title={form.title}
                subtitle={form.subtitle}
                wide={form.wide}
            >
                <DialogForm {...form} onDone={() => setOpen(false)} />
            </Modal>
        </>
    );
}

export function DialogForm({
    fields,
    initial = {},
    action,
    method = 'post',
    submit = 'Save',
    extra,
    onDone,
}: Omit<FormDialogProps, 'title'> & { onDone: () => void }) {
    const form = useForm<FormValues>(startValues(fields, initial));
    const errors = form.errors as Partial<Record<string, string>>;
    const names = new Set(fields.map((f) => f.name));
    const other = Object.entries(errors).filter(([k]) => !names.has(k));

    const send = (e: FormEvent) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: onDone };

        // PHP only reads uploaded files from POST requests.
        if (
            method === 'put' &&
            Object.values(form.data).some((v) => v instanceof File)
        ) {
            form.transform((data) => ({ ...data, ...extra, _method: 'put' }));
            form.post(action, options);
        } else {
            form.transform((data) => ({ ...data, ...extra }));
            form[method](action, options);
        }
    };

    return (
        <form onSubmit={send}>
            <FormFields
                fields={fields}
                data={form.data}
                errors={errors}
                onChange={(name, value) => form.setData(name, value)}
            />
            {other.map(([k, message]) => (
                <p
                    key={k}
                    role="alert"
                    className="mt-3 text-xs text-(--o-danger)"
                >
                    {message}
                </p>
            ))}
            <div className="modal-footer">
                <button
                    type="submit"
                    className="btn-primary"
                    disabled={form.processing}
                >
                    {form.processing ? t('Saving…') : t(submit)}
                </button>
            </div>
        </form>
    );
}
