import { Icon } from '@/components/icon';
import type { ShapeName } from '@/components/site/stage/shapes';
import { Stage } from '@/components/site/stage/stage';
import { ButtonLink } from '@/components/site/ui';
import { Words } from '@/components/site/words';
import { useCompany } from '@/hooks/use-company';
import { cn } from '@/lib/utils';

export function PageHero({ title, text, shape = 'loop', short }: { title: string; text: string; shape?: ShapeName; short?: boolean }) {
    return (
        <Stage shape={shape} className="-mt-[77px]">
            <div className={cn('scene-words flex max-w-[500px] flex-col justify-end pt-[calc(77px+36svh+0.75rem)] pb-14 lg:justify-center lg:pt-32 lg:pb-16', short ? 'lg:min-h-[min(62svh,600px)]' : 'lg:min-h-[min(82svh,820px)]')}>
                <h1 className="text-[2.6rem] leading-[1.05] font-bold tracking-tight text-balance text-brand sm:text-[3.4rem]"><Words accent={2}>{title}</Words></h1>
                <p className="mt-6 max-w-md text-lg leading-relaxed text-body">{text}</p>
            </div>
        </Stage>
    );
}

/** Flush: it follows a section that has its own colour, so no white strip between them. */
export function CallToAction({ flush }: { flush?: boolean }) {
    const { email } = useCompany();

    return (
        <Stage shape="stairs" className={flush ? undefined : 'mt-20 lg:mt-28'}>
            <div className="flex max-w-[500px] flex-col justify-end pt-[calc(77px+36svh+0.75rem)] pb-16 lg:pt-24 lg:min-h-[min(84svh,800px)] lg:justify-center">
                <h2 className="text-4xl font-bold tracking-tight text-balance text-brand sm:text-[3.4rem] sm:leading-[1.05]"><Words accent={2}>Let’s Build Something That Matters.</Words></h2>
                <p className="mt-6 max-w-md text-lg leading-relaxed text-body">Share your vision or operational challenge — our engineers will help you shape the right technology solution.</p>
                <div className="mt-8 flex flex-wrap gap-3">
                    <ButtonLink href="/contact" variant="cyan">
                        Start a Project <Icon name="ArrowRight" />
                    </ButtonLink>
                    <ButtonLink href={`mailto:${email}`}>
                        <Icon name="EnvelopeSimple" /> {email}
                    </ButtonLink>
                </div>
            </div>
        </Stage>
    );
}
