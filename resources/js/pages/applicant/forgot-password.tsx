import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button, Field, Gate, Note } from '@/components/applicant/ui';
import { useCompany } from '@/hooks/use-company';

export default function ForgotPassword({ status, canMail }: { status: string | null; canMail: boolean }) {
    const company = useCompany();
    const form = useForm({ email: '' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/applicant/forgot-password');
    };

    return (
        <>
            <Head title="Choose a new password" />
            <Gate title="New password" text={canMail && 'Write the email address of your account. We send you a link to choose a new password.'} footer={<Link href="/applicant/login" className="font-semibold text-brand underline">Back to sign in</Link>}>
                {canMail ? (
                    <form onSubmit={submit} className="grid gap-5">
                        {status && <div role="status"><Note icon="CheckCircle"><p className="flex-1">{status}</p></Note></div>}
                        <Field label="Email address" type="email" autoComplete="username" required value={form.data.email} onChange={(v) => form.setData('email', v)} error={form.errors.email} />
                        <Button type="submit" disabled={form.processing}>Send the link</Button>
                    </form>
                ) : (
                    <p className="leading-relaxed">
                        Please call us on <a href={`tel:${company.phone.replaceAll(' ', '')}`} className="font-semibold text-brand underline">{company.phone}</a>. We will give you a link to choose a new password.
                    </p>
                )}
            </Gate>
        </>
    );
}
