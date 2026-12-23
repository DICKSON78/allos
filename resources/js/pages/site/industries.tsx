import { Head } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { CallToAction, PageHero } from '@/components/site/page-parts';
import { Container } from '@/components/site/ui';
import { industries } from '@/data/site';

export default function Industries() {
    return (
        <>
            <Head title="Industries" />
            <PageHero
                shape="mountain"
                title="Built for the way your organization works"
                text="We combine technical depth with a genuine understanding of how organizations operate, across the public sector, business and development."
            />
            <Container className="pt-16 lg:pt-24">
                <ul className="grid border-t border-[#dfe6f0] md:grid-cols-2 md:gap-x-16">
                    {industries.map((x) => (
                        <li
                            key={x.id}
                            id={x.id}
                            className="flex scroll-mt-24 gap-6 border-b border-[#dfe6f0] py-9 target:border-cyan-brand"
                        >
                            <Icon
                                name={x.icon}
                                size={40}
                                className="text-cyan-brand"
                            />
                            <div>
                                <h2 className="text-2xl font-semibold text-brand">
                                    {x.title}
                                </h2>
                                <p className="mt-2 text-lg leading-relaxed text-body">
                                    {x.text}
                                </p>
                            </div>
                        </li>
                    ))}
                </ul>
            </Container>
            <CallToAction />
        </>
    );
}
