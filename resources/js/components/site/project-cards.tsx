import { Link } from '@inertiajs/react';
import { Icon } from '@/components/icon';

export type ProjectSummary = {
    id: number;
    title: string;
    slug: string;
    client: string | null;
    category: string | null;
    summary: string;
    technologies: string[];
    services: string[] | null;
    color: string;
    image_url: string | null;
    logo_url: string | null;
};

export function ProjectCards({ projects }: { projects: ProjectSummary[] }) {
    return (
        <div className="grid gap-5 md:grid-cols-2 lg:grid-cols-3">
            {projects.map((p) => (
                <Link
                    key={p.id}
                    href={`/projects/${p.slug}`}
                    className="group flex flex-col overflow-hidden rounded-3xl border border-[#e2e8f0] bg-white transition hover:border-cyan-brand"
                >
                    {p.image_url ? (
                        <img
                            src={p.image_url}
                            alt=""
                            loading="lazy"
                            className="aspect-[16/10] w-full object-cover object-left-top"
                        />
                    ) : (
                        <span
                            style={{ backgroundColor: p.color }}
                            className="grid aspect-[16/10] place-items-center text-5xl text-white/70"
                        >
                            <Icon name="Code" />
                        </span>
                    )}
                    <span className="flex flex-1 flex-col p-7">
                        {p.category && (
                            <span className="text-sm font-medium text-cyan-brand">
                                {p.category}
                            </span>
                        )}
                        <span className="mt-1 text-xl font-semibold group-hover:text-brand">
                            {p.title}
                        </span>
                        <span className="mt-2 leading-relaxed text-body">
                            {p.summary}
                        </span>
                        {p.technologies.length > 0 && (
                            <span className="mt-auto pt-5 text-sm text-body">
                                {p.technologies.join(' · ')}
                            </span>
                        )}
                    </span>
                </Link>
            ))}
        </div>
    );
}
