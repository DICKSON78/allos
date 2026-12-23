/** Measures first. What it returns, if anything, changes the page afterwards. */
type Part = () => (() => void) | void;

const parts = new Set<Part>();
let frame = 0;

const run = () => {
    frame = 0;
    // All measuring before all changing, so that the browser lays the page out once and not once for each part.
    const changes = [...parts].map((part) => part());
    changes.forEach((change) => change?.());
};
const ask = () => {
    frame ||= requestAnimationFrame(run);
};

/** Runs a part now and at every picture in which the page scrolls or changes size. */
export function onScroll(part: Part) {
    if (parts.size === 0) {
        window.addEventListener('scroll', ask, { passive: true });
        window.addEventListener('resize', ask);
    }

    parts.add(part);
    part()?.();

    return () => {
        parts.delete(part);

        if (parts.size === 0) {
            window.removeEventListener('scroll', ask);
            window.removeEventListener('resize', ask);
        }
    };
}
