import { Link, usePage } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn, toUrl } from '@/lib/utils';
import { index as apiTokens } from '@/routes/api-tokens';
import { edit as editAppearance } from '@/routes/appearance';
import { index as members } from '@/routes/members';
import { index as plugins } from '@/routes/plugins';
import { edit } from '@/routes/profile';
import { index as providerCredentials } from '@/routes/provider-credentials';
import { show as quickCaptureSettings } from '@/routes/quick-capture-settings';
import { edit as editSecurity } from '@/routes/security';
import { index as templates } from '@/routes/templates';
import { index as usage } from '@/routes/usage';
import { edit as workspace } from '@/routes/workspace';
import type { NavItem } from '@/types';

const sidebarNavItems: NavItem[] = [
    {
        title: 'Profile',
        href: edit(),
        icon: null,
    },
    {
        title: 'Security',
        href: editSecurity(),
        icon: null,
    },
    {
        title: 'Appearance',
        href: editAppearance(),
        icon: null,
    },
    {
        title: 'Quick Capture',
        href: quickCaptureSettings(),
        icon: null,
    },
    {
        title: 'API Tokens',
        href: apiTokens(),
        icon: null,
    },
];

const ownerNavItems: NavItem[] = [
    {
        title: 'Members',
        href: members(),
        icon: null,
    },
    {
        title: 'Templates',
        href: templates(),
        icon: null,
    },
    {
        title: 'AI providers',
        href: providerCredentials(),
        icon: null,
    },
    {
        title: 'Plugins',
        href: plugins(),
        icon: null,
    },
    {
        title: 'Usage',
        href: usage(),
        icon: null,
    },
    {
        title: 'Workspace data',
        href: workspace(),
        icon: null,
    },
];

export default function SettingsLayout({ children }: PropsWithChildren) {
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const { currentWorkspace } = usePage().props;
    const navItems =
        currentWorkspace?.role === 'owner'
            ? [...sidebarNavItems, ...ownerNavItems]
            : sidebarNavItems;

    return (
        <div className="px-4 py-6">
            <Heading
                title="Settings"
                description="Manage your profile and account settings"
            />

            <div className="flex flex-col lg:flex-row lg:space-x-12">
                <aside className="w-full max-w-xl lg:w-48">
                    <nav
                        className="flex flex-col space-y-1 space-x-0"
                        aria-label="Settings"
                    >
                        {navItems.map((item, index) => (
                            <Button
                                key={`${toUrl(item.href)}-${index}`}
                                size="sm"
                                variant="ghost"
                                asChild
                                className={cn('w-full justify-start', {
                                    'bg-muted': isCurrentOrParentUrl(item.href),
                                })}
                            >
                                <Link href={item.href}>
                                    {item.icon && (
                                        <item.icon className="h-4 w-4" />
                                    )}
                                    {item.title}
                                </Link>
                            </Button>
                        ))}
                    </nav>
                </aside>

                <Separator className="my-6 lg:hidden" />

                <div className="flex-1 md:max-w-2xl">
                    <section className="max-w-xl space-y-12">
                        {children}
                    </section>
                </div>
            </div>
        </div>
    );
}
