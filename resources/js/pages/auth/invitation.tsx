import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Props = { token: string; email: string; passwordRules: string };

export default function Invitation({ token, email, passwordRules }: Props) {
    const form = useForm({ name: '', password: '', password_confirmation: '' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(`/invitation/${token}`);
    };

    return (
        <form onSubmit={submit} className="grid gap-5">
            <Head title="Create your account" />
            <div className="grid gap-2">
                <Label htmlFor="email">Email address</Label>
                <Input id="email" value={email} readOnly autoComplete="username" />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="name">Full name</Label>
                <Input
                    id="name"
                    required
                    autoFocus
                    autoComplete="name"
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                />
                <InputError message={form.errors.name} />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="password">Password</Label>
                <PasswordInput
                    id="password"
                    required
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
                    onChange={(e) =>
                        form.setData('password_confirmation', e.target.value)
                    }
                />
            </div>
            <Button type="submit" disabled={form.processing}>
                Create account
            </Button>
        </form>
    );
}

Invitation.layout = {
    title: 'Join Allos Office',
    description: 'Choose your name and password to finish',
};
