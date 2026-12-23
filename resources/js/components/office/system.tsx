import { SubNav } from '@/components/office/sub-nav';

export const SystemNav = () => (
    <SubNav
        name="System"
        pages={[
            { path: '/office/system', label: 'Health', icon: 'Heartbeat' },
            { path: '/office/system/backups', label: 'Backups', icon: 'HardDrives' },
            { path: '/office/system/errors', label: 'Errors', icon: 'Bug' },
            { path: '/office/system/login', label: 'Login', icon: 'SignIn' },
            { path: '/office/system/security', label: 'Security', icon: 'LockSimple' },
        ]}
    />
);

export const AuditNav = () => (
    <SubNav
        name="Audit log"
        pages={[
            { path: '/office/audit', label: 'Changes', icon: 'ClockCounterClockwise' },
            { path: '/office/audit/sign-ins', label: 'Sign-ins', icon: 'SignIn' },
        ]}
    />
);

export function fileSize(bytes: number): string {
    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    const step = bytes ? Math.min(4, Math.floor(Math.log(bytes) / Math.log(1024))) : 0;

    return `${(bytes / 1024 ** step).toFixed(step > 1 ? 1 : 0)} ${units[step]}`;
}
