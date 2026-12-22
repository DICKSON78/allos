import { usePage } from '@inertiajs/react';
import { DialogForm } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import { ActionButton, PageHeader, Panel } from '@/components/office/ui';
import type { IconName } from '@/components/icon';
import { t } from '@/lib/i18n';

type Props = {
    settings: Record<string, string | null>;
    mail: Record<string, string | null> & { has_password: boolean };
    canSendMail: boolean;
};

const topics: { title: string; icon: IconName; fields: FieldDef[] }[] = [
    {
        title: 'Company',
        icon: 'Buildings',
        fields: [
            { name: 'name', label: 'Company name', required: true },
            {
                name: 'email',
                label: 'Email',
                type: 'email',
                required: true,
                half: true,
            },
            { name: 'phone', label: 'Phone', required: true, half: true },
            {
                name: 'address',
                label: 'Address',
                type: 'textarea',
                rows: 3,
                required: true,
                hint: 'Shown on the website and on invoices.',
            },
            {
                name: 'leads_email',
                label: 'Send website enquiries to',
                type: 'email',
                required: true,
            },
        ],
    },
    {
        title: 'Invoices',
        icon: 'Invoice',
        fields: [
            { name: 'tin', label: 'TIN', half: true },
            { name: 'vrn', label: 'VRN', half: true },
            {
                name: 'bank_details',
                label: 'Payment details',
                type: 'textarea',
                rows: 4,
                hint: 'Bank account or mobile money number, printed at the bottom of every invoice.',
            },
        ],
    },
    {
        title: 'Social media',
        icon: 'Globe',
        fields: ['LinkedIn', 'Instagram', 'Facebook', 'YouTube'].map((x) => ({
            name: x.toLowerCase(),
            label: x,
            type: 'url',
            placeholder: 'https://',
        })),
    },
];

export default function Settings({ settings, mail, canSendMail }: Props) {
    const { errors, auth } = usePage().props;

    return (
        <>
            <PageHeader
                title={t('Settings')}
                subtitle={t('Company details, email and social media')}
                icon="GearSix"
            />
            <div className="grid items-start gap-5 xl:grid-cols-2">
                {topics.map((topic) => (
                    <Panel
                        key={topic.title}
                        title={t(topic.title)}
                        icon={topic.icon}
                    >
                        <DialogForm
                            fields={topic.fields}
                            initial={settings}
                            action="/office/settings/company"
                            method="put"
                            onDone={() => {}}
                        />
                    </Panel>
                ))}
                <Panel
                    title={t('Email')}
                    icon="EnvelopeSimple"
                    actions={
                        canSendMail && (
                            <ActionButton
                                href="/office/settings/mail/test"
                                icon="PaperPlaneTilt"
                            >
                                {t('Send a test')}
                            </ActionButton>
                        )
                    }
                >
                    <p className="mb-4 text-(--o-muted)">
                        {canSendMail
                            ? t(
                                  'Invitations, notifications and invoices are sent through this server. A test goes to :email.',
                                  { email: auth.user.email },
                              )
                            : t(
                                  'Email is not set up yet, so nothing reaches anybody. Enter the outgoing mail (SMTP) details from your email provider.',
                              )}
                    </p>
                    {errors.mail && (
                        <p role="alert" className="mb-4 text-(--o-danger)">
                            {errors.mail}
                        </p>
                    )}
                    <DialogForm
                        key={String(mail.has_password)}
                        fields={[
                            {
                                name: 'mail_host',
                                label: 'Server',
                                required: true,
                                placeholder: 'mail.example.com',
                                half: true,
                            },
                            {
                                name: 'mail_port',
                                label: 'Port',
                                type: 'number',
                                required: true,
                                hint: 'Usually 587 or 465.',
                                half: true,
                            },
                            {
                                name: 'mail_username',
                                label: 'Username',
                                half: true,
                            },
                            {
                                name: 'mail_password',
                                label: 'Password',
                                type: 'password',
                                half: true,
                                hint: mail.has_password
                                    ? 'Saved. Leave empty to keep it.'
                                    : undefined,
                            },
                            {
                                name: 'mail_from',
                                label: 'Send from',
                                type: 'email',
                                required: true,
                            },
                        ]}
                        initial={{
                            mail_host: mail.mail_host ?? null,
                            mail_port: mail.mail_port ?? '587',
                            mail_username: mail.mail_username ?? null,
                            mail_from: mail.mail_from ?? settings.email,
                        }}
                        action="/office/settings/mail"
                        method="put"
                        onDone={() => {}}
                    />
                </Panel>
            </div>
        </>
    );
}
