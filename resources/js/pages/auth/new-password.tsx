import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export default function NewPassword({ email, passwordRules }: { email: string; passwordRules: string }) {
    const form = useForm({ password: '', password_confirmation: '' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/new-password', { onError: () => form.reset() });
    };

    return (
        <form onSubmit={submit} className="grid gap-5">
            <Head title="Choose your password" />
            <div className="grid gap-2">
                <Label htmlFor="email">Email address</Label>
                <Input id="email" value={email} readOnly autoComplete="username" />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="password">New password</Label>
                <PasswordInput
                    id="password"
                    required
                    autoFocus
                    autoComplete="new-password"
                    passwordrules={passwordRules}
                    value={form.data.password}
                    onChange={(e) => form.setData('password', e.target.value)}
                />
                <InputError message={form.errors.password} />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="password_confirmation">Confirm password</Label>
                <PasswordInput
                    id="password_confirmation"
                    required
                    autoComplete="new-password"
                    value={form.data.password_confirmation}
                    onChange={(e) => form.setData('password_confirmation', e.target.value)}
                />
            </div>
            <Button type="submit" disabled={form.processing}>Save and open the office</Button>
            <Link href="/logout" method="post" as="button" className="text-sm underline">Sign out</Link>
        </form>
    );
}

NewPassword.layout = {
    title: 'Choose your password',
    description: 'Only you should know it, so replace the first one now',
};
