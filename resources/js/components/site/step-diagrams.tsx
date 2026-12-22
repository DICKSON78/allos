import type { ReactNode } from 'react';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';

type PillProps = {
    x: number;
    y: number;
    w: number;
    icon: IconName;
    children: string;
    dark?: boolean;
};

/** x and y are the centre. */
function Pill({ x, y, w, icon, children, dark }: PillProps) {
    return (
        <g
            transform={`translate(${x - w / 2} ${y - 15})`}
            className={dark ? 'text-white' : 'text-cyan-brand'}
        >
            <rect
                width={w}
                height="30"
                rx="15"
                fill={dark ? '#0b1147' : '#fff'}
                stroke={dark ? '#0b1147' : '#dbe5f3'}
            />
            <g transform="translate(10 7)">
                <Icon name={icon} size={16} />
            </g>
            <text x="32" y="19.5" fontSize="12.5" fill={dark ? '#fff' : '#475569'}>
                {children}
            </text>
        </g>
    );
}

function Node({
    x,
    y,
    r = 20,
    icon,
}: {
    x: number;
    y: number;
    r?: number;
    icon: IconName;
}) {
    return (
        <g className="text-brand">
            <circle cx={x} cy={y} r={r} fill="#f2f8ff" stroke="#dbe5f3" />
            <g transform={`translate(${x - r / 2} ${y - r / 2})`}>
                <Icon name={icon} size={r} />
            </g>
        </g>
    );
}

function Lines({ d }: { d: string }) {
    return (
        <path
            d={d}
            fill="none"
            stroke="#109fe3"
            strokeOpacity=".55"
            strokeWidth="1.6"
        />
    );
}

