import { renderHook, act } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { describe, it, expect, vi, beforeEach } from 'vitest';
import type { ReactNode } from 'react';
import { useRealtimeProjectBoard } from '../useRealtimeProjectBoard';
import { useIssuePresence } from '../useIssuePresence';

const listenHandlers: Record<string, () => void> = {};
let hereCb: ((users: { id: number; name: string }[]) => void) | null = null;
let joiningCb: ((user: { id: number; name: string }) => void) | null = null;
let leavingCb: ((user: { id: number; name: string }) => void) | null = null;

const mockLeave = vi.fn();
const mockPrivate = vi.fn(() => ({
    listen: (event: string, cb: () => void) => {
        listenHandlers[event] = cb;
    },
}));
const mockJoin = vi.fn(() => {
    const channel = {
        here: (cb: (users: { id: number; name: string }[]) => void) => {
            hereCb = cb;
            return channel;
        },
        joining: (cb: (user: { id: number; name: string }) => void) => {
            joiningCb = cb;
            return channel;
        },
        leaving: (cb: (user: { id: number; name: string }) => void) => {
            leavingCb = cb;
            return channel;
        },
    };
    return channel;
});

vi.mock('@/lib/echo', () => ({
    initEcho: () => ({
        private: mockPrivate,
        join: mockJoin,
        leave: mockLeave,
    }),
}));

describe('Realtime Echo Hooks', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        Object.keys(listenHandlers).forEach((k) => delete listenHandlers[k]);
        hereCb = null;
        joiningCb = null;
        leavingCb = null;
    });

    it('useRealtimeProjectBoard invalidates project queries on board update and leaves on unmount', () => {
        const queryClient = new QueryClient();
        const invalidateSpy = vi.spyOn(queryClient, 'invalidateQueries');
        const wrapper = ({ children }: { children: ReactNode }) => (
            <QueryClientProvider client={queryClient}>
                {children}
            </QueryClientProvider>
        );

        const { unmount } = renderHook(
            () => useRealtimeProjectBoard('proj-123'),
            { wrapper },
        );

        expect(mockPrivate).toHaveBeenCalledWith('project.proj-123');
        expect(listenHandlers['.project.board.updated']).toBeTypeOf('function');

        act(() => {
            listenHandlers['.project.board.updated']();
        });

        expect(invalidateSpy).toHaveBeenCalledWith({
            queryKey: ['projects', 'proj-123', 'issues'],
        });
        expect(invalidateSpy).toHaveBeenCalledWith({
            queryKey: ['board', 'proj-123'],
        });

        unmount();
        expect(mockLeave).toHaveBeenCalledWith('project.proj-123');
    });

    it('useIssuePresence tracks viewers joining/leaving and leaves cleanly on unmount', () => {
        const { result, unmount } = renderHook(() =>
            useIssuePresence('issue-456'),
        );

        expect(mockJoin).toHaveBeenCalledWith('issue.presence.issue-456');

        act(() => {
            hereCb?.([{ id: 1, name: 'Budi' }]);
        });
        expect(result.current.viewers).toEqual([{ id: 1, name: 'Budi' }]);

        act(() => {
            joiningCb?.({ id: 2, name: 'Siti' });
        });
        expect(result.current.viewers).toEqual([
            { id: 1, name: 'Budi' },
            { id: 2, name: 'Siti' },
        ]);

        act(() => {
            leavingCb?.({ id: 1, name: 'Budi' });
        });
        expect(result.current.viewers).toEqual([{ id: 2, name: 'Siti' }]);

        unmount();
        expect(mockLeave).toHaveBeenCalledWith('issue.presence.issue-456');
    });
});
