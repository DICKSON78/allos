import { Head } from '@inertiajs/react';
import { ButtonLink, Container } from '@/components/site/ui';

const texts: Record<number, [string, string]> = {
    403: ['This page is not open for you', 'If you need it, ask an administrator of the office.'],
    404: ['We cannot find this page', 'The address may be wrong, or the page may have been moved.'],
    419: ['The page was open for too long', 'Go back and try again.'],
    429: ['Too many tries', 'Wait a few minutes and try again.'],
};

export default function ErrorPage({ status, message, office }: { status: number; message: string; office: boolean }) {
    const [title, text] = texts[status] ?? ['That did not work', 'Go back and try again.'];

    return (
        <section className="py-24 md:py-32">
            <Head title={title} />
            <Container>
                <div className="mx-auto max-w-xl text-center">
                    <p className="text-6xl font-semibold text-primary tabular-nums">{status}</p>
                    <h1 className="mt-4 text-3xl font-semibold text-balance">{title}</h1>
                    <p className="mt-3 text-muted-foreground">{message || text}</p>
                    <div className="mt-8 flex justify-center">
                        <ButtonLink href={office ? '/office' : '/'}>{office ? 'Back to the office' : 'Back to the home page'}</ButtonLink>
                    </div>
                </div>
            </Container>
        </section>
    );
}
