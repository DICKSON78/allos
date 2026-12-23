import { SubNav } from '@/components/office/sub-nav';

export const typeNames: Record<string, string> = {
    leave: 'Leave',
    overtime: 'Overtime',
    correction: 'Attendance corrections',
    expense: 'Expenses',
    purchase: 'Purchase requests',
    order: 'Purchase orders',
    bill: 'Bills',
    loan: 'Loans and advances',
    payroll: 'Payroll',
    offer: 'Job offers',
    equipment: 'Equipment requests',
};

export const ApprovalsNav = () => (
    <SubNav
        name="Approvals"
        pages={[
            { path: '/office/approvals', label: 'Waiting for me', icon: 'Tray' },
            { path: '/office/approvals/mine', label: 'My requests', icon: 'PaperPlaneTilt' },
            { path: '/office/approvals/decided', label: 'Decided by me', icon: 'ListChecks' },
            { path: '/office/my-signature', label: 'My signature', icon: 'PenNib' },
            { path: '/office/approvals/levels', label: 'Approval levels', icon: 'SlidersHorizontal', can: 'settings.manage' },
        ]}
    />
);
