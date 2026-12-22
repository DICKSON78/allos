import { Icon } from '@/components/icon';
import { StepDiagram } from '@/components/site/step-diagrams';
import { Container, SectionTitle } from '@/components/site/ui';
import { steps } from '@/data/site';

/** On large screens every step holds its place while the next one slides over it. */
export function Process() {
    return (
        <section className="bg-white pt-20 lg:pt-28">
            <Container>
                <SectionTitle eyebrow="Our process">
                    How we work with you, <br />
                    from first talk to daily use
                </SectionTitle>
                <ol className="mt-10">
                    {steps.map((step, i) => (
                        <li
                            key={step.title}
                            className="bg-white pb-6 lg:grid lg:grid-cols-[128px_1fr] lg:gap-14 lg:pb-3 lg:tall:sticky lg:tall:top-[84px]"
                        >
                            <div className="relative mb-5 flex justify-center lg:mb-0">
                                {i < steps.length - 1 && (
                                    <span className="absolute top-32 -bottom-3 hidden border-l-4 border-dashed border-[#dfe6f0] lg:block" />
                                )}
                                <span className="relative grid size-24 place-items-center rounded-full border border-[#dbe5f3] bg-white text-brand lg:size-32">
                                    <span className="step-icon absolute text-cyan-brand">
                                        <Icon name={step.icon} size={56} />
                                    </span>
                                    <span className="step-number text-center leading-none">
                                        <span className="block text-sm font-medium">
                                            STEP
                                        </span>
                                        <span className="mt-1 block text-4xl font-semibold">
                                            {String(i + 1).padStart(2, '0')}
                                        </span>
                                    </span>
                                </span>
                            </div>
                            <div className="rounded-3xl border border-[#eef2f8] bg-white p-2 lg:p-3">
                                <div className="grid h-full gap-8 rounded-2xl border border-[#e2e8f0] bg-ice p-5 sm:p-8 lg:min-h-[590px] lg:grid-cols-[1fr_440px] lg:p-4 lg:pl-10">
                                    <div className="lg:py-6">
                                        <h3 className="text-[28px] font-medium text-brand sm:text-3xl">
                                            {step.title}
                                        </h3>
                                        <p className="mt-3 max-w-[600px] leading-relaxed text-body">
                                            {step.text}
                                        </p>
                                        <h4 className="mt-6 text-xl font-medium">
                                            What happens
                                        </h4>
                                        <ul className="mt-4 space-y-7">
                                            {step.points.map((point) => (
                                                <li
                                                    key={point.title}
                                                    className="flex gap-4"
                                                >
                                                    <Icon
                                                        name="Checks"
                                                        size={28}
                                                        className="text-cyan-brand"
                                                    />
                                                    <div>
                                                        <p className="font-medium">
                                                            {point.title}
                                                        </p>
                                                        <p className="mt-0.5 max-w-[540px] leading-normal text-body">
                                                            {point.text}
                                                        </p>
                                                    </div>
                                                </li>
                                            ))}
                                        </ul>
                                    </div>
                                    <div className="self-start rounded-2xl bg-white p-5 shadow-sm sm:p-6">
                                        <StepDiagram step={i} />
                                        <h4 className="mt-4 text-xl font-medium">
                                            What you receive
                                        </h4>
                                        <p className="mt-1 text-[17px] leading-relaxed text-body">
                                            {step.result}
                                        </p>
                                        <ul className="mt-4 flex flex-wrap gap-2">
                                            {step.outputs.map((x) => (
                                                <li
                                                    key={x}
                                                    className="rounded-full border border-[#dbe5f3] bg-[#e9f1fb] px-4 py-1.5 text-[15px]"
                                                >
                                                    {x}
                                                </li>
                                            ))}
                                        </ul>
                                    </div>
                                </div>
                            </div>
                        </li>
                    ))}
                </ol>
            </Container>
        </section>
    );
}
