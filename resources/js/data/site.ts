import type { IconName } from '@/components/icon';

export const company = {
    name: 'Allos Company Limited',
    slogan: 'Your Success, Our Code.',
    email: 'info@allos.co.tz',
    phone: '+255 625 460 081',
    address: [
        'Victoria Noble Center, 4th Floor,',
        'New Bagamoyo Road,',
        'Dar es Salaam, Tanzania',
    ],
};

/** Icons become links as soon as a URL is filled in. */
export const social: { icon: IconName; label: string; url: string }[] = [
    { icon: 'LinkedinLogo', label: 'LinkedIn', url: '' },
    { icon: 'InstagramLogo', label: 'Instagram', url: '' },
    { icon: 'FacebookLogo', label: 'Facebook', url: '' },
    { icon: 'YoutubeLogo', label: 'YouTube', url: '' },
];

export type Topic = {
    id: string;
    icon: IconName;
    title: string;
    text: string;
    points: string[];
};

export const services: Topic[] = [
    {
        id: 'software-development',
        icon: 'Code',
        title: 'Software Development',
        text: 'Custom software, enterprise applications, web platforms and digital systems.',
        points: [
            'Custom business software',
            'Enterprise applications',
            'Web platforms and portals',
            'Integration with systems you already use',
        ],
    },
    {
        id: 'data-management',
        icon: 'ChartBar',
        title: 'Data Management & Analytics',
        text: 'Data infrastructure, information management, reporting systems and business intelligence.',
        points: [
            'Data infrastructure',
            'Information management',
            'Reporting systems',
            'Business intelligence dashboards',
        ],
    },
    {
        id: 'cybersecurity',
        icon: 'ShieldCheck',
        title: 'Cybersecurity & Data Protection',
        text: 'Secure software architecture, data protection, system security and technology risk management.',
        points: [
            'Secure software architecture',
            'Data protection and access control',
            'System security',
            'Technology risk management',
        ],
    },
    {
        id: 'digital-infrastructure',
        icon: 'TreeStructure',
        title: 'Digital Infrastructure & Systems',
        text: 'System administration, integrations, logistics platforms and surveillance systems.',
        points: [
            'System administration and support',
            'System integrations',
            'Logistics platforms',
            'Surveillance systems',
        ],
    },
];

export const solutions: Topic[] = [
    {
        id: 'enterprise-management',
        icon: 'Stack',
        title: 'Enterprise Management Systems',
        text: 'Unified platforms connecting finance, HR, procurement and assets in one secure, centralized system.',
        points: [
            'Finance and payroll workflows',
            'Human resources',
            'Procurement and approvals',
            'Asset tracking',
        ],
    },
    {
        id: 'data-platforms',
        icon: 'Database',
        title: 'Data Management Platforms',
        text: 'Centralize, govern and visualize organizational data.',
        points: [
            'One trusted source of data',
            'Access rules and governance',
            'Dashboards and reports',
        ],
    },
    {
        id: 'logistics',
        icon: 'Path',
        title: 'Logistics & Supply Chain Systems',
        text: 'Track inventory, distribution and deliveries end to end.',
        points: [
            'Warehouse inventory',
            'Distribution planning',
            'Delivery tracking from warehouse to destination',
        ],
    },
    {
        id: 'surveillance',
        icon: 'SecurityCamera',
        title: 'Surveillance Systems',
        text: 'Monitoring systems that help organizations watch over sites and operations.',
        points: [
            'System design and setup',
            'Integration with your network',
            'Ongoing maintenance',
        ],
    },
];

