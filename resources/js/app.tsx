import { createInertiaApp } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import AuthLayout from '@/layouts/auth-layout';
import OfficeLayout from '@/layouts/office-layout';
import SettingsLayout from '@/layouts/settings/layout';
import SiteLayout from '@/layouts/site-layout';
import { watchErrors } from '@/lib/errors';

watchErrors();

const appName = import.meta.env.VITE_APP_NAME || 'Allos';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        if (name.startsWith('site/')) {
            return SiteLayout;
        }

        if (name.startsWith('auth/')) {
            return AuthLayout;
        }

        return name.startsWith('settings/')
            ? [OfficeLayout, SettingsLayout]
            : OfficeLayout;
    },
    strictMode: true,
    withApp(app) {
        return (
            <>
                {app}
                <Toaster />
            </>
        );
    },
    progress: { color: '#109fe3' },
});
