import { useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { Icon } from '@/components/icon';
import { FormFields } from '@/components/office/form';
import type { FieldDef, FormValues } from '@/components/office/form';
import { SubNav } from '@/components/office/sub-nav';
import { Modal } from '@/components/office/ui';
import { api } from '@/lib/api';
import { formatDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Option, Person } from '@/types/office';

export type Visitor = {
    id: number;
    name: string;
    organization: string | null;
    phone: string | null;
    email: string | null;
    purpose: string | null;
    people: number;
    host_id: number | null;
    host?: Person | null;
    meeting_id: number | null;
    meeting?: { id: number; room?: { name: string } | null } | null;
    expected_at: string | null;
    checked_in_at: string | null;
    checked_out_at: string | null;
    badge?: string | null;
    id_type?: string | null;
    id_number?: string | null;
    vehicle?: string | null;
    items?: string | null;
    answer: 'coming' | 'wait' | 'busy' | null;
    answer_note: string | null;
    received_by?: Person | null;
};

export type PhoneMessage = {
    id: number;
    user_id: number;
    user?: Person;
    taker: Person | null;
    caller: string;
    organization: string | null;
    phone: string | null;
    body: string;
    urgent: boolean;
    call_back: boolean;
    done_at: string | null;
    created_at: string;
};

export type Parcel = {
    id: number;
    direction: 'in' | 'out';
    kind: string;
    description: string | null;
    user_id: number | null;
    user?: Person | null;
    outside: string;
    courier: string | null;
    tracking: string | null;
    place: string | null;
    done_at: string | null;
    done_name: string | null;
    created_at: string;
};

export const answers = { coming: 'Is coming', wait: 'Asks to wait', busy: 'Cannot meet now' };

export const ReceptionNav = () => (
    <SubNav
        name="Reception"
        pages={[
            { path: '/office/reception', label: 'Front desk', icon: 'Headset' },
            { path: '/office/reception/messages', label: 'Calls and messages', icon: 'PhoneCall' },
            { path: '/office/reception/parcels', label: 'Letters and parcels', icon: 'Package' },
            { path: '/office/reception/people', label: 'Who is in', icon: 'ClockUser' },
            { path: '/office/reception/visits', label: 'Visitor book', icon: 'ListChecks' },
        ]}
    />
);

export const visitorFields = (users?: Option[]): FieldDef[] => [
    { name: 'name', label: 'Name', required: true },
    { name: 'phone', label: 'Phone', half: true },
    { name: 'organization', label: 'Organization', half: true },
    ...(users ? [{ name: 'host_id', label: 'Visiting', type: 'select', options: users, none: 'Nobody in particular', half: true } as FieldDef] : []),
    { name: 'expected_at', label: 'Expected', type: 'datetime-local', half: true },
    { name: 'people', label: 'How many people?', type: 'number', min: '1', max: '200', half: true },
    { name: 'email', label: 'Email', type: 'email', half: true },
    { name: 'purpose', label: 'Purpose of visit' },
];

type Known = { name: string; organization: string | null; email: string | null; id_type: string | null; id_number: string | null; vehicle: string | null; visits: number; last_at: string; last_host: string | null };

/** Lets a guest in: an announced one, or somebody who just walks in. A known phone number fills in the rest. */
export function ArrivalDialog({ visitor, open, badge, idTypes, users, onClose }: { visitor: Visitor | null; open: boolean; badge: string; idTypes: string[]; users: Option[]; onClose: () => void }) {
    return (
        <Modal open={open} onClose={onClose} wide title={visitor ? t('Check in :name', { name: visitor.name }) : t('New visitor')} subtitle={visitor ? [visitor.organization, visitor.host && t('Visiting :name', { name: visitor.host.name })].filter(Boolean).join(' · ') : t('Start with the phone number. Who was here before is filled in.')}>
            <ArrivalForm visitor={visitor} badge={badge} idTypes={idTypes} users={users} onDone={onClose} />
        </Modal>
    );
}

function ArrivalForm({ visitor, badge, idTypes, users, onDone }: { visitor: Visitor | null; badge: string; idTypes: string[]; users: Option[]; onDone: () => void }) {
    const form = useForm<FormValues>({
        phone: visitor?.phone ?? '', name: visitor?.name ?? '', organization: visitor?.organization ?? '', email: visitor?.email ?? '', host_id: visitor?.host_id ?? '', purpose: visitor?.purpose ?? '',
        people: visitor?.people ?? 1, badge, id_type: '', id_number: '', vehicle: '', items: '',
    });
    const [known, setKnown] = useState<Known | null>(null);
    const phone = String(form.data.phone);
    const { setData } = form;

    useEffect(() => {
        let live = true;
        const id = setTimeout(() => {
            if (phone.replace(/\D/g, '').length < 9) {
                setKnown(null);

                return;
            }

            api<Known | null>(`/office/reception/lookup?phone=${encodeURIComponent(phone)}`)
                .then((found) => {
                    if (!live) {
                        return;
                    }

                    setKnown(found);

                    if (found) {
                        // Only what is still empty, so nothing that was typed gets lost.
                        setData((d) => ({ ...d, ...Object.fromEntries((['name', 'organization', 'email', 'id_type', 'id_number', 'vehicle'] as const).filter((k) => !d[k] && found[k]).map((k) => [k, found[k]])) }));
                    }
                })
                .catch(() => live && setKnown(null));
        }, 350);

        return () => {
            live = false;
            clearTimeout(id);
        };
    }, [phone, setData]);

    const fields: FieldDef[] = [
        ...(visitor
            ? []
            : ([
                  { name: 'phone', label: 'Phone', half: true, placeholder: '0712 000 000' },
                  { name: 'name', label: 'Name', required: true, half: true },
                  { name: 'organization', label: 'Organization', half: true },
                  { name: 'host_id', label: 'Visiting', type: 'select', options: users, none: 'Nobody in particular', half: true },
                  { name: 'purpose', label: 'Purpose of visit' },
              ] as FieldDef[])),
        { name: 'badge', label: 'Badge number', half: true, hint: 'The next free one. Leave it empty to let the system choose.' },
        { name: 'people', label: 'How many people?', type: 'number', min: '1', max: '200', half: true },
        { name: 'id_type', label: 'Identity document', type: 'select', options: idTypes.map((x) => ({ id: x, name: label(x) })), none: 'Not checked', half: true },
        { name: 'id_number', label: 'Document number', half: true },
        { name: 'vehicle', label: 'Vehicle number', half: true, placeholder: 'T 123 ABC' },
        { name: 'items', label: 'Brings in', half: true, placeholder: 'Laptop, camera…' },
    ];
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(visitor ? `/office/reception/visitors/${visitor.id}/in` : '/office/reception/visitors', { preserveScroll: true, onSuccess: onDone });
    };

    return (
        <form onSubmit={submit}>
            {known && (
                <p className="mb-4 flex items-center gap-2.5 rounded-2xl bg-(--o-tint) px-4 py-3">
                    <Icon name="Info" size={18} />
                    {t('Known guest. Visits so far: :count. Last on :date:host.', { count: known.visits, date: formatDate(known.last_at), host: known.last_host ? `, ${known.last_host}` : '' })}
                </p>
            )}
            <FormFields fields={fields} data={form.data} errors={form.errors as Record<string, string>} onChange={(name, value) => form.setData(name, value)} />
            <div className="modal-footer">
                <button type="submit" className="btn-primary" disabled={form.processing}><Icon name="SignIn" size={16} /> {form.processing ? t('Saving…') : t('Check in')}</button>
            </div>
        </form>
    );
}

