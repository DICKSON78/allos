import type { FieldDef } from '@/components/office/form';
import type { Option } from '@/types/office';

export const meetingFields = (rooms: Option[], users: Option[]): FieldDef[] => [
    { name: 'title', label: 'Title', required: true },
    {
        name: 'starts_at',
        label: 'Starts',
        type: 'datetime-local',
        required: true,
        half: true,
    },
    {
        name: 'ends_at',
        label: 'Ends',
        type: 'datetime-local',
        required: true,
        half: true,
    },
    {
        name: 'room_id',
        label: 'Room',
        type: 'select',
        options: rooms,
        none: 'No room',
        half: true,
    },
    {
        name: 'link',
        label: 'Online link',
        type: 'url',
        half: true,
        placeholder: 'https://',
    },
    { name: 'agenda', label: 'Agenda', type: 'textarea', rows: 3 },
    { name: 'attendee_ids', label: 'People', type: 'people', options: users },
];
