import { usePage } from '@inertiajs/react';
import type { IconName } from '@/components/icon';

export type Company = {
    name: string;
    email: string;
    phone: string;
    address: string;
    linkedin: string | null;
    instagram: string | null;
    facebook: string | null;
    youtube: string | null;
};

/** Contact details, edited in the office under Settings. */
export function useCompany() {
    const { company } = usePage().props;
    const links: { icon: IconName; label: string; url: string | null }[] = [
        { icon: 'LinkedinLogo', label: 'LinkedIn', url: company.linkedin },
        { icon: 'InstagramLogo', label: 'Instagram', url: company.instagram },
        { icon: 'FacebookLogo', label: 'Facebook', url: company.facebook },
        { icon: 'YoutubeLogo', label: 'YouTube', url: company.youtube },
    ];

    return { ...company, social: links.filter((l) => l.url) };
}
