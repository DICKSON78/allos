import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Button, Card, Check, Field, buttonClass } from '@/components/applicant/ui';
import { Icon } from '@/components/icon';

type Props = { account: { email: string; verified: boolean; job_alerts: boolean } };

export default function Settings({ account }: Props) {
    const email = useForm({ email: account.email, current_password: '' });
    const password = useForm({ current_password: '', password: '', password_confirmation: '' });
    const closing = useForm({ current_password: '' });
    const [sure, setSure] = useState(false);

    return (
        <>
            <Head title="Settings" />
            <h1 className="text-4xl font-bold tracking-tight text-brand">Settings</h1>
            <div className="mt-8 grid items-start gap-6 lg:grid-cols-2">
                <Card title="Email address" icon="EnvelopeSimple">
                    <form className="grid gap-5" onSubmit={(e) => { e.preventDefault(); email.put('/applicant/settings/email', { preserveScroll: true, onSuccess: () => email.reset('current_password') }); }}>
                        <Field label="Email address" type="email" autoComplete="email" required value={email.data.email} onChange={(v) => email.setData('email', v)} error={email.errors.email} hint={account.verified && email.data.email === account.email ? 'Confirmed.' : undefined} />
                        <Field label="Your password" type="password" autoComplete="current-password" required value={email.data.current_password} onChange={(v) => email.setData('current_password', v)} error={email.errors.current_password} />
                        <Button type="submit" small className="justify-self-start" disabled={email.processing || email.data.email === account.email}>Save the address</Button>
                    </form>
                </Card>
                <Card title="Password" icon="LockSimple">
                    <form className="grid gap-5" onSubmit={(e) => { e.preventDefault(); password.put('/applicant/settings/password', { preserveScroll: true, onSuccess: () => password.reset() }); }}>
                        <Field label="Old password" type="password" autoComplete="current-password" required value={password.data.current_password} onChange={(v) => password.setData('current_password', v)} error={password.errors.current_password} />
                        <Field label="New password" type="password" autoComplete="new-password" required hint="At least 8 characters, with letters and numbers." value={password.data.password} onChange={(v) => password.setData('password', v)} error={password.errors.password} />
                        <Field label="New password again" type="password" autoComplete="new-password" required value={password.data.password_confirmation} onChange={(v) => password.setData('password_confirmation', v)} />
                        <Button type="submit" small className="justify-self-start" disabled={password.processing}>Save the password</Button>
                    </form>
                </Card>
                <Card title="News about jobs" icon="Bell">
                    <Check checked={account.job_alerts} onChange={(on) => router.put('/applicant/settings/alerts', { job_alerts: on }, { preserveScroll: true, preserveState: true })}>Email me when there is a new job.</Check>
                </Card>
                <Card title="Your data" icon="ShieldCheck">
                    <p className="mb-5 leading-relaxed text-body">Download everything that you gave us, or delete your account. After that nobody can bring it back.</p>
                    <div className="flex flex-wrap gap-2.5">
                        <a href="/applicant/export" className={buttonClass('outline', true)}><Icon name="DownloadSimple" /> Download my data</a>
                        {!sure && <Button small variant="danger" onClick={() => setSure(true)}>Delete my account</Button>}
                    </div>
                    {sure && (
                        <form className="mt-6 grid gap-4 border-t border-[#e2e8f0] pt-6" onSubmit={(e) => { e.preventDefault(); closing.delete('/applicant/account', { preserveScroll: true }); }}>
                            <p className="leading-relaxed">Your profile, your CV and your applications will be deleted, and planned interviews cancelled. Only applications that led to a job stay with us.</p>
                            <Field label="Your password" type="password" autoComplete="current-password" required value={closing.data.current_password} onChange={(v) => closing.setData('current_password', v)} error={closing.errors.current_password} />
                            <div className="flex flex-wrap gap-2.5">
                                <Button type="submit" small variant="danger" disabled={closing.processing}>Delete everything</Button>
                                <Button small variant="outline" onClick={() => setSure(false)}>Keep my account</Button>
                            </div>
                        </form>
                    )}
                </Card>
            </div>
        </>
    );
}
