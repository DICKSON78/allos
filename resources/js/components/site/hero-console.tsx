import { Icon } from '@/components/icon';
import { cn } from '@/lib/utils';

/** Illustration only, so it is hidden from assistive technology. */
export function HeroConsole() {
    return (
        <div
            aria-hidden="true"
            className="relative mx-auto h-[540px] w-[580px] shrink-0 origin-top-left"
        >
            <div className="absolute top-8 left-8 h-[492px] w-[516px] overflow-hidden rounded-[2rem] bg-linear-to-br from-brand to-cyan-brand shadow-[0_40px_60px_-20px_#2c389255]">
                <svg
                    viewBox="0 0 516 492"
                    fill="none"
                    stroke="#fff"
                    className="size-full opacity-25"
                >
                    <path d="M52 40 210 104M168 312l-14 62 142 52 194-64M306 330l-10 96M154 374 20 420" />
                    <circle cx="154" cy="374" r="5" fill="#fff" />
                    <circle cx="296" cy="426" r="4" fill="#fff" />
                </svg>
            </div>

            <div className="absolute top-22 left-0 h-[282px] w-[524px] overflow-hidden rounded-2xl bg-white shadow-[0_24px_50px_-12px_#0b114740]">
                <div className="flex h-10 items-center gap-2 border-b border-[#eef2f8] bg-mist px-4 text-xs text-body">
                    {[0, 1, 2].map((i) => (
                        <span
                            key={i}
                            className="size-2.5 rounded-full bg-[#cbd5e1]"
                        />
                    ))}
                    <span className="ml-3 font-medium">operations-console</span>
                    <span className="ml-auto flex items-center gap-1.5 font-semibold text-cyan-brand">
                        <span className="size-1.5 animate-pulse rounded-full bg-cyan-brand" />
                        Live
                    </span>
                </div>
                <div className="flex h-[242px]">
                    <div className="flex w-12 flex-col items-center gap-[21px] border-r border-[#eef2f8] pt-5 text-[15px] text-[#cbd5e1]">
                        <Icon name="Gauge" className="text-brand" />
                        <Icon name="Stack" />
                        <Icon name="Database" />
                        <Icon name="ShieldCheck" />
                        <Icon name="GearSix" />
                    </div>
                    <div className="flex-1 p-4">
                        <div className="grid grid-cols-3 gap-2.5">
                            {[
                                ['Active modules', 'Finance'],
                                ['Integrations', 'Synced'],
                                ['Security', 'Protected'],
                            ].map(([label, value], i) => (
                                <div
                                    key={label}
                                    className={cn(
                                        'rounded-xl px-3 py-2.5',
                                        i === 2
                                            ? 'bg-linear-to-br from-brand to-cyan-brand text-white'
                                            : 'bg-ice text-brand',
                                    )}
                                >
                                    <p
                                        className={cn(
                                            'text-[10.5px]',
                                            i < 2 && 'text-body',
                                        )}
                                    >
                                        {label}
                                    </p>
                                    <p className="mt-1 font-display text-lg leading-6 font-bold">
                                        {value}
                                    </p>
                                </div>
                            ))}
                        </div>
                        <div className="mt-3 rounded-xl border border-[#eef2f8] p-3">
                            <div className="flex justify-between text-[11px]">
                                <span className="font-semibold text-ink">
                                    System throughput
                                </span>
                                <span className="text-[#94a3b8]">
                                    Last 30 days
                                </span>
                            </div>
                            <svg
                                viewBox="0 0 416 72"
                                fill="none"
                                className="mt-2 w-full"
                            >
                                <defs>
                                    <linearGradient
                                        id="area"
                                        x1="0"
                                        y1="0"
                                        x2="0"
                                        y2="1"
                                    >
                                        <stop
                                            stopColor="#109fe3"
                                            stopOpacity=".35"
                                        />
                                        <stop
                                            offset="1"
                                            stopColor="#109fe3"
                                            stopOpacity="0"
                                        />
                                    </linearGradient>
                                </defs>
                                <path
                                    d="M0 56c40-6 60-2 90-12 40-14 60-22 110-18 40 6 60-8 100-14 50 8 70-14 116-10v70H0Z"
                                    fill="url(#area)"
                                />
                                <path
                                    d="M0 56c40-6 60-2 90-12 40-14 60-22 110-18 40 6 60-8 100-14 50 8 70-14 116-10"
                                    stroke="#109fe3"
                                    strokeWidth="2.5"
                                />
                                <path
                                    d="M0 64c40-4 70 0 110-8 40-10 70-10 130-14 60-8 100-4 176-16"
                                    stroke="#2c3892"
                                    strokeOpacity=".6"
                                    strokeWidth="2"
                                    strokeDasharray="6 5"
                                />
                            </svg>
                        </div>
                    </div>
                </div>
            </div>

            <div className="absolute top-0 right-0 w-56 rounded-2xl bg-white p-4 shadow-[0_16px_36px_-10px_#0b114733]">
                <div className="flex items-center gap-3">
                    <span className="grid size-10 place-items-center rounded-xl bg-ice text-brand">
                        <Icon name="ShieldCheck" />
                    </span>
                    <div>
                        <p className="text-xs font-semibold text-ink">
                            Data Protection
                        </p>
                        <p className="text-[11px] text-body">
                            Encryption enabled
                        </p>
                    </div>
                </div>
                <div className="mt-3 h-1.5 rounded-full bg-ice">
                    <div className="h-full w-[86%] rounded-full bg-linear-to-r from-brand to-cyan-brand" />
                </div>
            </div>

            <div className="absolute bottom-3 left-0 w-64 rounded-2xl bg-white p-4 shadow-[0_16px_36px_-10px_#0b114733]">
                <p className="flex items-center gap-2 text-xs font-semibold">
                    <Icon name="Plugs" className="text-cyan-brand" /> API Gateway
                </p>
                <div className="mt-3 flex items-center gap-1.5 text-[10px] font-bold text-brand">
                    <span className="rounded-md bg-ice px-2 py-1.5">ERP</span>
                    <span className="flex-1 border-t-2 border-dashed border-cyan-brand/50" />
                    <span className="grid size-8 place-items-center rounded-lg bg-linear-to-br from-brand to-cyan-brand text-white">
                        <Icon name="Infinity" className="text-xs" />
                    </span>
                    <span className="flex-1 border-t-2 border-dashed border-cyan-brand/50" />
                    <span className="rounded-md bg-ice px-2 py-1.5">CRM</span>
                </div>
            </div>

            <div className="absolute right-4 bottom-0 flex items-center gap-3 rounded-2xl bg-navy py-3 pr-5 pl-3 text-white shadow-[0_16px_36px_-10px_#0b114780]">
                <span className="grid size-9 place-items-center rounded-lg bg-white/10 text-cyan-brand">
                    <Icon name="Cloud" />
                </span>
                <div>
                    <p className="text-xs font-semibold">Cloud Deployment</p>
                    <p className="flex items-center gap-1.5 text-[11px] text-white/60">
                        <span className="size-1.5 rounded-full bg-cyan-brand" />
                        Running smoothly
                    </p>
                </div>
            </div>
        </div>
    );
}
