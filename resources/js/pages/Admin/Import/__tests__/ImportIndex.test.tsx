import { render, screen } from '@testing-library/react';
import { describe, it, expect, vi } from 'vitest';
import '@testing-library/jest-dom/vitest';
import ImportIndex from '../Index';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    router: { reload: vi.fn() },
    useForm: (initial: Record<string, unknown>) => ({
        data: initial,
        setData: vi.fn(),
        post: vi.fn(),
        processing: false,
        errors: {},
        reset: vi.fn(),
    }),
}));

vi.mock('@/hooks/useTranslate', () => ({
    useTranslate: () => ({ t: (k: string) => k, locale: 'en' }),
}));

vi.mock('@/modules/Workload/Workspaces/hooks/useWorkspaces', () => ({
    useGetWorkspaces: () => ({
        data: [{ id: 'ws-1', name: 'Gradakan' }],
        isLoading: false,
    }),
}));

describe('ImportIndex', () => {
    it('disables submit until file and workspace are provided and renders import history', () => {
        render(
            <ImportIndex
                importLogs={[
                    {
                        id: 'log-1',
                        filename: 'tasks.csv',
                        type: 'issues',
                        status: 'COMPLETED',
                        total_rows: 10,
                        success_count: 10,
                        skipped_count: 0,
                        errors: [],
                        created_at: '2026-12-01T10:00:00Z',
                        user_name: 'Admin',
                    },
                ]}
            />,
        );

        expect(screen.getByText('Import Workload Data')).toBeInTheDocument();
        expect(
            screen.getByRole('button', { name: 'Import Data' }),
        ).toBeDisabled();
        expect(screen.getByText('tasks.csv')).toBeInTheDocument();
    });
});
