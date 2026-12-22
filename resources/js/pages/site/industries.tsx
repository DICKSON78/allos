import { Icon } from '@/components/icon';
import { Head } from '@inertiajs/react';
import {
    CallToAction,
    Container,
    PageHero,
} from '@/components/site/ui';
import { industries } from '@/data/site';

export default function Industries() {
    return (
        <>
            <Head title="Industries" />
            <PageHero
                eyebrow="Industries"
                title="Built for the way your organization works"
                text="We combine technical depth with a genuine understanding of how organizations operate, across the public sector, business and development."
            />
            <Container className="grid gap-5 pt-8 md:grid-cols-2 lg:grid-cols-3">
                {industries.map((i) => (
                    <section
                        key={i.id}
                        id={i.id}
                        className="scroll-mt-24 rounded-3xl border border-[#e2e8f0] bg-linear-to-b from-[#f7faff] to-white p-8 target:border-cyan-brand"
                    >
                        <span className="grid size-14 place-items-center rounded-2xl bg-ice text-2xl text-cyan-brand">
                            <Icon name={i.icon} />
                        </span>
                        <h2 className="mt-6 text-xl font-bold">{i.title}</h2>
                        <p className="mt-2 leading-relaxed text-body">
                            {i.text}
                        </p>
                    </section>
                ))}
            </Container>
            <CallToAction />
        </>
    );
}
