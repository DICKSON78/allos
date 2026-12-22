const sources = [
    { name: 'Finance', value: 40, color: '#2c3892' },
    { name: 'Sales', value: 34, color: '#109fe3' },
    { name: 'Records', value: 26, color: '#8fd0f2' },
];

/** Separate sources flowing into one donut and out again as a report. Illustration only. */
export function DataFlow() {
    return (
        <svg
            viewBox="0 0 440 170"
            fill="none"
            aria-hidden="true"
            className="mt-6 w-full rounded-2xl bg-white"
        >
            {sources.map((s, i) => {
                const y = 35 + i * 50;

                return (
                    <g key={s.name}>
                        <path
                            d={`M88 ${y}C140 ${y} 132 85 190 85`}
                            stroke={s.color}
                            strokeOpacity=".28"
                            strokeWidth="14"
                        />
                        <path
                            d={`M88 ${y}C140 ${y} 132 85 190 85`}
                            stroke={s.color}
                            strokeWidth="2"
                            strokeDasharray="3 9"
                            strokeLinecap="round"
                            className="data-flow"
                        />
                        <rect
                            x="14"
                            y={y - 17}
                            width="82"
                            height="34"
                            rx="9"
                            fill="#f2f8ff"
                        />
                        <rect
                            x="14"
                            y={y - 17}
                            width="6"
                            height="34"
                            rx="3"
                            fill={s.color}
                        />
                        <text
                            x="29"
                            y={y + 4.5}
                            fill="#17233f"
                            fontSize="13"
                            fontWeight="500"
                        >
                            {s.name}
                        </text>
                    </g>
                );
            })}
            <path
                d="M280 85h48"
                stroke="#2c3892"
                strokeWidth="2"
                strokeDasharray="3 9"
                strokeLinecap="round"
                className="data-flow"
            />

            <circle cx="228" cy="85" r="62" fill="#fff" />
            {sources.map((s, i) => {
                const start = sources
                    .slice(0, i)
                    .reduce((sum, x) => sum + x.value, 0);

                return (
                    <circle
                        key={s.name}
                        cx="228"
                        cy="85"
                        r="46"
                        pathLength={100}
                        stroke={s.color}
                        strokeWidth="20"
                        strokeDasharray={`${s.value - 1.2} 100`}
                        strokeDashoffset={-start}
                        transform="rotate(-90 228 85)"
                    />
                );
            })}
            <g stroke="#2c3892" strokeWidth="2.2">
                <path
                    d="M212 75v20c0 4 7 7 16 7s16-3 16-7V75"
                    fill="#e3f1fb"
                />
                <path d="M212 85c0 4 7 7 16 7s16-3 16-7" />
                <ellipse cx="228" cy="75" rx="16" ry="6.5" fill="#fff" />
            </g>

            <rect
                x="334"
                y="24"
                width="92"
                height="122"
                rx="11"
                fill="#fff"
                stroke="#d5e3f2"
                strokeWidth="1.5"
            />
            <text
                x="346"
                y="45"
                fill="#17233f"
                fontSize="12.5"
                fontWeight="600"
            >
                Report
            </text>
            <path
                d="M347 88l16-10 15 6 17-16 17-5"
                stroke="#109fe3"
                strokeWidth="2.5"
                strokeLinecap="round"
                strokeLinejoin="round"
            />
            <circle cx="412" cy="63" r="4" fill="#109fe3" />
            <path
                d="M347 105h66M347 118h50M347 131h58"
                stroke="#dbe6f2"
                strokeWidth="5"
                strokeLinecap="round"
            />
        </svg>
    );
}
