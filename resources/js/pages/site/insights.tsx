import { Head, Link } from '@inertiajs/react';
import { PageHero } from '@/components/site/page-parts';
import { Container } from '@/components/site/ui';
import { formatDate } from '@/lib/format';

type Post = {
    id: number;
    title: string;
    slug: string;
    excerpt: string | null;
    published_at: string;
};

export default function Insights({ posts }: { posts: Post[] }) {
    return (
        <>
            <Head title="Insights" />
            <PageHero
                shape="data"
                short
                title="Ideas and updates from our team"
                text="Notes on software, data, security and running reliable systems."
            />
            <Container className="grid gap-5 pt-16 pb-24 md:grid-cols-2 lg:grid-cols-3">
                {posts.length === 0 && (
                    <p className="text-lg text-body md:col-span-3">
                        No articles yet. Please check back soon.
                    </p>
                )}
                {posts.map((p) => (
                    <Link
                        key={p.id}
                        href={`/insights/${p.slug}`}
                        className="group rounded-3xl border border-[#e2e8f0] p-7 transition hover:border-cyan-brand"
                    >
                        <p className="text-sm text-body">
                            {formatDate(p.published_at)}
                        </p>
                        <h2 className="mt-3 text-xl font-bold group-hover:text-brand">
                            {p.title}
                        </h2>
                        {p.excerpt && (
                            <p className="mt-2 leading-relaxed text-body">
                                {p.excerpt}
                            </p>
                        )}
                    </Link>
                ))}
            </Container>
        </>
    );
}
