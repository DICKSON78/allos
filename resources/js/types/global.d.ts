import type { Company } from '@/hooks/use-company';
import type { Auth } from '@/types/auth';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            company: Company;
            /** Somebody signed in to the applicant portal, never a user of the office. */
            applicant: { name: string; email: string; verify: boolean; unread: number } | null;
            errors: Partial<Record<string, string>>;
            locale: string;
            timer: {
                task_id: number;
                started_at: string;
                task: {
                    number: number;
                    title: string;
                    project: { key: string };
                };
            } | null;
            [key: string]: unknown;
        };
    }
}
