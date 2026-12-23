export type User = {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    two_factor_enabled?: boolean;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
    can: string[];
    roles: string[];
    /** Somebody who judges candidates for a department. */
    assesses: boolean;
    unread: number;
    /** Requests that this person decides now, by "type:id". */
    approvals: Record<string, { level: string; signature: boolean }> | null;
    /** Whether this person has saved a signature. */
    signature: boolean;
    status: {
        emoji: string | null;
        text: string | null;
        until: string | null;
        quiet: boolean;
        dnd_until: string | null;
        quiet_from: string | null;
        quiet_to: string | null;
    } | null;
};


export type TwoFactorSetupData = {
    svg: string;
    url: string;
};

export type TwoFactorSecretKey = {
    secretKey: string;
};
