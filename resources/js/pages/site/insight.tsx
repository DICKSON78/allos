import { Head } from '@inertiajs/react';
import { ArrowLink, Container } from '@/components/site/ui';
import { formatDate } from '@/lib/format';

type Props = {
    post: {
        title: string;
        excerpt: string | null;
        body: string;
        published_at: string;
        author: string;
    };
};

export default function Insight({ post }: Props) {
    return (
        <>
            <Head title={post.title} />
            <Container className="max-w-3xl py-16 lg:py-24">
                <p className="text-sm text-body">
                    {formatDate(post.published_at)} · {post.author}
                </p>
                <h1 className="mt-4 text-4xl font-extrabold tracking-tight text-balance text-brand sm:text-5xl sm:leading-[1.1]">
                    {post.title}
                </h1>
                {post.excerpt && (
                    <p className="mt-6 text-xl leading-relaxed text-body">
                        {post.excerpt}
                    </p>
                )}
                <div className="mt-10 text-lg leading-relaxed whitespace-pre-line">
                    {post.body}
                </div>
                <ArrowLink href="/insights" className="mt-12">
                    More insights
                </ArrowLink>
            </Container>
        </>
    );
}
