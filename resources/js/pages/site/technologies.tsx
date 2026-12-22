import { Head } from '@inertiajs/react';
import { TechLayers } from '@/components/site/tech-layers';
import { CallToAction, Container, PageHero } from '@/components/site/ui';

export default function Technologies() {
    return (
        <>
            <Head title="Technologies" />
            <PageHero
                eyebrow="Technologies"
                title="Every layer, built with tools that last"
                text="We choose established tools with long-term support, so your system can be maintained and extended for years."
            />
            <Container className="pt-4">
                <TechLayers />
            </Container>
            <CallToAction />
        </>
    );
}
