import { Head } from '@inertiajs/react';
import { TechGrid } from '@/components/site/tech-grid';
import { CallToAction, Container, PageHero } from '@/components/site/ui';

export default function Technologies() {
    return (
        <>
            <Head title="Technologies" />
            <PageHero
                eyebrow="Technologies"
                title="What we build with"
                text="We choose established tools with long-term support, so your system can be maintained and extended for years."
            />
            <section className="bg-[#f7f7f7] py-16 lg:py-20">
                <Container>
                    <TechGrid />
                </Container>
            </section>
            <CallToAction />
        </>
    );
}
