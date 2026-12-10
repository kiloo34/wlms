import { useMemo, useState } from 'react';
import { Briefcase, FolderKanban, Search, User } from 'lucide-react';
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
import type { ChatRoom } from '../types';

interface NewChatDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onRoomReady: (room: ChatRoom) => void;
}

export function NewChatDialog({
    open,
    onOpenChange,
    onRoomReady,
}: NewChatDialogProps) {
    const { t } = useTranslate();
    const [search, setSearch] = useState('');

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
            toast.error('Gagal memulai obrolan langsung.');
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
            toast.error('Gagal membuka ruang obrolan.');
        }
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-[480px]">
                <DialogHeader>
                    <DialogTitle>{t('New Chat')}</DialogTitle>
                    <DialogDescription>
                        {t('Start a conversation')}
                    </DialogDescription>
                </DialogHeader>

                <div className="relative">
                    <Search className="text-muted-foreground absolute top-2.5 left-3 h-4 w-4" />
                    <Input
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder={t('Search people...')}
                        className="pl-9"
                    />
                </div>

                <Tabs defaultValue="direct" className="w-full">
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
                        className="mt-3 max-h-72 space-y-1 overflow-y-auto"
                    >
                        {loadingUsers ? (
                            <p className="text-muted-foreground py-6 text-center text-sm">
                                Loading...
                            </p>
                        ) : filteredUsers.length === 0 ? (
                            <p className="text-muted-foreground py-6 text-center text-sm">
                                {t('No user found.')}
                            </p>
                        ) : (
                            filteredUsers.map((person) => (
                                <button
                                    key={person.id}
                                    type="button"
                                    disabled={startDirect.isPending}
                                    onClick={() => handleDirect(person.id)}
                                    className="hover:bg-muted flex w-full items-center gap-3 rounded-md px-3 py-2 text-left transition-colors"
                                >
                                    <div className="bg-primary/10 text-primary flex h-8 w-8 shrink-0 items-center justify-center rounded-full">
                                        <User className="h-4 w-4" />
                                    </div>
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
                        className="mt-3 max-h-72 space-y-1 overflow-y-auto"
                    >
                        {loadingContexts ? (
                            <p className="text-muted-foreground py-6 text-center text-sm">
                                Loading...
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
                                    className="hover:bg-muted flex w-full items-center gap-3 rounded-md px-3 py-2 text-left transition-colors"
                                >
                                    <div className="bg-primary/10 text-primary flex h-8 w-8 shrink-0 items-center justify-center rounded-full">
                                        <Briefcase className="h-4 w-4" />
                                    </div>
                                    <span className="truncate text-sm font-medium">
                                        {ws.name}
                                    </span>
                                </button>
                            ))
                        )}
                    </TabsContent>

                    <TabsContent
                        value="projects"
                        className="mt-3 max-h-72 space-y-1 overflow-y-auto"
                    >
                        {loadingContexts ? (
                            <p className="text-muted-foreground py-6 text-center text-sm">
                                Loading...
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
                                    className="hover:bg-muted flex w-full items-center gap-3 rounded-md px-3 py-2 text-left transition-colors"
                                >
                                    <div className="bg-primary/10 text-primary flex h-8 w-8 shrink-0 items-center justify-center rounded-full">
                                        <FolderKanban className="h-4 w-4" />
                                    </div>
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate text-sm font-medium">
                                            [{proj.key}] {proj.name}
                                        </p>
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
