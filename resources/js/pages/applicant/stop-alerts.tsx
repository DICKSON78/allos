import { Head, router } from '@inertiajs/react';
import { Button, Gate } from '@/components/applicant/ui';

export default function StopAlerts({ active, action }: { active: boolean; action: string }) {
    return (
        <>
            <Head title="News about jobs" />
            <Gate title="News about jobs">
                {active ? (
                    <>
                        <p className="mb-6 leading-relaxed">Shall we stop sending you new jobs by email? Your account and applications stay.</p>
                        <Button onClick={() => router.post(action)}>Stop the emails</Button>
                    </>
                ) : (
                    <p role="status" className="leading-relaxed">You no longer get new jobs by email. You can turn this on again in the settings of your account.</p>
                )}
            </Gate>
        </>
    );
}
