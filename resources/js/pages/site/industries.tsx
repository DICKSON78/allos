import { Head } from '@inertiajs/react';
import { DomainGrid } from '@/components/site/domain-grid';
import {
    CallToAction,
    Container,
    PageHero,
} from '@/components/site/ui';

export default function Industries() {
    return (
        <>
            <Head title="Industries" />
            <PageHero
                eyebrow="Industries"
                title="Built for the way your organization works"
                text="We combine technical depth with a genuine understanding of how organizations operate, across the public sector, business and development."
            />
            <Container className="pt-8">
                <DomainGrid detailed />
            </Container>
            <CallToAction />
        </>
    );
}
