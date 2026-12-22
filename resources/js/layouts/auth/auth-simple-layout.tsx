import { Link } from '@inertiajs/react';
import type { AuthLayoutProps } from '@/types';

export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    return (
        <div className="login-shell font-(family-name:--o-font)">
            <main className="w-full max-w-[420px]">
                <div className="login-card">
                    <Link
                        href="/"
                        aria-label="Allos website"
                        className="mx-auto mb-4 block w-fit"
                    >
                        <img
                            src="/images/logo.png"
                            alt="Allos Co. Ltd"
                            className="h-20 w-auto"
                        />
                    </Link>
                    <div className="mb-6 text-center">
                        <h1 className="login-title font-(family-name:--o-font)!">
                            {title}
                        </h1>
                        <p className="login-subtitle">{description}</p>
                    </div>
                    {children}
                </div>
            </main>
        </div>
    );
}
