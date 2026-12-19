// @vitest-environment node
import { describe, expect, it } from 'vitest';
import { buildSidebarNavItems, type DBMenuItem } from '../app-sidebar';

const identity = (k: string) => k;

describe('buildSidebarNavItems', () => {
    it('always includes Dashboard first and groups parents with >=2 children as dropdowns', () => {
        const dbMenus: DBMenuItem[] = [
            {
                id: 'p-workload',
                parent_id: null,
                key: 'workload',
                title: 'Workload',
                url: null,
                icon_name: 'briefcase',
                order: 20,
            },
            {
                id: 'c-ws',
                parent_id: 'p-workload',
                key: 'workspaces',
                title: 'Workspaces',
                url: '/workspaces',
                icon_name: 'briefcase',
                order: 10,
            },
            {
                id: 'c-proj',
                parent_id: 'p-workload',
                key: 'projects',
                title: 'Projects',
                url: '/projects',
                icon_name: 'folder-kanban',
                order: 20,
            },
        ];

        const items = buildSidebarNavItems(dbMenus, identity);

        expect(items).toHaveLength(2);
        expect(items[0]).toMatchObject({
            title: 'Dashboard',
            href: '/dashboard',
        });
        expect(items[0].children).toBeUndefined();
        expect(items[1]).toMatchObject({ title: 'Workload' });
        expect(items[1].children?.map((c) => c.href)).toEqual([
            '/workspaces',
            '/projects',
        ]);
    });

    it('auto-promotes a parent with only 1 child into a direct link', () => {
        const dbMenus: DBMenuItem[] = [
            {
                id: 'p-workload',
                parent_id: null,
                key: 'workload',
                title: 'Workload',
                url: null,
                icon_name: 'briefcase',
                order: 20,
            },
            {
                id: 'c-ws',
                parent_id: 'p-workload',
                key: 'workspaces',
                title: 'Workspaces',
                url: '/workspaces',
                icon_name: 'briefcase',
                order: 10,
            },
            {
                id: 'p-empty',
                parent_id: null,
                key: 'insights',
                title: 'Insights',
                url: null,
                icon_name: 'pie-chart',
                order: 30,
            },
        ];

        const items = buildSidebarNavItems(dbMenus, identity);

        expect(items.map((i) => ({ title: i.title, href: i.href }))).toEqual([
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Workspaces', href: '/workspaces' },
        ]);
        expect(items[1].children).toBeUndefined();
    });

    it('promotes orphan children and filters out global/settings routes', () => {
        const dbMenus: DBMenuItem[] = [
            {
                id: 'orphan-1',
                parent_id: 'missing-parent',
                key: 'reports.projects',
                title: 'Project Report',
                url: '/reports/projects',
                icon_name: 'pie-chart',
                order: 10,
            },
            {
                id: 'settings-1',
                parent_id: null,
                key: 'settings',
                title: 'Settings',
                url: '/settings',
                icon_name: 'settings',
                order: 99,
            },
            {
                id: 'chat-dup',
                parent_id: null,
                key: 'chat',
                title: 'Live Chat',
                url: '/chat',
                icon_name: 'chat',
                order: 50,
            },
        ];

        const items = buildSidebarNavItems(dbMenus, identity);

        expect(items.map((i) => i.href)).toEqual([
            '/dashboard',
            '/reports/projects',
        ]);
    });
});
