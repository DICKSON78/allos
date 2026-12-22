import { Head } from '@inertiajs/react';
import { ProjectCards } from '@/components/site/project-cards';
import type { ProjectSummary } from '@/components/site/project-cards';
import { CallToAction, Container, PageHero } from '@/components/site/ui';

export default function Projects({ projects }: { projects: ProjectSummary[] }) {
    return (
        <>
            <Head title="Our Projects" />
            <PageHero
                eyebrow="Our projects"
                title="Work we have delivered"
                text="Software and systems designed, built and supported by the Allos team."
            />
            <Container className="pt-4">
                {projects.length === 0 && (
                    <p className="text-lg text-body">
                        We are preparing our project stories. Please check back
                        soon.
                    </p>
                )}
                <ProjectCards projects={projects} />
            </Container>
            <CallToAction />
        </>
    );
}
