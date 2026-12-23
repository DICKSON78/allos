import { Head } from '@inertiajs/react';
import { FilmBand } from '@/components/site/film';
import { CallToAction, PageHero } from '@/components/site/page-parts';
import { Container } from '@/components/site/ui';
import { Principles, WhyAllos } from '@/pages/site/home';

export default function About() {
    return (
        <>
            <Head title="About Us" />
            <PageHero
                shape="mountain"
                title="Technology That Moves Organizations Forward."
                text="Allos Company Limited is a Tanzania-based technology partner focused on developing reliable digital solutions for modern organizations."
            />
            <FilmBand name="city" className="pt-4">
                <Container className="grid gap-8 py-20 text-xl text-ink leading-relaxed lg:grid-cols-2 lg:gap-16 lg:text-2xl lg:leading-relaxed">
                    <p>We work closely with businesses, public institutions and development organizations to understand real operational challenges — then engineer software and infrastructure that is secure, scalable and built to last.</p>
                    <p>We design and develop innovative software systems, secure digital infrastructure and intelligent technology solutions that help organizations transform operations and unlock new opportunities.</p>
                </Container>
            </FilmBand>
            <Container className="py-20 lg:py-28">
                <Principles />
            </Container>
            <WhyAllos />
            <CallToAction flush />
        </>
    );
}
