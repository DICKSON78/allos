import { Head } from '@inertiajs/react';
import { Topics } from '@/components/site/topics';
import { CallToAction, PageHero } from '@/components/site/page-parts';
import { services } from '@/data/site';

export default function ServicesPage() {
    return (
        <>
            <Head title="Services" />
            <PageHero
                shape="screen"
                title="Core technology services"
                text="End-to-end capabilities to design, build, secure and run the systems your organization depends on."
            />
            <Topics topics={services} />
            <CallToAction />
        </>
    );
}
