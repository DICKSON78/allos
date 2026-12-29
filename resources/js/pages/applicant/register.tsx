import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button, Check, Field, Gate } from '@/components/applicant/ui';
import { useCompany } from '@/hooks/use-company';
import type { Job } from '@/pages/applicant/login';

export default function Register({ job }: { job: Job }) {
    const company = useCompany();
    const form = useForm({ name: '', email: '', phone: '', password: '', password_confirmation: '', job_alerts: true, consent: false, website: '' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/applicant/register');
    };

    return (
        <>
            <Head title="Create an account" />
            <Gate
                title="Create an account"
                text={job ? `Then you can apply for the position of ${job.title}.` : 'Fill in your profile once, apply for several jobs and see how far each application is.'}
                footer={<>You have an account? <Link href={`/applicant/login${job ? `?job=${job.slug}` : ''}`} className="font-semibold text-brand underline">Sign in</Link></>}
            >
                <form onSubmit={submit} className="grid gap-5">
                    <Field label="Full name" autoComplete="name" required value={form.data.name} onChange={(v) => form.setData('name', v)} error={form.errors.name} />
                    <Field label="Email address" type="email" autoComplete="username" required value={form.data.email} onChange={(v) => form.setData('email', v)} error={form.errors.email} />
                    <Field label="Phone" type="tel" autoComplete="tel" required value={form.data.phone} onChange={(v) => form.setData('phone', v)} error={form.errors.phone} />
                    <Field label="Password" type="password" autoComplete="new-password" required hint="At least 8 characters, with letters and numbers." value={form.data.password} onChange={(v) => form.setData('password', v)} error={form.errors.password} />
                    <Field label="Password again" type="password" autoComplete="new-password" required value={form.data.password_confirmation} onChange={(v) => form.setData('password_confirmation', v)} />
                    <Check checked={form.data.consent} onChange={(v) => form.setData('consent', v)} error={form.errors.consent}>
                        {company.name} may keep my details to consider me for jobs. I can download or delete them at any time.
                    </Check>
                    <Check checked={form.data.job_alerts} onChange={(v) => form.setData('job_alerts', v)}>Email me when there is a new job.</Check>
                    <input name="website" tabIndex={-1} autoComplete="off" aria-hidden="true" className="hidden" value={form.data.website} onChange={(e) => form.setData('website', e.target.value)} />
                    <Button type="submit" disabled={form.processing}>{form.processing ? 'Creating…' : 'Create account'}</Button>
                </form>
            </Gate>
        </>
    );
}
