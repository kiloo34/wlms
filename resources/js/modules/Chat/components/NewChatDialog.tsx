import { useEffect, useMemo, useState } from 'react';
import { Search } from 'lucide-react';
import { toast } from 'sonner';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useTranslate } from '@/hooks/useTranslate';
import {
    useChatContexts,
    useChatUsers,
    useOpenContextChat,
    useStartDirectChat,
} from '../hooks/useChat';
import { RoomAvatar } from './ChatRoomListItem';
import type { ChatRoom } from '../types';

type NewChatTab = 'direct' | 'workspaces' | 'projects';

interface NewChatDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onRoomReady: (room: ChatRoom) => void;
    initialTab?: NewChatTab;
}

export function NewChatDialog({
    open,
    onOpenChange,
    onRoomReady,
    initialTab = 'direct',
}: NewChatDialogProps) {
    const { t } = useTranslate();
    const [search, setSearch] = useState('');
    const [tab, setTab] = useState<NewChatTab>(initialTab);

    useEffect(() => {
        if (open) {
            setTab(initialTab);
        }
    }, [open, initialTab]);

    const { data: users = [], isLoading: loadingUsers } = useChatUsers(open);
    const { data: contexts, isLoading: loadingContexts } =
        useChatContexts(open);
    const startDirect = useStartDirectChat();
    const openContext = useOpenContextChat();

    const q = search.trim().toLowerCase();

    const filteredUsers = useMemo(
        () =>
            users.filter(
                (u) =>
                    !q ||
                    u.name.toLowerCase().includes(q) ||
                    u.email.toLowerCase().includes(q) ||
                    (u.org_unit_name ?? '').toLowerCase().includes(q),
            ),
        [users, q],
    );

    const filteredWorkspaces = useMemo(
        () =>
            (contexts?.workspaces ?? []).filter(
                (w) => !q || w.name.toLowerCase().includes(q),
            ),
        [contexts?.workspaces, q],
    );

    const filteredProjects = useMemo(
        () =>
            (contexts?.projects ?? []).filter(
                (p) =>
                    !q ||
                    p.name.toLowerCase().includes(q) ||
                    p.key.toLowerCase().includes(q),
            ),
        [contexts?.projects, q],
    );

    const handleDirect = async (targetUserId: number) => {
        try {
            const room = await startDirect.mutateAsync(targetUserId);
            onRoomReady(room);
            onOpenChange(false);
        } catch {
            toast.error('Gagal memulai obrolan langsung');
        }
    };

    const handleContext = async (
        type: 'workspace' | 'project',
        contextId: string,
    ) => {
        try {
            const room = await openContext.mutateAsync({
                type,
                context_id: contextId,
            });
            onRoomReady(room);
            onOpenChange(false);
        } catch {
            toast.error('Gagal membuka ruang obrolan');
        }
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="overflow-hidden sm:max-w-[520px]">
                <DialogHeader className="min-w-0">
                    <DialogTitle>{t('New Chat')}</DialogTitle>
                    <DialogDescription>
                        {t('Start a conversation')}
                    </DialogDescription>
                </DialogHeader>

                <div className="relative min-w-0">
                    <Search
                        className="text-muted-foreground absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2"
                        strokeWidth={1.5}
                    />
                    <Input
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder={t('Search people')}
                        className="pl-9"
                    />
                </div>

                <Tabs
                    value={tab}
                    onValueChange={(v) => setTab(v as NewChatTab)}
                    className="w-full min-w-0"
                >
                    <TabsList className="grid w-full grid-cols-3">
                        <TabsTrigger value="direct">
                            {t('Colleagues')}
                        </TabsTrigger>
                        <TabsTrigger value="workspaces">
                            {t('Workspaces')}
                        </TabsTrigger>
                        <TabsTrigger value="projects">
                            {t('Projects')}
                        </TabsTrigger>
                    </TabsList>

                    <TabsContent
                        value="direct"
                        className="mt-3 max-h-72 min-w-0 space-y-1 overflow-x-hidden overflow-y-auto pr-1"
                    >
                        {loadingUsers ? (
                            <p className="text-muted-foreground py-6 text-center text-sm">
                                Loading
                            </p>
                        ) : filteredUsers.length === 0 ? (
                            <p className="text-muted-foreground py-6 text-center text-sm">
                                {t('No users found')}
                            </p>
                        ) : (
                            filteredUsers.map((person) => (
                                <button
                                    key={person.id}
                                    type="button"
                                    disabled={startDirect.isPending}
                                    onClick={() => handleDirect(person.id)}
                                    className="hover:bg-muted/70 flex w-full min-w-0 items-center gap-3 overflow-hidden rounded-lg px-3 py-2 text-left transition-colors duration-150"
                                >
                                    <RoomAvatar
                                        type="direct"
                                        name={person.name}
                                    />
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate text-sm font-medium">
                                            {person.name}
                                        </p>
                                        <p className="text-muted-foreground truncate text-xs">
                                            {person.org_unit_name ||
                                                person.email}
                                        </p>
                                    </div>
                                </button>
                            ))
                        )}
                    </TabsContent>

                    <TabsContent
                        value="workspaces"
                        className="mt-3 max-h-72 min-w-0 space-y-1 overflow-x-hidden overflow-y-auto pr-1"
                    >
                        {loadingContexts ? (
                            <p className="text-muted-foreground py-6 text-center text-sm">
                                Loading
                            </p>
                        ) : filteredWorkspaces.length === 0 ? (
                            <p className="text-muted-foreground py-6 text-center text-sm">
                                {t('No workspaces available')}
                            </p>
                        ) : (
                            filteredWorkspaces.map((ws) => (
                                <button
                                    key={ws.id}
                                    type="button"
                                    disabled={openContext.isPending}
                                    onClick={() =>
                                        handleContext('workspace', ws.id)
                                    }
                                    className="hover:bg-muted/70 flex w-full min-w-0 items-center gap-3 overflow-hidden rounded-lg px-3 py-2 text-left transition-colors duration-150"
                                >
                                    <RoomAvatar
                                        type="workspace"
                                        name={ws.name}
                                    />
                                    <span className="min-w-0 flex-1 truncate text-sm font-medium">
                                        {ws.name}
                                    </span>
                                </button>
                            ))
                        )}
                    </TabsContent>

                    <TabsContent
                        value="projects"
                        className="mt-3 max-h-72 min-w-0 space-y-1 overflow-x-hidden overflow-y-auto pr-1"
                    >
                        {loadingContexts ? (
                            <p className="text-muted-foreground py-6 text-center text-sm">
                                Loading
                            </p>
                        ) : filteredProjects.length === 0 ? (
                            <p className="text-muted-foreground py-6 text-center text-sm">
                                {t('No projects available')}
                            </p>
                        ) : (
                            filteredProjects.map((proj) => (
                                <button
                                    key={proj.id}
                                    type="button"
                                    disabled={openContext.isPending}
                                    onClick={() =>
                                        handleContext('project', proj.id)
                                    }
                                    className="hover:bg-muted/70 flex w-full min-w-0 items-center gap-3 overflow-hidden rounded-lg px-3 py-2 text-left transition-colors duration-150"
                                >
                                    <RoomAvatar
                                        type="project"
                                        name={proj.name}
                                    />
                                    <div className="flex min-w-0 flex-1 items-baseline gap-2">
                                        <span className="text-muted-foreground shrink-0 font-mono text-xs">
                                            {proj.key}
                                        </span>
                                        <span className="truncate text-sm font-medium">
                                            {proj.name}
                                        </span>
                                    </div>
                                </button>
                            ))
                        )}
                    </TabsContent>
                </Tabs>
            </DialogContent>
        </Dialog>
    );
}
