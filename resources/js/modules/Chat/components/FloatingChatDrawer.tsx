import { Link, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    Maximize2,
    MessageSquare,
    MessageSquarePlus,
    Minus,
    Users,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTranslate } from '@/hooks/useTranslate';
import {
    useAutoMarkRoomRead,
    useChatRoom,
    useChatRooms,
} from '../hooks/useChat';
import type { ChatRoom } from '../types';
import { ChatRoomListItem } from './ChatRoomListItem';
import { ChatThread } from './ChatThread';
import { NewChatDialog } from './NewChatDialog';

export function FloatingChatDrawer() {
    const { t } = useTranslate();
    const page = usePage();
    const currentUrl = typeof page?.url === 'string' ? page.url : '';
    const props = (page?.props ?? {}) as {
        auth?: { user?: { id: number; name: string } };
    };
    const currentUser = props.auth?.user ?? null;

    const [open, setOpen] = useState(false);
    const [selectedRoomId, setSelectedRoomId] = useState<string | null>(null);
    const [newChatOpen, setNewChatOpen] = useState(false);

    const isHiddenRoute = currentUrl.startsWith('/chat');
    const isEnabled = !!currentUser?.id && !isHiddenRoute;

    const { data: rooms = [], isLoading: loadingRooms } = useChatRooms(
        isEnabled ? currentUser.id : undefined,
    );

    const activeRoomId = open && isEnabled ? selectedRoomId : null;
    const {
        messages,
        hasMore,
        loadOlder,
        isFetchingOlder,
        isLoading: loadingMessages,
        onlineUsers,
        typingUser,
        notifyTyping,
    } = useChatRoom(activeRoomId, currentUser);

    const selectedRoom: ChatRoom | null = useMemo(
        () => rooms.find((r) => r.id === selectedRoomId) ?? null,
        [rooms, selectedRoomId],
    );

    const totalUnread = useMemo(
        () => rooms.reduce((sum, r) => sum + (r.unread_count || 0), 0),
        [rooms],
    );

    useAutoMarkRoomRead(activeRoomId, rooms);

    if (!isEnabled) {
        return null;
    }

    return (
        <>
            {!open ? (
                <Button
                    type="button"
                    onClick={() => setOpen(true)}
                    className="fixed right-4 bottom-4 z-40 h-11 gap-2 rounded-full px-4 shadow-lg"
                    data-testid="floating-chat-trigger"
                >
                    <MessageSquare className="h-4 w-4" />
                    <span className="text-sm font-medium">
                        {t('Live Chat')}
                    </span>
                    {totalUnread > 0 && (
                        <Badge
                            variant="destructive"
                            className="h-5 min-w-5 justify-center px-1.5 text-[11px]"
                        >
                            {totalUnread}
                        </Badge>
                    )}
                </Button>
            ) : (
                <div
                    className="bg-card fixed right-4 bottom-4 z-40 flex h-[520px] w-[calc(100vw-2rem)] flex-col overflow-hidden rounded-xl border shadow-xl sm:w-[380px]"
                    data-testid="floating-chat-drawer"
                >
                    <header className="flex items-center justify-between border-b px-3 py-2.5">
                        <div className="flex min-w-0 items-center gap-2">
                            {selectedRoom && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    className="h-7 w-7"
                                    onClick={() => setSelectedRoomId(null)}
                                    aria-label="Back"
                                >
                                    <ArrowLeft className="h-4 w-4" />
                                </Button>
                            )}
                            <div className="min-w-0">
                                <p className="truncate text-sm font-semibold">
                                    {selectedRoom
                                        ? selectedRoom.name
                                        : t('Live Chat')}
                                </p>
                                {selectedRoom && (
                                    <p className="text-muted-foreground flex items-center gap-1 text-[11px]">
                                        <Users className="h-3 w-3" />
                                        {onlineUsers.length} {t('online')}
                                    </p>
                                )}
                            </div>
                        </div>

                        <div className="flex items-center gap-1">
                            {!selectedRoom && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    className="h-7 w-7"
                                    onClick={() => setNewChatOpen(true)}
                                    title={t('New Chat')}
                                    aria-label={t('New Chat')}
                                >
                                    <MessageSquarePlus className="h-4 w-4" />
                                </Button>
                            )}
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                className="h-7 w-7"
                                asChild
                                title={t('Open full view')}
                            >
                                <Link
                                    href="/chat"
                                    aria-label={t('Open full view')}
                                >
                                    <Maximize2 className="h-3.5 w-3.5" />
                                </Link>
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                className="h-7 w-7"
                                onClick={() => setOpen(false)}
                                title={t('Minimize')}
                                aria-label={t('Minimize')}
                            >
                                <Minus className="h-4 w-4" />
                            </Button>
                        </div>
                    </header>

                    {selectedRoom ? (
                        <ChatThread
                            roomId={selectedRoom.id}
                            currentUser={currentUser}
                            messages={messages}
                            isLoading={loadingMessages}
                            hasMore={hasMore}
                            isFetchingOlder={isFetchingOlder}
                            onLoadOlder={loadOlder}
                            typingUser={typingUser}
                            onNotifyTyping={notifyTyping}
                            peerLastReadAt={selectedRoom.peer_last_read_at}
                            compact
                        />
                    ) : (
                        <div className="flex-1 divide-y overflow-y-auto">
                            {loadingRooms ? (
                                <p className="text-muted-foreground p-6 text-center text-sm">
                                    Loading...
                                </p>
                            ) : rooms.length === 0 ? (
                                <p className="text-muted-foreground p-6 text-center text-sm">
                                    {t('No conversations yet')}
                                </p>
                            ) : (
                                rooms.map((room) => (
                                    <ChatRoomListItem
                                        key={room.id}
                                        room={room}
                                        compact
                                        onSelect={setSelectedRoomId}
                                    />
                                ))
                            )}
                        </div>
                    )}
                </div>
            )}

            <NewChatDialog
                open={newChatOpen}
                onOpenChange={setNewChatOpen}
                onRoomReady={(room) => setSelectedRoomId(room.id)}
            />
        </>
    );
}
