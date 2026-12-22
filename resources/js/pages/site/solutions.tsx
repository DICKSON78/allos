import { Head } from '@inertiajs/react';
import { Topics } from '@/components/site/topics';
import { CallToAction, PageHero } from '@/components/site/ui';
import { solutions } from '@/data/site';

export default function SolutionsPage() {
    return (
        <>
            <Head title="Solutions" />
            <PageHero
                eyebrow="Solutions"
                title="Intelligent systems, engineered for real operations"
                text="A selection of the technology solutions Allos designs, develops and supports."
            />
            <Topics topics={solutions} />
            <CallToAction />
        </>
    );
}
