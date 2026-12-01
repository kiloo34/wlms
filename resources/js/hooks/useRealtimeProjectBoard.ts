import { useEffect } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { initEcho } from '@/lib/echo';

/**
 * Subscribe ke private-project.{projectId} untuk menyegarkan board/issues
 * secara real-time saat kartu dipindah atau di-assign di tab pengguna lain.
 */
export function useRealtimeProjectBoard(projectId: string | null | undefined) {
    const queryClient = useQueryClient();

    useEffect(() => {
        if (!projectId) return;

        const echo = initEcho();
        if (!echo) return;

        const channelName = `project.${projectId}`;
        const channel = echo.private(channelName);

        channel.listen('.project.board.updated', () => {
            queryClient.invalidateQueries({
                queryKey: ['projects', projectId, 'issues'],
            });
            queryClient.invalidateQueries({
                queryKey: ['board', projectId],
            });
            queryClient.invalidateQueries({
                queryKey: ['projects', projectId, 'activity'],
            });
            queryClient.invalidateQueries({
                queryKey: ['sprints'],
            });
        });

        return () => {
            echo.leave(channelName);
        };
    }, [projectId, queryClient]);
}
