import { Head } from '@inertiajs/react';
import { TechLogo } from '@/components/site/tech-logo';
import { CallToAction, Container, PageHero } from '@/components/site/ui';
import { technologies } from '@/data/site';

export default function Technologies() {
    return (
        <>
            <Head title="Technologies" />
            <PageHero
                eyebrow="Technologies"
                title="What we build with"
                text="We choose established tools with long-term support, so your system can be maintained and extended for years."
            />
            <Container className="divide-y divide-[#e2e8f0]">
                {technologies.map((x) => (
                    <section
                        key={x.group}
                        className="grid gap-8 py-12 lg:grid-cols-[1fr_1.8fr]"
                    >
                        <div>
                            <h2 className="text-2xl font-bold text-brand">
                                {x.group}
                            </h2>
                            <p className="mt-3 max-w-sm leading-relaxed text-body">
                                {x.text}
                            </p>
                        </div>
                        <ul className="grid content-start gap-3 sm:grid-cols-2">
                            {x.items.map((item) => (
                                <li key={item.logo}>
                                    <TechLogo {...item} />
                                </li>
                            ))}
                        </ul>
                    </section>
                ))}
            </Container>
            <CallToAction />
        </>
    );
}
