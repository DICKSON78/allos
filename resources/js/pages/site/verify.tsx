import { Head } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { Container } from '@/components/site/ui';
import { formatDateTime } from '@/lib/format';
import { label } from '@/lib/i18n';

type Props = { signature: { code: string; name: string; label: string | null; purpose: string; created_at: string; genuine: boolean; unchanged: boolean | null } | null };

/** Opened with the code on a signed paper. */
export default function Verify({ signature: s }: Props) {
    const good = !!s && s.genuine && s.unchanged !== false;
    const title = !s ? 'We do not know this code' : !s.genuine ? 'This signature is not genuine' : s.unchanged === false ? 'Changed after signing' : 'This signature is genuine';
    const text = !s
        ? 'Check that the whole address was copied. A paper with a code we do not know was not signed here.'
        : !s.genuine
          ? 'The record of this signature was altered. Do not rely on the paper.'
          : s.unchanged === false
            ? 'The person did sign, but what they signed was changed later. Ask for the current version.'
            : s.unchanged
              ? 'The person signed it, and it has not changed since then.'
              : 'The person signed it.';

    return (
        <>
            <Head title="Check a signature">
                <meta name="robots" content="noindex, nofollow" />
            </Head>
            <Container className="max-w-3xl py-14 lg:py-20">
                <Icon name={good ? 'CheckCircle' : 'WarningCircle'} size={48} className={good ? 'text-emerald-600' : 'text-red-600'} />
                <h1 className="mt-4 text-3xl font-bold tracking-tight text-brand sm:text-4xl">{title}</h1>
                <p className="mt-3 text-body">{text}</p>
                {s && (
                    <dl className="mt-10 divide-y divide-slate-200 border-y border-slate-200">
                        {[
                            ['Signed by', s.name],
                            ['What', s.label ?? '–'],
                            ['As', label(s.purpose)],
                            ['When', formatDateTime(s.created_at)],
                            ['Code', s.code],
                        ].map(([name, value]) => (
                            <div key={name} className="grid gap-1 py-3.5 sm:grid-cols-[180px_minmax(0,1fr)]">
                                <dt className="text-body">{name}</dt>
                                <dd className="font-medium break-all text-brand">{value}</dd>
                            </div>
                        ))}
                    </dl>
                )}
            </Container>
        </>
    );
}
