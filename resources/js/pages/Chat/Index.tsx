import { Head, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    Briefcase,
    FolderKanban,
    MessageSquarePlus,
    MessagesSquare,
    Search,
    User,
    Users,
} from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTranslate } from '@/hooks/useTranslate';
import {
    ChatThread,
    formatShortTime,
} from '@/modules/Chat/components/ChatThread';
import { NewChatDialog } from '@/modules/Chat/components/NewChatDialog';
import {
    useChatRoom,
    useChatRooms,
    useMarkRoomRead,
} from '@/modules/Chat/hooks/useChat';
import type { ChatRoom, ChatRoomType } from '@/modules/Chat/types';

type FilterTab = 'all' | ChatRoomType;

function RoomIcon({ type }: { type: ChatRoomType }) {
    if (type === 'workspace') return <Briefcase className="h-4 w-4" />;
    if (type === 'project') return <FolderKanban className="h-4 w-4" />;
    return <User className="h-4 w-4" />;
}

export default function ChatIndex() {
    const { t } = useTranslate();
    const { auth } = usePage().props as unknown as {
        auth?: { user?: { id: number; name: string } };
    };
    const currentUser = auth?.user ?? null;

    const [selectedRoomId, setSelectedRoomId] = useState<string | null>(null);
    const [activeFilter, setActiveFilter] = useState<FilterTab>('all');
    const [search, setSearch] = useState('');
    const [newChatOpen, setNewChatOpen] = useState(false);

    const { data: rooms = [], isLoading: loadingRooms } = useChatRooms(
        currentUser?.id,
    );
    const {
        messages,
        hasMore,
        loadOlder,
        isFetchingOlder,
        isLoading: loadingMessages,
        onlineUsers,
        typingUser,
        notifyTyping,
    } = useChatRoom(selectedRoomId, currentUser);

    const markRoomRead = useMarkRoomRead();

    const selectedRoom: ChatRoom | null = useMemo(
        () => rooms.find((r) => r.id === selectedRoomId) ?? null,
        [rooms, selectedRoomId],
    );

    const filteredRooms = useMemo(() => {
        const q = search.trim().toLowerCase();
        return rooms.filter((room) => {
            if (activeFilter !== 'all' && room.type !== activeFilter) {
                return false;
            }
            if (!q) return true;
            return (
                room.name.toLowerCase().includes(q) ||
                room.subtitle.toLowerCase().includes(q) ||
                (room.last_message?.message ?? '').toLowerCase().includes(q)
            );
        });
    }, [rooms, activeFilter, search]);

    useEffect(() => {
        if (!selectedRoomId) return;
        const room = rooms.find((r) => r.id === selectedRoomId);
        if (room && room.unread_count > 0 && !markRoomRead.isPending) {
            markRoomRead.mutate(selectedRoomId);
        }
    }, [selectedRoomId, rooms]);

    const handleRoomReady = (room: ChatRoom) => {
        setSelectedRoomId(room.id);
    };

    const filters: { key: FilterTab; label: string }[] = [
        { key: 'all', label: t('All') },
        { key: 'direct', label: t('Direct') },
        { key: 'workspace', label: t('Workspace') },
        { key: 'project', label: t('Project') },
    ];

    return (
        <>
            <Head title={t('Live Chat')} />

            <div className="bg-card flex h-[calc(100vh-4rem)] overflow-hidden rounded-lg border">
                {/* Panel kiri: daftar room */}
                <aside
                    className={`flex w-full flex-col border-r md:w-80 lg:w-96 ${
                        selectedRoomId ? 'hidden md:flex' : 'flex'
                    }`}
                >
                    <div className="flex items-center justify-between border-b px-4 py-3">
                        <h1 className="text-base font-semibold">
                            {t('Live Chat')}
                        </h1>
                        <Button
                            size="sm"
                            onClick={() => setNewChatOpen(true)}
                            data-testid="new-chat-button"
                        >
                            <MessageSquarePlus className="mr-1.5 h-4 w-4" />
                            {t('New Chat')}
                        </Button>
                    </div>

                    <div className="space-y-2 border-b p-3">
                        <div className="relative">
                            <Search className="text-muted-foreground absolute top-2.5 left-3 h-4 w-4" />
                            <Input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder={t('Search conversations...')}
                                className="pl-9"
                            />
                        </div>
                        <div className="flex gap-1 overflow-x-auto">
                            {filters.map((f) => (
                                <Button
                                    key={f.key}
                                    type="button"
                                    size="sm"
                                    variant={
                                        activeFilter === f.key
                                            ? 'default'
                                            : 'ghost'
                                    }
                                    className="h-7 px-2.5 text-xs"
                                    onClick={() => setActiveFilter(f.key)}
                                >
                                    {f.label}
                                </Button>
                            ))}
                        </div>
                    </div>

                    <div className="flex-1 divide-y overflow-y-auto">
                        {loadingRooms ? (
                            <p className="text-muted-foreground p-6 text-center text-sm">
                                Loading...
                            </p>
                        ) : filteredRooms.length === 0 ? (
                            <p className="text-muted-foreground p-6 text-center text-sm">
                                {t('No conversations yet')}
                            </p>
                        ) : (
                            filteredRooms.map((room) => {
                                const isActive = room.id === selectedRoomId;
                                return (
                                    <button
                                        key={room.id}
                                        type="button"
                                        onClick={() =>
                                            setSelectedRoomId(room.id)
                                        }
                                        className={`hover:bg-muted/60 flex w-full items-start gap-3 px-4 py-3 text-left transition-colors ${
                                            isActive ? 'bg-muted' : ''
                                        }`}
                                    >
                                        <div className="bg-primary/10 text-primary mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-full">
                                            <RoomIcon type={room.type} />
                                        </div>
                                        <div className="min-w-0 flex-1">
                                            <div className="flex items-center justify-between gap-2">
                                                <span className="truncate text-sm font-medium">
                                                    {room.name}
                                                </span>
                                                <span className="text-muted-foreground shrink-0 text-[11px]">
                                                    {formatShortTime(
                                                        room.last_message
                                                            ?.created_at ??
                                                            room.updated_at,
                                                    )}
                                                </span>
                                            </div>
                                            <div className="mt-0.5 flex items-center justify-between gap-2">
                                                <p className="text-muted-foreground truncate text-xs">
                                                    {room.last_message
                                                        ? `${room.last_message.sender_name}: ${room.last_message.message}`
                                                        : room.subtitle}
                                                </p>
                                                {room.unread_count > 0 && (
                                                    <Badge
                                                        variant="default"
                                                        className="h-5 min-w-5 shrink-0 justify-center px-1.5 text-[11px]"
                                                    >
                                                        {room.unread_count}
                                                    </Badge>
                                                )}
                                            </div>
                                        </div>
                                    </button>
                                );
                            })
                        )}
                    </div>
                </aside>

                {/* Panel kanan: area pesan */}
                <section
                    className={`flex flex-1 flex-col ${
                        selectedRoomId ? 'flex' : 'hidden md:flex'
                    }`}
                >
                    {!selectedRoom ? (
                        <div className="text-muted-foreground flex flex-1 flex-col items-center justify-center gap-2 p-6 text-center">
                            <MessagesSquare className="h-10 w-10 opacity-40" />
                            <p className="text-sm">
                                {t('Select a conversation or start a new chat')}
                            </p>
                        </div>
                    ) : (
                        <>
                            <header className="flex items-center justify-between border-b px-4 py-3">
                                <div className="flex min-w-0 items-center gap-2.5">
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        className="md:hidden"
                                        onClick={() => setSelectedRoomId(null)}
                                        aria-label="Back"
                                    >
                                        <ArrowLeft className="h-4 w-4" />
                                    </Button>
                                    <div className="bg-primary/10 text-primary flex h-9 w-9 shrink-0 items-center justify-center rounded-full">
                                        <RoomIcon type={selectedRoom.type} />
                                    </div>
                                    <div className="min-w-0">
                                        <h2 className="truncate text-sm font-semibold">
                                            {selectedRoom.name}
                                        </h2>
                                        <p className="text-muted-foreground truncate text-xs">
                                            {selectedRoom.subtitle}
                                        </p>
                                    </div>
                                </div>

                                <div
                                    className="text-muted-foreground flex shrink-0 items-center gap-1.5 text-xs"
                                    title={onlineUsers
                                        .map((u) => u.name)
                                        .join(', ')}
                                >
                                    <span className="inline-block h-2 w-2 rounded-full bg-emerald-500" />
                                    <Users className="h-3.5 w-3.5" />
                                    <span>
                                        {onlineUsers.length} {t('online')}
                                    </span>
                                </div>
                            </header>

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
                            />
                        </>
                    )}
                </section>
            </div>

            <NewChatDialog
                open={newChatOpen}
                onOpenChange={setNewChatOpen}
                onRoomReady={handleRoomReady}
            />
        </>
    );
}
