import type { ReactNode } from 'react';
import { Icon } from '@/components/icon';
import { Facts } from '@/components/office/finance';
import { formatMonth } from '@/lib/format';
import { label, t } from '@/lib/i18n';

export type ApplicantProfile = {
    phone: string | null;
    city: string | null;
    headline: string | null;
    about: string | null;
    links: string[] | null;
    skills: string[] | null;
    languages: { name: string; level: string }[] | null;
    education: { school: string; degree?: string | null; from?: number | null; to?: number | null }[] | null;
    experience: { company: string; title: string; from?: string | null; to?: string | null; text?: string | null }[] | null;
};

const Part = ({ name, children }: { name: string; children: ReactNode }) => (
    <section>
        <h3 className="mb-2 text-xs text-(--o-muted)">{t(name)}</h3>
        {children}
    </section>
);

/** What an applicant wrote about the own work, learning and skills. */
export function ProfileView({ profile: p }: { profile: ApplicantProfile }) {
    const empty = !p.headline && !p.about && !p.city && ![p.links, p.skills, p.languages, p.education, p.experience].some((l) => l?.length);

    if (empty) {
        return <p className="text-(--o-muted)">{t('The profile is empty.')}</p>;
    }

    return (
        <div className="grid gap-5">
            {(p.headline || p.city) && <Facts rows={[...(p.headline ? [['Headline', p.headline] as [string, ReactNode]] : []), ...(p.city ? [['City', p.city] as [string, ReactNode]] : [])]} />}
            {p.about && <Part name="About"><p className="break-words whitespace-pre-line">{p.about}</p></Part>}
            {!!p.skills?.length && <Part name="Skills"><SkillList skills={p.skills} /></Part>}
            {!!p.experience?.length && (
                <Part name="Experience">
                    <ul className="space-y-3">
                        {p.experience.map((e, i) => (
                            <li key={i}>
                                <strong className="font-medium">{e.title}, {e.company}</strong>
                                {(e.from || e.to) && <span className="block text-xs text-(--o-muted)">{e.from ? formatMonth(e.from) : '…'} – {e.to ? formatMonth(e.to) : t('today')}</span>}
                                {e.text && <p className="mt-1 break-words whitespace-pre-line">{e.text}</p>}
                            </li>
                        ))}
                    </ul>
                </Part>
            )}
            {!!p.education?.length && (
                <Part name="Education">
                    <ul className="space-y-2">
                        {p.education.map((e, i) => (
                            <li key={i}><strong className="font-medium">{[e.degree, e.school].filter(Boolean).join(', ')}</strong>{(e.from || e.to) && <span className="block text-xs text-(--o-muted)">{e.from ?? '…'} – {e.to ?? t('today')}</span>}</li>
                        ))}
                    </ul>
                </Part>
            )}
            {!!p.languages?.length && <Part name="Languages"><p>{p.languages.map((l) => `${l.name} (${label(l.level)})`).join(', ')}</p></Part>}
            {!!p.links?.length && (
                <Part name="Links">
                    <ul className="space-y-1">
                        {p.links.map((l) => <li key={l}><a href={l} target="_blank" rel="noopener noreferrer nofollow" className="inline-flex max-w-full items-center gap-1.5 text-(--o-primary-dark) hover:underline"><Icon name="LinkSimple" className="shrink-0" /><span className="truncate">{l.replace(/^https?:\/\//, '')}</span></a></li>)}
                    </ul>
                </Part>
            )}
        </div>
    );
}

export const SkillList = ({ skills }: { skills: string[] }) => (
    <ul className="flex flex-wrap gap-1.5">{skills.map((s) => <li key={s} className="rounded-full bg-(--o-tint) px-2.5 py-1 text-xs">{s}</li>)}</ul>
);
