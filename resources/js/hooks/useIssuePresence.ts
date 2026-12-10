import { useEffect, useState } from 'react';
import { initEcho } from '@/lib/echo';

export interface PresenceViewer {
    id: number;
    name: string;
}

/**
 * Subscribe ke presence-issue.presence.{issueId} untuk menampilkan
 * siapa saja yang sedang membuka issue yang sama.
 */
export function useIssuePresence(issueId: string | null | undefined) {
    const [viewers, setViewers] = useState<PresenceViewer[]>([]);

    useEffect(() => {
        if (!issueId) {
            setViewers([]);
            return;
        }

        const echo = initEcho();
        if (!echo) return;

        const channelName = `issue.presence.${issueId}`;

        echo.join(channelName)
            .here((users: PresenceViewer[]) => {
                setViewers(users);
            })
            .joining((user: PresenceViewer) => {
                setViewers((prev) =>
                    prev.some((v) => v.id === user.id) ? prev : [...prev, user],
                );
            })
            .leaving((user: PresenceViewer) => {
                setViewers((prev) => prev.filter((v) => v.id !== user.id));
            });

        return () => {
            echo.leave(channelName);
            setViewers([]);
        };
    }, [issueId]);

    return { viewers };
}
