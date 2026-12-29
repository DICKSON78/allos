import { lazy } from 'react';

// Visitors of the website do not download the office, and the office does not download the website.
export const ApplicantLayout = lazy(() => import('./applicant-layout'));
export const AuthLayout = lazy(() => import('./auth-layout'));
export const OfficeLayout = lazy(() => import('./office-layout'));
export const SettingsLayout = lazy(() => import('./settings/layout'));
export const SiteLayout = lazy(() => import('./site-layout'));
