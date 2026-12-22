import type { ReactNode } from 'react';

const [blue, cyan, sky, pale] = ['#2c3892', '#109fe3', '#8fd0f2', '#e3f0fb'];

/** One small drawing per step, in the order of `steps`. */
const scenes: ReactNode[] = [
    // Discovery: notes from the first talks, with a lens over the findings
    <>
        <path
            d="M12 12h40a5 5 0 0 1 5 5v18a5 5 0 0 1-5 5H27l-8 8v-8h-7a5 5 0 0 1-5-5V17a5 5 0 0 1 5-5Z"
            fill={pale}
        />
        <path
            d="M16 21h30M16 30h19"
            stroke={sky}
            strokeWidth="4"
            strokeLinecap="round"
        />
        <rect
            x="74"
            y="10"
            width="34"
            height="30"
            rx="4"
            fill={sky}
            transform="rotate(7 91 25)"
        />
        <path
            d="M82 21l18 2M81 29l12 1.5"
            stroke="#fff"
            strokeWidth="3.5"
            strokeLinecap="round"
        />
        <path
            d="M83 69l14 14"
            stroke={blue}
            strokeWidth="9"
            strokeLinecap="round"
        />
        <circle
            cx="66"
            cy="52"
            r="25"
            fill="#fff"
            stroke={blue}
            strokeWidth="5"
        />
        <g strokeWidth="8" transform="rotate(-90 66 52)">
            <circle
                cx="66"
                cy="52"
                r="12"
                pathLength={100}
                stroke={cyan}
                strokeDasharray="60 100"
            />
            <circle
                cx="66"
                cy="52"
                r="12"
                pathLength={100}
                stroke={sky}
                strokeDasharray="32 100"
                strokeDashoffset="-64"
            />
        </g>
    </>,
    // Planning: a timeline with milestones and today's line
    <>
        <rect x="8" y="9" width="104" height="72" rx="8" fill={pale} />
        <path d="M8 27V17a8 8 0 0 1 8-8h88a8 8 0 0 1 8 8v10Z" fill={blue} />
        <path
            d="M32 5v10M60 5v10M88 5v10"
            stroke={sky}
            strokeWidth="4"
            strokeLinecap="round"
        />
        <path d="M34 27v54M60 27v54M86 27v54" stroke="#fff" strokeWidth="2" />
        <g strokeWidth="8" strokeLinecap="round">
            <path d="M20 39h26" stroke={cyan} />
            <path d="M42 53h28" stroke={blue} />
            <path d="M66 67h18" stroke={sky} />
        </g>
        <path d="M98 59l8 8-8 8-8-8Z" fill={blue} />
        <path d="M76 27v54" stroke={cyan} strokeWidth="2" />
        <circle cx="76" cy="30" r="4" fill={cyan} />
    </>,
    // Design: a selected frame, colours and a pointer
    <>
        <rect
            x="14"
            y="12"
            width="76"
            height="60"
            fill="#fff"
            stroke={cyan}
            strokeWidth="2"
        />
        <rect x="21" y="19" width="62" height="16" rx="3" fill={blue} />
        <rect x="21" y="41" width="28" height="24" rx="3" fill={sky} />
        <path
            d="M57 45h26M57 54h26M57 62h15"
            stroke={pale}
            strokeWidth="5"
            strokeLinecap="round"
        />
        <g fill="#fff" stroke={cyan} strokeWidth="2">
            <path d="M10 8h8v8h-8ZM86 8h8v8h-8ZM10 68h8v8h-8ZM86 68h8v8h-8Z" />
        </g>
        <circle cx="106" cy="20" r="6" fill={blue} />
        <circle cx="106" cy="36" r="6" fill={cyan} />
        <circle cx="106" cy="52" r="6" fill={sky} />
        <path
            d="M70 49l29 11-12 5-5 12Z"
            fill={blue}
            stroke="#fff"
            strokeWidth="2.5"
            strokeLinejoin="round"
        />
    </>,
    // Development: an editor and a passed check
    <>
        <rect x="8" y="9" width="96" height="68" rx="8" fill="#0b1147" />
        <path d="M8 23V17a8 8 0 0 1 8-8h80a8 8 0 0 1 8 8v6Z" fill={blue} />
        <g fill={sky}>
            <circle cx="17" cy="16" r="2.5" />
            <circle cx="25" cy="16" r="2.5" />
            <circle cx="33" cy="16" r="2.5" />
        </g>
        <g strokeWidth="4.5" strokeLinecap="round">
            <path d="M19 34h14M28 45h12M28 56h22M19 67h10" stroke={cyan} />
            <path d="M42 34h28M50 45h30" stroke="#fff" />
            <path d="M60 56h16M38 67h16" stroke={sky} />
        </g>
        <circle
            cx="97"
            cy="67"
            r="15"
            fill={cyan}
            stroke="#fff"
            strokeWidth="3"
        />
        <path
            d="M90 67l5 5 9-10"
            stroke="#fff"
            strokeWidth="3.5"
            strokeLinecap="round"
            strokeLinejoin="round"
        />
    </>,
    // Launch and support: the live system, watched and going up
    <>
        <path d="M50 66h20l3 14H47Z" fill={sky} />
        <path
            d="M40 81h40"
            stroke={blue}
            strokeWidth="5"
            strokeLinecap="round"
        />
        <rect
            x="10"
            y="16"
            width="100"
            height="52"
            rx="7"
            fill="#fff"
            stroke={blue}
            strokeWidth="5"
        />
        <g strokeWidth="8" transform="rotate(-90 37 42)">
            <circle
                cx="37"
                cy="42"
                r="12"
                pathLength={100}
                stroke={blue}
                strokeDasharray="66 100"
            />
            <circle
                cx="37"
                cy="42"
                r="12"
                pathLength={100}
                stroke={sky}
                strokeDasharray="26 100"
                strokeDashoffset="-70"
            />
        </g>
        <path
            d="M60 56V46M68 56V41"
            stroke={sky}
            strokeWidth="5"
            strokeLinecap="round"
        />
        <path
            d="M91 57V30"
            stroke="#fff"
            strokeWidth="22"
            strokeLinecap="round"
        />
        <path
            d="M83 38c0-15 4-24 9-31 5 7 9 16 9 31v9H83Z"
            fill={cyan}
            stroke="#fff"
            strokeWidth="2"
        />
        <path
            d="M83 34l-8 10v8l8-5ZM101 34l8 10v8l-8-5Z"
            fill={blue}
            stroke="#fff"
            strokeWidth="1.5"
        />
        <circle cx="92" cy="27" r="4" fill="#fff" />
        <path
            d="M88 52v7M96 52v7M92 53v11"
            stroke={sky}
            strokeWidth="3"
            strokeLinecap="round"
        />
    </>,
];

export function StepScene({ step }: { step: number }) {
    return (
        <svg
            viewBox="0 0 120 90"
            fill="none"
            aria-hidden="true"
            className="w-full"
        >
            {scenes[step]}
        </svg>
    );
}
