import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import TwoFactorRecoveryCodes from '@/components/two-factor-recovery-codes';
import TwoFactorSetupModal from '@/components/two-factor-setup-modal';
import { Button } from '@/components/ui/button';
import { useTwoFactorAuth } from '@/hooks/use-two-factor-auth';
import { t } from '@/lib/i18n';
import { enable } from '@/routes/two-factor';

export default function TwoFactorSetup({ enabled }: { enabled: boolean }) {
    const two = useTwoFactorAuth();
    const [open, setOpen] = useState(false);

    return (
        <div className="grid gap-5">
            <Head title={t('Set up your phone')} />
            {enabled ? (
                <>
                    <p className="text-sm">{t('Your phone is ready. Save the recovery codes below in a safe place: each one lets you in once if you lose the phone.')}</p>
                    <TwoFactorRecoveryCodes recoveryCodesList={two.recoveryCodesList} fetchRecoveryCodes={two.fetchRecoveryCodes} errors={two.errors} />
                    <Button asChild>
                        <Link href="/office">{t('Open the office')}</Link>
                    </Button>
                </>
            ) : (
                <>
                    <ol className="list-decimal space-y-2 pl-5 text-sm">
                        <li>{t('Install an app for sign-in codes on your phone, for example Google Authenticator or Microsoft Authenticator.')}</li>
                        <li>{t('Press the button and scan the picture with that app.')}</li>
                        <li>{t('Type the code that the app shows.')}</li>
                    </ol>
                    <Form {...enable.form()} onSuccess={() => setOpen(true)}>
                        {({ processing }) => (
                            <Button type="submit" className="w-full" disabled={processing}>
                                <Icon name="DeviceMobile" />
                                {t('Set up my phone')}
                            </Button>
                        )}
                    </Form>
                </>
            )}
            <Link href="/logout" method="post" as="button" className="text-sm underline">{t('Sign out')}</Link>
            <TwoFactorSetupModal
                isOpen={open}
                onClose={() => setOpen(false)}
                requiresConfirmation
                twoFactorEnabled={enabled}
                qrCodeSvg={two.qrCodeSvg}
                manualSetupKey={two.manualSetupKey}
                clearSetupData={two.clearSetupData}
                fetchSetupData={two.fetchSetupData}
                errors={two.errors}
            />
        </div>
    );
}

TwoFactorSetup.layout = {
    title: 'Protect your account',
    description: 'Your access needs a code from your phone at each sign-in',
};
