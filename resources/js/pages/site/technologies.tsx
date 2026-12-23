import { Head } from '@inertiajs/react';
import { Rise } from '@/components/site/motion';
import { TechLayers } from '@/components/site/tech-layers';
import { CallToAction, PageHero } from '@/components/site/page-parts';
import { Container } from '@/components/site/ui';

export default function Technologies() {
    return (
        <>
            <Head title="Technologies" />
            <PageHero
                shape="layers"
                title="Every layer, built with tools that last"
                text="We choose established tools with long-term support, so your system can be maintained and extended for years."
            />
            <Container className="pt-16 lg:pt-24">
                <Rise>
                    <TechLayers />
                </Rise>
            </Container>
            <CallToAction />
        </>
    );
}
