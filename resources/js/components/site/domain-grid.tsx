import { Link } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { industries } from '@/data/site';

/** Cards inside a white frame on a pale panel. On the Industries page each card also explains the work. */
export function DomainGrid({ detailed }: { detailed?: boolean }) {
    return (
        <ul className="grid gap-4 rounded-2xl bg-ice p-4 sm:grid-cols-2 lg:grid-cols-4">
            {industries.map((x) => {
                const face = (
                    <>
                        <Icon
                            name={x.icon}
                            size={76}
                            className="text-[#525a66] transition group-hover:text-brand"
                        />
                        <span className="mt-4 text-xl font-medium text-brand">
                            {x.title}
                        </span>
                    </>
                );
                const box =
                    'group flex h-full min-h-[232px] flex-col items-center justify-center rounded-2xl border border-[#e2e8f0] bg-[#eff4fb] p-6 text-center';

                return (
                    <li
                        key={x.id}
                        id={detailed ? x.id : undefined}
                        className="scroll-mt-24 rounded-[20px] bg-white p-1.5 shadow-sm target:ring-2 target:ring-cyan-brand"
                    >
                        {detailed ? (
                            <div className={box}>
                                {face}
                                <p className="mt-2 text-[15px] leading-relaxed text-body">
                                    {x.text}
                                </p>
                            </div>
                        ) : (
                            <Link
                                href={`/industries#${x.id}`}
                                className={box}
                            >
                                {face}
                            </Link>
                        )}
                    </li>
                );
            })}
        </ul>
    );
}
