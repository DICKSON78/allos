import { Icon } from '@/components/icon';
import { Rise } from '@/components/site/motion';
import { ArrowLink } from '@/components/site/ui';
import { cn } from '@/lib/utils';

export type ProjectSummary = {
    id: number;
    title: string;
    slug: string;
    client: string | null;
    category: string | null;
    summary: string;
    services: string[] | null;
    image_url: string | null;
    logo_url: string | null;
};

/** Each project in the same console window as the hero, on alternating sides. */
export function ProjectShowcase({ projects }: { projects: ProjectSummary[] }) {
    return (
        <div className="space-y-20 lg:space-y-32">
            {projects.map((p, i) => {
                const flipped = i % 2 === 1;

                return (
                    <article
                        key={p.id}
                        className="grid items-center gap-10 lg:grid-cols-12 lg:gap-14"
                    >
                        <Rise
                            turn={flipped ? -30 : 30}
                            tilt={24}
                            className={cn(
                                'relative lg:col-span-7',
                                flipped && 'lg:order-2',
                            )}
                        >
                            <div
                                className={cn(
                                    'absolute inset-y-0 w-4/5 overflow-hidden rounded-[2rem]',
                                    flipped
                                        ? 'right-0 bg-cyan-brand'
                                        : 'left-0 bg-brand',
                                )}
                            >
                                <div className="size-full bg-grid [--grid:#ffffff14]" />
                            </div>
                            <div
                                className={cn(
                                    'relative my-7 translate-z-14 overflow-hidden rounded-2xl border border-[#dfe6f0] bg-white shadow-[0_24px_50px_-20px_#0b114759] sm:my-10',
                                    flipped ? 'mr-5 sm:mr-10' : 'ml-5 sm:ml-10',
                                )}
                            >
                                <div className="flex h-9 items-center gap-2 border-b border-[#eef2f8] bg-mist px-4 text-xs text-body">
                                    {[0, 1, 2].map((dot) => (
                                        <span
                                            key={dot}
                                            className="size-2.5 rounded-full bg-[#cbd5e1]"
                                        />
                                    ))}
                                    <span className="ml-2 font-medium">
                                        {p.title}
                                    </span>
                                </div>
                                {p.image_url ? (
                                    <img
                                        src={p.image_url}
                                        alt={`${p.title} on a computer screen`}
                                        loading="lazy"
                                        className="aspect-[16/9] w-full object-cover object-left-top"
                                    />
                                ) : (
                                    <span className="grid aspect-[16/9] place-items-center text-6xl text-brand/40">
                                        <Icon name="Code" />
                                    </span>
                                )}
                            </div>
                        </Rise>
                        <div className="lg:col-span-5">
                            {p.logo_url && (
                                <img
                                    src={p.logo_url}
                                    alt={p.client ?? ''}
                                    className="mb-5 h-12 max-w-48 object-contain object-left"
                                />
                            )}
                            <p className="font-medium text-cyan-brand">
                                {[p.category, p.client]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </p>
                            <h3 className="mt-1 text-3xl font-bold text-brand sm:text-4xl">
                                {p.title}
                            </h3>
                            <p className="mt-4 text-lg leading-relaxed text-body">
                                {p.summary}
                            </p>
                            {!!p.services?.length && (
                                <ul className="mt-6 grid gap-x-6 gap-y-2.5 sm:grid-cols-2">
                                    {p.services.map((x) => (
                                        <li
                                            key={x}
                                            className="flex items-center gap-2"
                                        >
                                            <Icon
                                                name="CheckCircle"
                                                size={20}
                                                className="text-cyan-brand"
                                            />
                                            {x}
                                        </li>
                                    ))}
                                </ul>
                            )}
                            <ArrowLink
                                href={`/projects/${p.slug}`}
                                className="mt-8"
                            >
                                See {p.title}
                            </ArrowLink>
                        </div>
                    </article>
                );
            })}
        </div>
    );
}
