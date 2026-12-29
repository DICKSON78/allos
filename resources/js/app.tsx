import { createInertiaApp } from '@inertiajs/react';
import { Suspense } from 'react';
import { Toaster } from '@/components/ui/sonner';
import { ApplicantLayout, AuthLayout, OfficeLayout, SettingsLayout, SiteLayout } from '@/layouts';
import { watchErrors } from '@/lib/errors';

watchErrors();

const appName = import.meta.env.VITE_APP_NAME || 'Allos';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        if (name.startsWith('site/')) {
            return SiteLayout;
        }

        if (name.startsWith('applicant/')) {
            return [SiteLayout, ApplicantLayout];
        }

        if (name.startsWith('auth/')) {
            return AuthLayout;
        }

        return name.startsWith('settings/')
            ? [OfficeLayout, SettingsLayout]
            : OfficeLayout;
    },
    defaults: {
        // From one page of the website to the next like a change of scene. The office stays quick and still.
        visitOptions: (_href, options) => (document.querySelector('.site-header') && (options.method ?? 'get') === 'get' && !options.preserveState && !options.prefetch ? { ...options, viewTransition: true } : options),
    },
    strictMode: true,
    withApp(app) {
        return (
            <>
                <Suspense>{app}</Suspense>
                <Toaster />
            </>
        );
    },
    progress: { color: '#109fe3' },
});
