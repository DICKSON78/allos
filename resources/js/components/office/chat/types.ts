import { createContext, useContext } from 'react';
import type { Attachment, Option, Person } from '@/types/office';

export type Channel = {
    id: number;
    type: 'public' | 'private' | 'dm';
    project_id: number | null;
    name: string;
    joined: boolean;
    muted: boolean;
    unread: number;
    user_ids: number[];
};

export type TaskCard = {
    id: number;
    code: string;
    title: string;
    status: string;
    priority: string;
    due_on: string | null;
    project: string;
    assignee: Person | null;
};

export type Message = {
    id: number;
    channel_id: number;
    parent_id: number | null;
    body: string;
    edited_at: string | null;
    pinned_at: string | null;
    created_at: string;
    replies_count: number;
    replies_max_created_at: string | null;
    /** Set when another app wrote the message. */
    bot_name: string | null;
    user: Person;
    attachments: Attachment[];
    reactions: { emoji: string; user_ids: number[]; names: string[] }[];
    saved: boolean;
    tasks: TaskCard[];
    call: {
        id: number;
        started_at: string;
        ended_at: string | null;
        people: Person[];
    } | null;
};

export type Notify = 'all' | 'mentions' | 'nothing';

export type Current = {
    id: number;
    name: string;
    topic: string | null;
    type: Channel['type'];
    project_id: number | null;
    archived_at: string | null;
    members: (Person & { job_title: string | null })[];
    joined: boolean;
    last_read_id: number | null;
    notify: Notify | null;
    muted: boolean;
    can_manage: boolean;
    can_configure: boolean;
};

/** Everything one conversation on the screen needs. */
export type Open = {
    channel: Current;
    messages: Message[];
    older: boolean;
    newer: boolean;
    focus: { id: number; root_id: number; thread: boolean } | null;
    drafts: Record<string, string>;
};

export type PersonStatus = {
    emoji: string | null;
    text: string | null;
    until: string | null;
    quiet: boolean;
};

export type Group = { id: number; handle: string; name: string };

/** People, groups and projects, the same for the whole chat. */
export type Shared = {
    users: Option[];
    groups: Group[];
    projects: Option[];
    statuses: Record<string, PersonStatus>;
    emoji: string[];
};

export const SharedContext = createContext<Shared>({
    users: [],
    groups: [],
    projects: [],
    statuses: {},
    emoji: [],
});

export const useShared = () => useContext(SharedContext);
