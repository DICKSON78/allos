import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button, Field, Gate } from '@/components/applicant/ui';

export default function ResetPassword({ token, email }: { token: string; email: string }) {
    const form = useForm({ token, email, password: '', password_confirmation: '' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/applicant/reset-password');
    };

    return (
        <>
            <Head title="Choose a new password" />
            <Gate title="New password" text={email} footer={<Link href="/applicant/forgot-password" className="font-semibold text-brand underline">Ask for a new link</Link>}>
                <form onSubmit={submit} className="grid gap-5">
                    <Field label="New password" type="password" autoComplete="new-password" required hint="At least 8 characters, with letters and numbers." value={form.data.password} onChange={(v) => form.setData('password', v)} error={form.errors.password ?? form.errors.email} />
                    <Field label="Password again" type="password" autoComplete="new-password" required value={form.data.password_confirmation} onChange={(v) => form.setData('password_confirmation', v)} />
                    <Button type="submit" disabled={form.processing}>Save the password</Button>
                </form>
            </Gate>
        </>
    );
}