const diagrams: ReactNode[] = [
    <>
        <Lines d="M70 45C75 115 195 75 200 140M200 45v95M330 45C325 115 205 75 200 140M200 160v35" />
        <Pill x={68} y={30} w={118} icon="ChatCircleText">
            Interviews
        </Pill>
        <Pill x={200} y={30} w={96} icon="Target">
            Goals
        </Pill>
        <Pill x={332} y={30} w={118} icon="Database">
            Your data
        </Pill>
        <Pill x={200} y={150} w={108} icon="Laptop" dark>
            Project
        </Pill>
        <rect
            x="25"
            y="195"
            width="350"
            height="90"
            rx="16"
            fill="#f7faff"
            stroke="#dbe5f3"
        />
        <Pill x={200} y={219} w={132} icon="UserCircle">
            Your experts
        </Pill>
        <Pill x={110} y={259} w={130} icon="UserCircle">
            Our analysts
        </Pill>
        <Pill x={290} y={259} w={140} icon="UserCircle">
            Our engineers
        </Pill>
    </>,
    <>
        {[60, 90, 118].map((r) => (
            <circle
                key={r}
                cx="200"
                cy="132"
                r={r}
                fill="none"
                stroke="#dbe5f3"
            />
        ))}
        <Lines d="M42 40h30c45 0 30 92 128 92M42 132h316M42 224h30c45 0 30-92 128-92M358 40h-30c-45 0-30 92-128 92M358 224h-30c-45 0-30-92-128-92M200 132v135" />
        {[40, 132, 224].flatMap((y) => [
            <Node key={`l${y}`} x={28} y={y} icon="User" />,
            <Node key={`r${y}`} x={372} y={y} icon="User" />,
        ])}
        <circle cx="200" cy="132" r="38" fill="#2c3892" />
        <text
            x="200"
            y="138"
            textAnchor="middle"
            fontSize="18"
            fontWeight="500"
            fill="#fff"
        >
            Plan
        </text>
        <Pill x={150} y={58} w={102} icon="CalendarBlank">
            Timeline
        </Pill>
        <Pill x={272} y={84} w={88} icon="Target">
            Scope
        </Pill>
        <Pill x={112} y={164} w={90} icon="Users">
            Team
        </Pill>
        <Pill x={290} y={180} w={86} icon="Warning">
            Risks
        </Pill>
        <Pill x={200} y={274} w={122} icon="Flag" dark>
            Milestones
        </Pill>
    </>,
    <>
        <Lines d="M200 208v42M75 150h30M295 110h30M295 180h30" />
        <rect
            x="100"
            y="22"
            width="200"
            height="186"
            rx="14"
            fill="#fff"
            stroke="#cfdcec"
        />
        <path d="M100 48h200" stroke="#dbe5f3" />
        {[114, 126, 138].map((x) => (
            <circle key={x} cx={x} cy="35" r="3.5" fill="#cbd5e1" />
        ))}
        <rect x="114" y="62" width="46" height="132" rx="8" fill="#f2f8ff" />
        <rect x="172" y="62" width="114" height="40" rx="8" fill="#2c3892" />
        <rect x="172" y="112" width="52" height="42" rx="8" fill="#e9f1fb" />
        <rect x="234" y="112" width="52" height="42" rx="8" fill="#e9f1fb" />
        <rect x="172" y="164" width="80" height="8" rx="4" fill="#dbe5f3" />
        <rect x="172" y="180" width="56" height="8" rx="4" fill="#dbe5f3" />
        <Pill x={52} y={150} w={92} icon="PenNib">
            Design
        </Pill>
        <Pill x={346} y={110} w={90} icon="Eye">
            Try it
        </Pill>
        <Pill x={343} y={180} w={106} icon="ChatCircleText">
            Feedback
        </Pill>
        <Pill x={200} y={264} w={176} icon="CheckCircle" dark>
            Approved prototype
        </Pill>
    </>,
    <>
        <Lines d="M55 72C60 125 195 90 200 125M200 72v53M345 72C340 125 205 90 200 125M200 150v30M75 230h85M240 230h85" />
        {[55, 200, 345].map((x, i) => (
            <g key={x}>
                <Node x={x} y={28} icon="User" />
                <Pill x={x} y={66} w={106} icon="Code">
                    {['Interface', 'Services', 'Data'][i]}
                </Pill>
            </g>
        ))}
        <Pill x={200} y={138} w={124} icon="Eye">
            Code review
        </Pill>
        <rect
            x="150"
            y="178"
            width="100"
            height="106"
            rx="12"
            fill="#e9f1fb"
            stroke="#b9d3ee"
        />
        <text x="200" y="200" textAnchor="middle" fontSize="12.5" fill="#17233f">
            Every change
        </text>
        <rect x="161" y="212" width="78" height="26" rx="13" fill="#2c3892" />
        <text x="200" y="229" textAnchor="middle" fontSize="12" fill="#fff">
            Test
        </text>
        <rect x="161" y="246" width="78" height="26" rx="13" fill="#0f7a55" />
        <text x="200" y="263" textAnchor="middle" fontSize="12" fill="#fff">
            Release
        </text>
        <Node x={55} y={230} r={24} icon="Database" />
        <Node x={345} y={230} r={24} icon="Stack" />
        <text x="55" y="274" textAnchor="middle" fontSize="12.5" fill="#475569">
            Staging
        </text>
        <text x="345" y="274" textAnchor="middle" fontSize="12.5" fill="#475569">
            Live
        </text>
    </>,
    <>
        {[62, 92, 120].map((r) => (
            <circle
                key={r}
                cx="200"
                cy="140"
                r={r}
                fill="none"
                stroke="#dbe5f3"
            />
        ))}
        <Lines d="M200 140 80 62M200 140 320 62M200 140 80 218M200 140l120 78M200 140v125" />
        <circle cx="200" cy="140" r="38" fill="#2c3892" />
        <g transform="translate(182 122)" className="text-white">
            <Icon name="RocketLaunch" size={36} />
        </g>
        <Pill x={80} y={58} w={110} icon="GraduationCap">
            Training
        </Pill>
        <Pill x={320} y={58} w={118} icon="Gauge">
            Monitoring
        </Pill>
        <Pill x={80} y={222} w={106} icon="ArrowClockwise">
            Updates
        </Pill>
        <Pill x={320} y={222} w={118} icon="ShieldCheck">
            Protection
        </Pill>
        <Pill x={200} y={274} w={106} icon="Headset" dark>
            Support
        </Pill>
    </>,
];

export function StepDiagram({ step }: { step: number }) {
    return (
        <svg viewBox="0 0 400 292" aria-hidden="true" className="w-full">
            {diagrams[step]}
        </svg>
    );
}
