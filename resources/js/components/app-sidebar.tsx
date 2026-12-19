import { Link, usePage } from '@inertiajs/react';
import {
    BookOpen,
    Briefcase,
    CheckSquare,
    Folder,
    FolderKanban,
    Gauge,
    HelpCircle,
    KeyRound,
    LayoutGrid,
    MessageSquare,
    PieChart,
    Settings,
    Shield,
    Ticket,
    User,
    Users,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarSeparator,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useTranslate } from '@/hooks/useTranslate';
import type { NavItem } from '@/types';
import type { LucideIcon } from 'lucide-react';

export type DBMenuItem = {
    id?: string;
    parent_id?: string | null;
    key?: string;
    title: string;
    url?: string | null;
    icon_name?: string | null;
    order?: number;
};

const ICON_MAP: Record<string, LucideIcon> = {
    dashboard: LayoutGrid,
    'layout-dashboard': LayoutGrid,
    workspaces: Briefcase,
    briefcase: Briefcase,
    issues: CheckSquare,
    ticket: Ticket,
    users: Users,
    user: User,
    folder: Folder,
    'folder-kanban': FolderKanban,
    dashboards: Gauge,
    gauge: Gauge,
    settings: Settings,
    key: KeyRound,
    shield: Shield,
    reports: PieChart,
    'pie-chart': PieChart,
    chat: MessageSquare,
    'message-square': MessageSquare,
    docs: BookOpen,
    'book-open': BookOpen,
};

const GLOBAL_URLS = new Set(['/dashboard', '/chat', '/docs']);

function resolveIcon(iconName?: string | null): LucideIcon {
    const key = iconName ? iconName.toLowerCase() : '';
    return ICON_MAP[key] || HelpCircle;
}

function isExcludedMenu(menu: DBMenuItem): boolean {
    if (menu.key === 'settings' || menu.key?.startsWith('settings.')) {
        return true;
    }
    const url = menu.url ?? '';
    return GLOBAL_URLS.has(url) || url.startsWith('/settings');
}

/**
 * Membangun daftar item sidebar dari menu DB:
 * - Dashboard selalu pertama (direct link).
 * - Parent tanpa child -> direct link (jika punya url).
 * - Parent dengan 1 child -> auto-promote child langsung sebagai direct link.
 * - Parent dengan >=2 child -> collapsible dropdown.
 * - Orphan child (parent tidak ter-assign) -> dipromosikan jadi direct link.
 */
export function buildSidebarNavItems(
    dbMenus: DBMenuItem[],
    t: (key: string) => string,
): NavItem[] {
    const dashboardItem: NavItem = {
        title: t('Dashboard'),
        href: '/dashboard',
        icon: LayoutGrid,
    };

    const filtered = dbMenus
        .filter((m) => !isExcludedMenu(m))
        .sort((a, b) => (a.order ?? 0) - (b.order ?? 0));

    const parentMap = new Map<string, DBMenuItem>();
    const childrenByParent = new Map<string, DBMenuItem[]>();
    const topLevel: DBMenuItem[] = [];
    const orphans: DBMenuItem[] = [];

    for (const item of filtered) {
        if (!item.parent_id) {
            topLevel.push(item);
            if (item.id) {
                parentMap.set(item.id, item);
            }
        }
    }

    for (const item of filtered) {
        if (!item.parent_id) continue;
        if (parentMap.has(item.parent_id)) {
            const list = childrenByParent.get(item.parent_id) ?? [];
            list.push(item);
            childrenByParent.set(item.parent_id, list);
        } else if (item.url) {
            orphans.push(item);
        }
    }

    const dynamicItems: NavItem[] = [];
    const seenHrefs = new Set<string>(['/dashboard']);

    const toDirectItem = (menu: DBMenuItem): NavItem | null => {
        if (!menu.url || seenHrefs.has(menu.url)) return null;
        seenHrefs.add(menu.url);
        return {
            title: t(menu.title),
            href: menu.url,
            icon: resolveIcon(menu.icon_name),
        };
    };

    for (const parent of topLevel) {
        const rawChildren = parent.id
            ? (childrenByParent.get(parent.id) ?? [])
            : [];
        const validChildren = rawChildren
            .sort((a, b) => (a.order ?? 0) - (b.order ?? 0))
            .map(toDirectItem)
            .filter((item): item is NavItem => item !== null);

        if (validChildren.length === 1) {
            // Auto-promote: 1 child langsung tampil sebagai direct link
            dynamicItems.push(validChildren[0]);
            continue;
        }

        if (validChildren.length >= 2) {
            dynamicItems.push({
                title: t(parent.title),
                href: parent.url || validChildren[0].href,
                icon: resolveIcon(parent.icon_name),
                children: validChildren,
            });
            continue;
        }

        // Parent standalone (tanpa child)
        const direct = toDirectItem(parent);
        if (direct) {
            dynamicItems.push(direct);
        }
    }

    for (const orphan of orphans) {
        const direct = toDirectItem(orphan);
        if (direct) {
            dynamicItems.push(direct);
        }
    }

    return [dashboardItem, ...dynamicItems];
}

export function AppSidebar() {
    const { auth } = usePage().props as unknown as {
        auth: { user: { menus?: DBMenuItem[] } };
    };
    const dashboardUrl = '/dashboard';
    const { t } = useTranslate();
    const { isCurrentUrl } = useCurrentUrl();

    const mainNavItems = buildSidebarNavItems(auth?.user?.menus || [], t);

    const utilityNavItems: NavItem[] = [
        {
            title: t('Live Chat'),
            href: '/chat',
            icon: MessageSquare,
        },
        {
            title: t('Documentation'),
            href: '/docs',
            icon: BookOpen,
        },
    ];

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboardUrl} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} label={t('Menu')} />
            </SidebarContent>

            <SidebarFooter>
                <SidebarMenu>
                    {utilityNavItems.map((item) => (
                        <SidebarMenuItem key={item.title}>
                            <SidebarMenuButton
                                asChild
                                isActive={isCurrentUrl(item.href)}
                                tooltip={{ children: item.title }}
                            >
                                <Link href={item.href} prefetch>
                                    {item.icon && <item.icon />}
                                    <span>{item.title}</span>
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    ))}
                </SidebarMenu>
                <SidebarSeparator className="mx-0" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
