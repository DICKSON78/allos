import { Form, Head } from '@inertiajs/react';
import { useRef } from 'react';
import { Icon } from '@/components/icon';
import { ActionButton, Status } from '@/components/office/ui';
import { formatDateTime } from '@/lib/format';
import { t } from '@/lib/i18n';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { edit } from '@/routes/security';
import type { Props as ManageTwoFactorProps } from '@/components/manage-two-factor';
import ManageTwoFactor from '@/components/manage-two-factor';

// oxfmt-ignore
type Props = {
    passwordRules: string;
    mustHave: boolean;
    sessions: { id: string; device: string; ip: string | null; at: string; here: boolean }[];
    history: { id: number; result: string; device: string; ip: string | null; created_at: string }[];
} &
    ManageTwoFactorProps;

export default function Security(props: Props) {
    const passwordInput = useRef<HTMLInputElement>(null);
    const currentPasswordInput = useRef<HTMLInputElement>(null);

    return (
        <>
            <Head title="Security settings" />

            <h1 className="sr-only">Security settings</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Update password"
                    description="Ensure your account is using a long, random password to stay secure"
                />

                <Form
                    {...SecurityController.update.form()}
                    options={{
                        preserveScroll: true,
                    }}
                    resetOnError={[
                        'password',
                        'password_confirmation',
                        'current_password',
                    ]}
                    resetOnSuccess
                    onError={(errors) => {
                        if (errors.password) {
                            passwordInput.current?.focus();
                        }

                        if (errors.current_password) {
                            currentPasswordInput.current?.focus();
                        }
                    }}
                    className="space-y-6"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="current_password">
                                    Current password
                                </Label>

                                <PasswordInput
                                    id="current_password"
                                    ref={currentPasswordInput}
                                    name="current_password"
                                    className="mt-1 block w-full"
                                    autoComplete="current-password"
                                    placeholder="Current password"
                                />

                                <InputError message={errors.current_password} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password">New password</Label>

                                <PasswordInput
                                    id="password"
                                    ref={passwordInput}
                                    name="password"
                                    className="mt-1 block w-full"
                                    autoComplete="new-password"
                                    placeholder="New password"
                                    passwordrules={props.passwordRules}
                                />

                                <InputError message={errors.password} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password_confirmation">
                                    Confirm password
                                </Label>

                                <PasswordInput
                                    id="password_confirmation"
                                    name="password_confirmation"
                                    className="mt-1 block w-full"
                                    autoComplete="new-password"
                                    placeholder="Confirm password"
                                    passwordrules={props.passwordRules}
                                />

                                <InputError
                                    message={errors.password_confirmation}
                                />
                            </div>

                            <div className="flex items-center gap-4">
                                <Button
                                    disabled={processing}
                                    data-test="update-password-button"
                                >
                                    Save
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>

            <ManageTwoFactor
                canManageTwoFactor={props.canManageTwoFactor}
                requiresConfirmation={props.requiresConfirmation}
                twoFactorEnabled={props.twoFactorEnabled}
            />
            {props.mustHave && (
                <p className="-mt-8 text-sm text-(--o-muted)">
                    {t('Your access needs a code from the phone. If you switch it off, you set it up again before the office opens.')}
                </p>
            )}

            <section className="space-y-4">
                <Heading variant="small" title={t('Where you are signed in')} description={t('End a session that you do not know, and change your password.')} />
                <ul className="divide-y divide-(--o-border)">
                    {props.sessions.map((s) => (
                        <li key={s.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                            <span className="flex min-w-0 items-center gap-3">
                                <Icon name={/iPhone|Android|iPad/.test(s.device) ? 'DeviceMobile' : 'Laptop'} size={22} />
                                <span>
                                    <span className="font-medium">{s.device}</span>
                                    <span className="block text-xs text-(--o-muted)">{[s.ip, s.here ? t('this device') : formatDateTime(s.at)].filter(Boolean).join(', ')}</span>
                                </span>
                            </span>
                            {!s.here && <ActionButton href={`/settings/sessions/${s.id}`} method="delete" icon="SignOut">{t('Sign out')}</ActionButton>}
                        </li>
                    ))}
                </ul>
                {props.sessions.length > 1 && <ActionButton href="/settings/sessions" method="delete" icon="SignOut" confirm={t('Sign out on every device except this one?')}>{t('Sign out everywhere else')}</ActionButton>}
            </section>

            <section className="space-y-4">
                <Heading variant="small" title={t('Latest sign-ins')} description={t('Also the tries that did not work')} />
                <ul className="divide-y divide-(--o-border)">
                    {props.history.map((h) => (
                        <li key={h.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5">
                            <span>
                                {h.device}
                                <span className="block text-xs text-(--o-muted)">{[formatDateTime(h.created_at), h.ip].filter(Boolean).join(', ')}</span>
                            </span>
                            <Status value={h.result} />
                        </li>
                    ))}
                </ul>
            </section>

        </>
    );
}

Security.layout = {
    breadcrumbs: [
        {
            title: 'Security settings',
            href: edit(),
        },
    ],
};
