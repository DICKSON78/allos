import { Head } from '@inertiajs/react';
import { ProjectShowcase } from '@/components/site/project-showcase';
import type { ProjectSummary } from '@/components/site/project-showcase';
import { CallToAction, PageHero } from '@/components/site/page-parts';
import { Container } from '@/components/site/ui';

export default function Projects({ projects }: { projects: ProjectSummary[] }) {
    return (
        <>
            <Head title="Our Projects" />
            <PageHero
                shape="screen"
                title="Systems we have built"
                text="Software and systems designed, built and supported by the Allos team."
            />
            <Container className="pt-16 lg:pt-24">
                {projects.length === 0 && (
                    <p className="text-lg text-body">
                        We are preparing our project stories. Please check back
                        soon.
                    </p>
                )}
                <ProjectShowcase projects={projects} />
            </Container>
            <CallToAction />
        </>
    );
}
