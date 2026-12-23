import { Donut } from '@/components/donut';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import { cn } from '@/lib/utils';

const work = [
    { name: 'Finance', value: 38, color: '#2c3892' },
    { name: 'Projects', value: 27, color: '#109fe3' },
    { name: 'People', value: 20, color: '#8fd0f2' },
    { name: 'Assets', value: 15, color: '#d3e4f5' },
];

const menu: [IconName, string][] = [
    ['SquaresFour', 'Overview'],
    ['Wallet', 'Finance'],
    ['Kanban', 'Projects'],
    ['Users', 'People'],
    ['Archive', 'Assets'],
];

const months = [
    [46, 30],
    [58, 38],
    [52, 44],
    [74, 50],
    [68, 58],
    [92, 66],
];

const requests: [string, string, string][] = [
    ['Purchase request', 'Procurement', 'Approved'],
    ['Leave request', 'People', 'In review'],
];

/** Illustration only, so it is hidden from assistive technology. */
export function HeroConsole() {
    return (
        <div
            aria-hidden="true"
            className="relative mx-auto h-[540px] w-[580px] shrink-0 origin-top-left"
        >
            <Donut
                parts={[
                    { name: 'a', value: 46, color: '#2c3892' },
                    { name: 'b', value: 30, color: '#109fe3' },
                    { name: 'c', value: 24, color: '#c3e3f7' },
                ]}
                thickness={13}
                className="absolute! top-0 right-0 w-[520px] [&>svg]:animate-[turning_40s_linear_infinite]"
            />

            <div className="absolute top-[92px] left-0 flex h-[346px] w-[510px] overflow-hidden rounded-2xl bg-white text-ink shadow-[0_28px_60px_-16px_#0b114766]">
                <div className="flex w-[112px] flex-col gap-1 bg-navy p-3 text-[11px] text-white/60">
                    <p className="mb-3 flex items-center gap-1.5 px-1 pt-1 text-xs font-bold text-white">
                        <Icon
                            name="Infinity"
                            size={20}
                            weight="bold"
                            className="text-cyan-brand"
                        />
                        Allos
                    </p>
                    {menu.map(([icon, name], i) => (
                        <p
                            key={name}
                            className={cn(
                                'flex items-center gap-2 rounded-lg px-2 py-[7px]',
                                i === 0 && 'bg-white/10 font-medium text-white',
                            )}
                        >
                            <Icon name={icon} size={14} /> {name}
                        </p>
                    ))}
                    <p className="mt-auto flex items-center gap-1.5 px-2 pb-1 text-[10px]">
                        <span className="size-1.5 animate-pulse rounded-full bg-cyan-brand" />
                        Live
                    </p>
                </div>

                <div className="flex-1 bg-mist p-3.5">
                    <div className="flex items-center justify-between">
                        <p className="text-sm font-bold">Operations overview</p>
                        <span className="grid size-6 place-items-center rounded-md bg-white text-xs text-brand">
                            <Icon name="Bell" />
                        </span>
                    </div>

                    <div className="mt-3 grid grid-cols-[1.18fr_1fr] gap-2.5">
                        <div className="rounded-xl bg-white p-3">
                            <p className="text-[11px] font-semibold">
                                Work by department
                            </p>
                            <div className="mt-2.5 flex items-center gap-3">
                                <Donut
                                    parts={work}
                                    thickness={17}
                                    className="w-[98px] [&>svg]:sweeping"
                                >
                                    <Icon
                                        name="Stack"
                                        size={22}
                                        className="text-brand"
                                    />
                                </Donut>
                                <ul className="space-y-1.5 text-[10px] text-body">
                                    {work.map((w) => (
                                        <li
                                            key={w.name}
                                            className="flex items-center gap-1.5"
                                        >
                                            <span
                                                className="size-2 rounded-[3px]"
                                                style={{ background: w.color }}
                                            />
                                            {w.name}
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        </div>
                        <div className="flex flex-col rounded-xl bg-white p-3">
                            <p className="text-[11px] font-semibold">
                                Plan and actual
                            </p>
                            <div className="mt-3 mr-9 flex flex-1 items-end justify-between border-b border-[#dfe6f0]">
                                {months.map(([plan, actual], i) => (
                                    <span
                                        key={i}
                                        className="flex h-full items-end gap-0.5"
                                    >
                                        <span
                                            className="growing w-1.5 rounded-t-[3px] bg-[#c3e3f7]"
                                            style={{ height: `${plan}%`, animationDelay: `${i * 0.12}s` }}
                                        />
                                        <span
                                            className="growing w-1.5 rounded-t-[3px] bg-brand"
                                            style={{ height: `${actual}%`, animationDelay: `${i * 0.12 + 0.25}s` }}
                                        />
                                    </span>
                                ))}
                            </div>
                        </div>
                    </div>

                    <div className="mt-2.5 rounded-xl bg-white p-3">
                        <p className="text-[11px] font-semibold">
                            Latest requests
                        </p>
                        {requests.map(([name, team, state], i) => (
                            <div
                                key={name}
                                className="mt-2 flex items-center gap-2 border-t border-[#eef2f8] pt-2 text-[10.5px]"
                            >
                                <span className="grid size-6 place-items-center rounded-md bg-ice text-cyan-brand">
                                    <Icon
                                        name={
                                            i ? 'CalendarCheck' : 'ShoppingCart'
                                        }
                                        size={13}
                                    />
                                </span>
                                <span>
                                    <span className="block font-medium">
                                        {name}
                                    </span>
                                    <span className="text-[9.5px] text-body">
                                        {team}
                                    </span>
                                </span>
                                <span
                                    className={cn(
                                        'mr-14 ml-auto rounded-full px-2 py-0.5 text-[9.5px] font-semibold',
                                        i
                                            ? 'bg-ice text-brand'
                                            : 'bg-brand text-white',
                                    )}
                                >
                                    {state}
                                </span>
                            </div>
                        ))}
                    </div>
                </div>
            </div>

            <div className="absolute -right-7 bottom-0 h-[318px] w-[158px] rounded-[28px] bg-navy p-[7px] shadow-[0_28px_50px_-14px_#0b114799]">
                <div className="flex h-full flex-col rounded-[22px] bg-white px-3 pt-2.5 pb-2 text-ink">
                    <span className="mx-auto h-1 w-9 rounded-full bg-navy/80" />
                    <p className="mt-3 text-[13px] font-bold">My day</p>
                    <Donut
                        parts={[
                            { name: 'Done', value: 72, color: '#109fe3' },
                            { name: 'Left', value: 28, color: '#e1eef9' },
                        ]}
                        thickness={12}
                        className="mx-auto mt-2 w-[92px] [&>svg]:sweeping [&>svg]:[animation-delay:0.8s]"
                    >
                        <Icon
                            name="CheckCircle"
                            size={26}
                            className="mx-auto text-brand"
                        />
                        <span className="text-[9.5px] font-medium">
                            On track
                        </span>
                    </Donut>
                    <ul className="mt-3 space-y-1.5 text-[10px]">
                        {['Site visit', 'Approve invoice', 'Team meeting'].map(
                            (x, i) => (
                                <li
                                    key={x}
                                    className="flex items-center gap-1.5 rounded-lg bg-mist px-2 py-1.5"
                                >
                                    <span
                                        className={cn(
                                            'grid size-3.5 place-items-center rounded-full border text-[8px]',
                                            i < 2
                                                ? 'border-cyan-brand bg-cyan-brand text-white'
                                                : 'border-[#b9c7da]',
                                        )}
                                    >
                                        {i < 2 && <Icon name="Check" />}
                                    </span>
                                    {x}
                                </li>
                            ),
                        )}
                    </ul>
                    <p className="mt-auto flex justify-around border-t border-[#eef2f8] pt-2 text-[15px] text-[#a9b8cc]">
                        <Icon name="SquaresFour" className="text-brand" />
                        <Icon name="ChatsCircle" />
                        <Icon name="Bell" />
                        <Icon name="Users" />
                    </p>
                </div>
            </div>

            <div className="absolute bottom-[34px] left-9 flex items-center gap-3 rounded-2xl bg-brand py-3 pr-5 pl-3 text-white shadow-[0_18px_36px_-12px_#0b114780]">
                <span className="grid size-10 place-items-center rounded-xl bg-white/15 text-xl">
                    <Icon name="ShieldCheck" />
                </span>
                <span>
                    <span className="block text-xs font-semibold">
                        Data protected
                    </span>
                    <span className="text-[11px] text-white/75">
                        Encrypted and backed up
                    </span>
                </span>
            </div>
        </div>
    );
}
