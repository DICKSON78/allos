import { Head } from '@inertiajs/react';
import { CallToAction, Container, PageHero } from '@/components/site/ui';
import { Principles, WhyAllos } from '@/pages/site/home';

export default function About() {
    return (
        <>
            <Head title="About Us" />
            <PageHero
                eyebrow="Who we are"
                title="Technology That Moves Organizations Forward."
                text="Allos Company Limited is a Tanzania-based technology partner focused on developing reliable digital solutions for modern organizations."
            />
            <section className="pt-8 pb-20 lg:pb-28">
                <Container>
                    <div className="grid gap-8 text-lg leading-relaxed text-body lg:grid-cols-2 lg:gap-16">
                        <p>
                            We work closely with businesses, public institutions
                            and development organizations to understand real
                            operational challenges — then engineer software and
                            infrastructure that is secure, scalable and built to
                            last.
                        </p>
                        <p>
                            We design and develop innovative software systems,
                            secure digital infrastructure and intelligent
                            technology solutions that help organizations
                            transform operations and unlock new opportunities.
                        </p>
                    </div>
                    <Principles className="mt-14" />
                </Container>
            </section>
            <WhyAllos />
            <CallToAction />
        </>
    );
}
