import { useState } from 'react';
import { DialogForm, FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import { Modal } from '@/components/office/ui';
import { isoDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Option } from '@/types/office';

const fields: FieldDef[] = [
    {
        name: 'hours',
        label: 'Hours',
        type: 'number',
        step: '0.01',
        min: '0.01',
        max: '24',
        required: true,
        half: true,
    },
    {
        name: 'worked_on',
        label: 'Date',
        type: 'date',
        required: true,
        half: true,
        max: isoDate(),
    },
    { name: 'note', label: 'Note' },
];

/** Logs time on a task, or changes an entry. Without a task it asks for one first. */
export function TimeDialog({
    task,
    tasks,
    log,
}: {
    task?: number;
    tasks?: Option[];
    log?: { id: number; minutes: number; worked_on: string; note: string | null };
}) {
    const [open, setOpen] = useState(false);
    const [picked, setPicked] = useState(String(tasks?.[0]?.id ?? ''));

    if (task) {
        return (
            <FormDialog
                trigger={log ? undefined : t('Log time')}
                triggerTitle={log && t('Edit')}
                icon={log ? 'PencilSimple' : 'Plus'}
                small
                variant="outline"
                title={t(log ? 'Edit time' : 'Log time')}
                fields={fields}
                initial={
                    log
                        ? {
                              hours: +(log.minutes / 60).toFixed(2),
                              worked_on: log.worked_on,
                              note: log.note,
                          }
                        : { worked_on: isoDate() }
                }
                action={`/office/tasks/${task}/time${log ? `/${log.id}` : ''}`}
                method={log ? 'put' : 'post'}
            />
        );
    }

    return (
        <>
            <button
                type="button"
                className="btn-primary"
                onClick={() => setOpen(true)}
            >
                {t('Log time')}
            </button>
            <Modal
                open={open}
                onClose={() => setOpen(false)}
                title={t('Log time')}
            >
                <label className="mb-4 block">
                    <span className="form-label">{t('Task')}</span>
                    <select
                        className="form-select"
                        value={picked}
                        onChange={(e) => setPicked(e.target.value)}
                    >
                        {tasks?.map((x) => (
                            <option key={x.id} value={x.id}>
                                {x.name}
                            </option>
                        ))}
                    </select>
                </label>
                <DialogForm
                    fields={fields}
                    initial={{ worked_on: isoDate() }}
                    action={`/office/tasks/${picked}/time`}
                    onDone={() => setOpen(false)}
                />
            </Modal>
        </>
    );
}
