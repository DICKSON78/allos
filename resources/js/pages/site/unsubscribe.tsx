import { Head, useForm } from '@inertiajs/react';
import { Container } from '@/components/site/ui';

/** Where the link at the end of every mailing leads. */
export default function Unsubscribe({ token, email, out }: { token: string; email: string; out: boolean }) {
    const form = useForm({});

    return (
        <>
            <Head title="Emails from us"><meta name="robots" content="noindex, nofollow" /></Head>
            <Container className="max-w-2xl py-20 lg:py-28">
                <h1 className="text-3xl font-bold tracking-tight text-balance text-brand sm:text-4xl">{out ? 'You will not get these emails any more' : 'Stop our emails?'}</h1>
                <p className="mt-4 text-lg text-body">{out ? `We no longer send news or automatic emails to ${email}. Answers to your own questions still reach you.` : `We send news and automatic emails to ${email}. Press the button and we stop.`}</p>
                <form className="mt-8" onSubmit={(e) => { e.preventDefault(); form.post(out ? `/subscribe-again/${token}` : `/unsubscribe/${token}`, { preserveScroll: true }); }}>
                    <button type="submit" disabled={form.processing} className="rounded-full bg-brand px-7 py-3.5 font-semibold text-white transition hover:bg-brand/90 disabled:opacity-60">{out ? 'I pressed it by mistake' : 'Stop these emails'}</button>
                </form>
            </Container>
        </>
    );
}
