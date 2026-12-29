import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button, Check, Field, Gate } from '@/components/applicant/ui';

export type Job = { title: string; slug: string } | null;

export default function Login({ job }: { job: Job }) {
    const form = useForm({ email: '', password: '', remember: false });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/applicant/login', { onError: () => form.reset('password') });
    };

    return (
        <>
            <Head title="Applicant portal" />
            <Gate
                title="Applicant portal"
                text={job ? `Sign in to apply for the position of ${job.title}.` : 'Sign in to apply for a job and to follow your applications.'}
                footer={<>No account yet? <Link href={`/applicant/register${job ? `?job=${job.slug}` : ''}`} className="font-semibold text-brand underline">Create an account</Link></>}
            >
                <form onSubmit={submit} className="grid gap-5">
                    <Field label="Email address" type="email" autoComplete="username" required value={form.data.email} onChange={(v) => form.setData('email', v)} error={form.errors.email} />
                    <Field label="Password" type="password" autoComplete="current-password" required value={form.data.password} onChange={(v) => form.setData('password', v)} error={form.errors.password} />
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <Check checked={form.data.remember} onChange={(v) => form.setData('remember', v)}>Keep me signed in</Check>
                        <Link href="/applicant/forgot-password" className="font-medium text-brand underline">Forgot password?</Link>
                    </div>
                    <Button type="submit" disabled={form.processing}>{form.processing ? 'Signing in…' : 'Sign in'}</Button>
                </form>
            </Gate>
        </>
    );
}
