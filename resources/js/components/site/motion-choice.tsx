import { useState } from 'react';
import { Icon } from '@/components/icon';
import { calm, deviceAsksCalm, hasChosen, setMotion } from '@/lib/calm';

/** For people whose device asks for less motion: the page is still, and they can start it if they want. */
export function MotionInvite() {
    const [open, setOpen] = useState(() => deviceAsksCalm() && !hasChosen());

    if (!open) {
        return null;
    }

    return (
        <div role="region" aria-label="Motion" className="fixed inset-x-4 bottom-4 z-40 flex items-center gap-3 rounded-2xl border border-white/20 bg-navy p-2.5 pl-5 text-sm text-white sm:right-auto sm:left-6">
            <p>Your device asks for less motion.</p>
            <button type="button" onClick={() => setMotion(true)} className="ml-auto shrink-0 rounded-xl bg-cyan-brand px-4 py-2.5 font-semibold hover:bg-[#0c8cc9]">
                Play the motion
            </button>
            <button type="button" aria-label="Keep it still" onClick={() => setOpen(false)} className="grid size-10 shrink-0 place-items-center rounded-xl hover:bg-white/10">
                <Icon name="X" />
            </button>
        </div>
    );
}

export function MotionSwitch() {
    const still = calm();

    return (
        <button type="button" onClick={() => setMotion(still)} className="rounded-lg border border-white/20 px-3.5 py-2 hover:bg-white/10 hover:text-white">
            {still ? 'Turn motion on' : 'Turn motion off'}
        </button>
    );
}