export const messageFields = (users: Option[]): FieldDef[] => [
    { name: 'user_id', label: 'For', type: 'select', options: users },
    { name: 'caller', label: 'Who called or came?', required: true, half: true },
    { name: 'phone', label: 'Phone', half: true },
    { name: 'organization', label: 'Organization' },
    { name: 'body', label: 'Message', type: 'textarea', rows: 4, required: true },
    { name: 'urgent', label: 'Urgent', type: 'checkbox', half: true },
    { name: 'call_back', label: 'Wants to be called back', type: 'checkbox', half: true },
];

export const parcelFields = (direction: 'in' | 'out', kinds: string[], users: Option[]): FieldDef[] => [
    { name: 'kind', label: 'What is it?', type: 'select', options: kinds.map((k) => ({ id: k, name: label(k) })), half: true },
    { name: 'user_id', label: direction === 'in' ? 'For' : 'Sent by', type: 'select', options: users, none: 'The office', half: true },
    { name: 'outside', label: direction === 'in' ? 'From' : 'To', required: true },
    { name: 'courier', label: 'Courier', half: true, placeholder: 'DHL, EMS, own driver…' },
    { name: 'tracking', label: 'Tracking number', half: true },
    ...(direction === 'in' ? [{ name: 'place', label: 'Kept at', half: true, placeholder: 'Shelf 2' } as FieldDef] : []),
    { name: 'description', label: 'Description', half: direction === 'in' },
];
