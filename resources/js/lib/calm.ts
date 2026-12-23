/** Whether pages keep still. A choice made on the website comes before the setting of the device. */
const KEY = 'allos_motion';

const chosen = () => {
    try {
        return localStorage.getItem(KEY);
    } catch {
        return null;
    }
};

export const deviceAsksCalm = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
export const hasChosen = () => chosen() !== null;
export const calm = () => (chosen() ? chosen() === 'off' : deviceAsksCalm());

/** Styles read this from the page itself. */
export const markCalm = () => document.documentElement.toggleAttribute('data-calm', calm());

export function setMotion(on: boolean) {
    try {
        localStorage.setItem(KEY, on ? 'on' : 'off');
    } catch {
        return;
    }

    // Every scene starts again under the new choice.
    window.scrollTo(0, 0);
    window.location.reload();
}