export const industries: (Omit<Topic, 'points'>)[] = [
    {
        id: 'government',
        icon: 'Buildings',
        title: 'Government',
        text: 'Dependable systems for public institutions, with data protection and access control built in.',
    },
    {
        id: 'financial-services',
        icon: 'Bank',
        title: 'Financial Services',
        text: 'Secure platforms, reporting and integrations for organizations that handle money and sensitive records.',
    },
    {
        id: 'logistics',
        icon: 'Truck',
        title: 'Logistics',
        text: 'Inventory, distribution and delivery systems that show where things are from end to end.',
    },
    {
        id: 'education',
        icon: 'GraduationCap',
        title: 'Education',
        text: 'Information management and web platforms for institutions, staff and learners.',
    },
    {
        id: 'enterprise',
        icon: 'Briefcase',
        title: 'Corporate & Enterprise',
        text: 'Finance, HR, procurement and assets connected in one centralized system.',
    },
    {
        id: 'development-partners',
        icon: 'GlobeHemisphereEast',
        title: 'Development Partners',
        text: 'Data collection, reporting and information systems for development organizations.',
    },
];

export const reasons: { icon: IconName; title: string; text: string }[] = [
    {
        icon: 'Lightbulb',
        title: 'Innovative Technology',
        text: 'Modern stacks, cloud-ready architecture and forward-looking engineering.',
    },
    {
        icon: 'SlidersHorizontal',
        title: 'Customized Software Solutions',
        text: 'Systems shaped around your processes — never one-size-fits-all.',
    },
    {
        icon: 'Cube',
        title: 'Reliable System Architecture',
        text: 'Stable, maintainable and scalable foundations for mission-critical work.',
    },
    {
        icon: 'ShieldStar',
        title: 'Security and Data Protection',
        text: 'Robust safeguards that protect your data, users and reputation.',
    },
    {
        icon: 'UsersThree',
        title: 'Client-Focused Development',
        text: 'Transparent collaboration and close alignment with your goals.',
    },
    {
        icon: 'Headset',
        title: 'Long-Term Technical Support',
        text: 'Ongoing maintenance, monitoring and continuous improvement.',
    },
];

export const principles: { icon: IconName; title: string; text: string }[] = [
    {
        icon: 'Cpu',
        title: 'Engineering Excellence',
        text: 'Clean architecture, modern frameworks and disciplined delivery practices on every project.',
    },
    {
        icon: 'LockSimple',
        title: 'Secure by Design',
        text: 'Data protection and access control are built into our systems from the very first line of code.',
    },
    {
        icon: 'Handshake',
        title: 'True Partnership',
        text: 'We stay with you beyond launch — supporting, improving and scaling your technology over time.',
    },
];

/** Logos are in public/images/tech, from simpleicons.org. */
export const technologies: {
    group: string;
    text: string;
    items: { name: string; logo: string }[];
}[] = [
    {
        group: 'Languages',
        text: 'Typed, widely supported languages that stay maintainable for years.',
        items: [
            { name: 'PHP', logo: 'php' },
            { name: 'Java', logo: 'openjdk' },
            { name: 'TypeScript', logo: 'typescript' },
            { name: 'JavaScript', logo: 'javascript' },
        ],
    },
    {
        group: 'Backend',
        text: 'Proven frameworks for business rules, security and integrations.',
        items: [
            { name: 'Laravel', logo: 'laravel' },
            { name: 'Spring Boot', logo: 'springboot' },
        ],
    },
    {
        group: 'Frontend',
        text: 'Fast, responsive interfaces for desktop, tablet and phone.',
        items: [
            { name: 'React', logo: 'react' },
            { name: 'Tailwind CSS', logo: 'tailwindcss' },
            { name: 'Inertia', logo: 'inertia' },
            { name: 'Vite', logo: 'vite' },
        ],
    },
    {
        group: 'Databases',
        text: 'Relational databases that keep records accurate and safe.',
        items: [
            { name: 'MySQL', logo: 'mysql' },
            { name: 'PostgreSQL', logo: 'postgresql' },
            { name: 'MariaDB', logo: 'mariadb' },
        ],
    },
    {
        group: 'Delivery',
        text: 'Tools that make every change traceable and every release repeatable.',
        items: [
            { name: 'Docker', logo: 'docker' },
            { name: 'Git', logo: 'git' },
            { name: 'GitHub', logo: 'github' },
            { name: 'Linux', logo: 'linux' },
        ],
    },
];
