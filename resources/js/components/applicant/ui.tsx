import { useId, useState } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import { label } from '@/lib/i18n';
import { cn } from '@/lib/utils';

const box =
    'w-full rounded-xl border border-[#d5dde8] bg-white px-4 py-3 outline-none focus:border-cyan-brand focus:ring-2 focus:ring-cyan-brand/20 aria-invalid:border-red-500';

const buttons = {
    primary: 'bg-brand text-white hover:bg-[#232d78]',
    cyan: 'bg-cyan-brand text-white hover:bg-[#0c8cc9]',
    outline: 'border border-[#d5dbee] bg-white text-brand hover:border-brand/40 hover:bg-ice',
    danger: 'border border-red-200 bg-white text-red-700 hover:bg-red-50',
};

export const buttonClass = (variant: keyof typeof buttons = 'primary', small = false) =>
    cn('inline-flex items-center justify-center gap-2 rounded-xl font-semibold transition disabled:opacity-60', small ? 'px-4 py-2.5 text-sm' : 'px-6 py-3.5', buttons[variant]);

export function Button({ variant, small, className, ...props }: ComponentProps<'button'> & { variant?: keyof typeof buttons; small?: boolean }) {
    return <button type="button" {...props} className={cn(buttonClass(variant, small), className)} />;
}

type FieldProps = { label: string; error?: string; hint?: string; className?: string; plain?: boolean; value: string; onChange: (value: string) => void };

/** One question with its answer, hint and what is wrong with it. */
export function Field({ label: name, error, hint, className, plain, value, onChange, as = 'input', options, ...rest }: FieldProps & { as?: 'input' | 'textarea' | 'select'; options?: { id: string; name: string }[] } & Omit<ComponentProps<'input'>, 'value' | 'onChange'> & { rows?: number }) {
    const id = useId();
    const [shown, setShown] = useState(false);
    const secret = rest.type === 'password';
    const common = { id, value, className: cn(box, secret && 'pr-12'), 'aria-invalid': !!error, 'aria-describedby': error || hint ? `${id}-note` : undefined };

    return (
        <div className={className}>
            <label htmlFor={id} className="mb-2 block font-medium">
                {name}
                {!plain && !rest.required && !rest.readOnly && <span className="font-normal text-body"> (optional)</span>}
            </label>
            {as === 'textarea' && <textarea {...common} required={rest.required} maxLength={rest.maxLength} rows={rest.rows ?? 4} placeholder={rest.placeholder} onChange={(e) => onChange(e.target.value)} />}
            {as === 'select' && (
                <select {...common} required={rest.required} onChange={(e) => onChange(e.target.value)}>
                    {options?.map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}
                </select>
            )}
            {as === 'input' && (
                <div className="relative">
                    <input {...rest} {...common} type={secret && shown ? 'text' : rest.type} onChange={(e) => onChange(e.target.value)} />
                    {secret && (
                        <button type="button" onClick={() => setShown(!shown)} aria-label={shown ? 'Hide password' : 'Show password'} className="absolute inset-y-0 right-0 grid w-12 place-items-center text-lg text-body hover:text-brand">
                            <Icon name={shown ? 'EyeSlash' : 'Eye'} />
                        </button>
                    )}
                </div>
            )}
            {(error || hint) && <p id={`${id}-note`} role={error ? 'alert' : undefined} className={cn('mt-1.5 text-sm', error ? 'text-red-600' : 'text-body')}>{error || hint}</p>}
        </div>
    );
}

export function Check({ children, checked, onChange, error }: { children: ReactNode; checked: boolean; onChange: (on: boolean) => void; error?: string }) {
    return (
        <div>
            <label className="flex cursor-pointer items-start gap-3 leading-relaxed">
                <input type="checkbox" className="mt-1 size-5 shrink-0 accent-(--color-brand)" checked={checked} onChange={(e) => onChange(e.target.checked)} />
                <span>{children}</span>
            </label>
            {error && <p role="alert" className="mt-1.5 text-sm text-red-600">{error}</p>}
        </div>
    );
}

export function Card({ title, icon, actions, children, className, id }: { title?: string; icon?: IconName; actions?: ReactNode; children: ReactNode; className?: string; id?: string }) {
    return (
        <section id={id} className={cn('rounded-3xl border border-[#e2e8f0] bg-white p-6 sm:p-8', className)}>
            {title && (
                <div className="mb-5 flex flex-wrap items-center justify-between gap-3">
                    <h2 className="flex items-center gap-3 text-xl font-semibold">
                        {icon && <span className="grid size-10 place-items-center rounded-xl bg-ice text-xl text-cyan-brand"><Icon name={icon} /></span>}
                        {title}
                    </h2>
                    {actions}
                </div>
            )}
            {children}
        </section>
    );
}

const tones: Record<string, string> = {
    offer: 'bg-cyan-brand text-white', successful: 'bg-emerald-100 text-emerald-900', interview: 'bg-brand text-white', not_selected: 'bg-slate-100 text-slate-700', withdrawn: 'bg-slate-100 text-slate-700',
};

export function Pill({ value }: { value: string }) {
    return <span className={cn('inline-block rounded-full px-3 py-1 text-sm font-medium whitespace-nowrap', tones[value] ?? 'bg-ice text-brand')}>{label(value)}</span>;
}

export function Note({ children, icon = 'Info', tone = 'blue' }: { children: ReactNode; icon?: IconName; tone?: 'blue' | 'amber' }) {
    return (
        <div className={cn('flex flex-wrap items-center gap-x-3 gap-y-2 rounded-2xl px-5 py-4 leading-relaxed', tone === 'blue' ? 'bg-ice text-ink' : 'bg-amber-50 text-amber-950')}>
            <Icon name={icon} size={22} className="shrink-0" />
            {children}
        </div>
    );
}

/** The narrow page for signing in, registering and new passwords. */
export function Gate({ title, text, children, footer }: { title: string; text?: ReactNode; children: ReactNode; footer?: ReactNode }) {
    return (
        <div className="mx-auto w-full max-w-lg">
            <h1 className="text-4xl font-bold tracking-tight text-brand">{title}</h1>
            {text && <p className="mt-4 text-lg leading-relaxed text-body">{text}</p>}
            <Card className="mt-8">{children}</Card>
            {footer && <p className="mt-6 text-center text-body">{footer}</p>}
        </div>
    );
}
