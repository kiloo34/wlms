import { render, screen } from '@testing-library/react';
import { describe, it, expect, vi } from 'vitest';
import '@testing-library/jest-dom/vitest';
import type { ReactNode } from 'react';
import SettingsLayout from '../layout';

const mockUsePage = vi.fn();

vi.mock('@inertiajs/react', () => ({
    Link: ({
        href,
        className,
        children,
    }: {
        href: string | { url: string };
        className?: string;
        children: ReactNode;
    }) => (
        <a
            href={typeof href === 'string' ? href : href.url}
            className={className}
        >
            {children}
        </a>
    ),
    usePage: () => mockUsePage(),
}));

vi.mock('@/hooks/use-current-url', () => ({
    useCurrentUrl: () => ({
        isCurrentOrParentUrl: (href: string | { url: string }) => {
            const url = typeof href === 'string' ? href : href.url;
            return url === '/settings/rbac';
        },
    }),
}));

vi.mock('@/routes/appearance', () => ({ edit: () => '/settings/appearance' }));
vi.mock('@/routes/profile', () => ({ edit: () => '/settings/profile' }));
vi.mock('@/routes/security', () => ({ edit: () => '/settings/security' }));
vi.mock('@/routes/rbac', () => ({ index: () => '/settings/rbac' }));
vi.mock('@/routes/organization', () => ({
    index: () => '/settings/organization',
}));
vi.mock('@/routes/workflows', () => ({ index: () => '/settings/workflows' }));

describe('SettingsLayout', () => {
    it('renders Personal and Company navigation groups for superadmin and highlights active item', () => {
        mockUsePage.mockReturnValue({
            props: { auth: { user: { permissions: ['*'] } } },
        });

        render(
            <SettingsLayout>
                <div>Settings Child Content</div>
            </SettingsLayout>,
        );

        expect(screen.getByText('Settings')).toBeInTheDocument();
        expect(screen.getByText('Personal')).toBeInTheDocument();
        expect(screen.getByText('Company')).toBeInTheDocument();
        expect(screen.getByText('Settings Child Content')).toBeInTheDocument();

        const usersLink = screen.getByRole('link', { name: 'Users' });
        expect(usersLink).toHaveClass('bg-muted');
    });

    it('hides Company navigation group for non-superadmin users', () => {
        mockUsePage.mockReturnValue({
            props: { auth: { user: { permissions: ['issues:view'] } } },
        });

        render(
            <SettingsLayout>
                <div>Profile Body</div>
            </SettingsLayout>,
        );

        expect(screen.getByText('Personal')).toBeInTheDocument();
        expect(screen.queryByText('Company')).not.toBeInTheDocument();
    });
});
