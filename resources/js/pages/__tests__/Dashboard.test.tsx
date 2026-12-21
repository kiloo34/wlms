import { render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { describe, it, expect, vi } from 'vitest';
import '@testing-library/jest-dom/vitest';
import Dashboard from '../dashboard';

vi.mock('@inertiajs/react', () => ({
    Deferred: ({ children }: { children: ReactNode }) => <>{children}</>,
    Head: () => null,
    Link: ({
        href,
        children,
        prefetch: _prefetch,
        ...rest
    }: {
        href: string;
        children: ReactNode;
        prefetch?: boolean;
    }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
    router: { visit: vi.fn() },
    usePage: () => ({
        props: {
            auth: { user: { name: 'Budi', permissions: ['*'] } },
            stats: {
                active_projects: 4,
                total_issues: 20,
                completed_issues: 10,
                completion_rate: 50,
                my_open_tasks: 3,
                overdue_tasks: 1,
            },
            my_tasks: [],
            recent_activities: [],
        },
    }),
}));

vi.mock('@/hooks/useTranslate', () => ({
    useTranslate: () => ({ t: (k: string) => k, locale: 'en' }),
}));

describe('Dashboard', () => {
    it('renders stat cards, progress bar, and accessible task filter tabs from Inertia props', () => {
        render(<Dashboard />);

        expect(screen.getByText('4')).toBeInTheDocument();
        expect(screen.getByText('50%')).toBeInTheDocument();
        expect(screen.getByText('3')).toBeInTheDocument();
        expect(screen.getByText('1')).toBeInTheDocument();
        expect(screen.getByRole('progressbar')).toHaveAttribute(
            'aria-valuenow',
            '50',
        );
        expect(screen.getByRole('tablist')).toBeInTheDocument();
    });
});
