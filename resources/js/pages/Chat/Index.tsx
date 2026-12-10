import { Head, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    Briefcase,
    ChevronRight,
    FolderKanban,
    MessageSquarePlus,
    MessagesSquare,
    Search,
    User,
    Users,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTranslate } from '@/hooks/useTranslate';
import {
    ChatRoomListItem,
    RoomAvatar,
} from '@/modules/Chat/components/ChatRoomListItem';
import { ChatThread } from '@/modules/Chat/components/ChatThread';
import { NewChatDialog } from '@/modules/Chat/components/NewChatDialog';
import {
    useAutoMarkRoomRead,
    useChatRoom,
    useChatRooms,
} from '@/modules/Chat/hooks/useChat';
import type { ChatRoom, ChatRoomType } from '@/modules/Chat/types';

type FilterTab = 'all' | ChatRoomType;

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
    const [newChatTab, setNewChatTab] = useState<
        'direct' | 'workspaces' | 'projects'
    >('direct');

    const openNewChatWithTab = (
        tab: 'direct' | 'workspaces' | 'projects' = 'direct',
    ) => {
        setNewChatTab(tab);
        setNewChatOpen(true);
    };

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

    useAutoMarkRoomRead(selectedRoomId, rooms);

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

            <div className="border-border/70 bg-muted/25 dark:bg-background flex h-[calc(100vh-4rem)] w-full overflow-hidden border-t">
                {/* Panel kiri: daftar room */}
                <aside
                    className={`border-border/70 bg-card flex w-full flex-col border-r md:w-80 lg:w-[344px] ${
                        selectedRoomId ? 'hidden md:flex' : 'flex'
                    }`}
                >
                    <div className="border-border/70 flex h-14 items-center justify-between border-b px-4">
                        <div className="flex items-center gap-2">
                            <h1 className="text-sm font-semibold">
                                {t('Live Chat')}
                            </h1>
                            {rooms.length > 0 && (
                                <span className="text-muted-foreground font-mono text-xs tabular-nums">
                                    {rooms.length}
                                </span>
                            )}
                        </div>
                        <Button
                            size="sm"
                            onClick={() => openNewChatWithTab('direct')}
                            className="h-8 bg-blue-600 text-white hover:bg-blue-700 dark:bg-blue-600 dark:hover:bg-blue-500"
                            data-testid="new-chat-button"
                        >
                            <MessageSquarePlus
                                className="mr-1.5 h-4 w-4"
                                strokeWidth={1.5}
                            />
                            {t('New Chat')}
                        </Button>
                    </div>

                    <div className="border-border/70 space-y-2.5 border-b p-3">
                        <div className="relative">
                            <Search
                                className="text-muted-foreground absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2"
                                strokeWidth={1.5}
                            />
                            <Input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder={t('Search conversations')}
                                className="border-border/70 bg-muted/40 focus-visible:bg-card h-9 pl-9"
                            />
                        </div>
                        <div className="flex items-center gap-1 overflow-x-auto">
                            {filters.map((f) => (
                                <button
                                    key={f.key}
                                    type="button"
                                    onClick={() => setActiveFilter(f.key)}
                                    className={`h-7 shrink-0 rounded-md px-2.5 text-xs font-medium whitespace-nowrap transition-colors duration-150 ${
                                        activeFilter === f.key
                                            ? 'bg-blue-50 text-blue-700 dark:bg-blue-950/60 dark:text-blue-300'
                                            : 'text-muted-foreground hover:bg-muted/60 hover:text-foreground'
                                    }`}
                                >
                                    {f.label}
                                </button>
                            ))}
                        </div>
                    </div>

                    <div className="divide-border/50 flex-1 divide-y overflow-y-auto">
                        {loadingRooms ? (
                            <p className="text-muted-foreground p-6 text-center text-sm">
                                Loading
                            </p>
                        ) : filteredRooms.length === 0 ? (
                            <div className="flex flex-col items-center gap-3 px-4 py-12 text-center">
                                <p className="text-muted-foreground text-sm">
                                    {t('No conversations yet')}
                                </p>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    className="h-8 text-xs"
                                    onClick={() => openNewChatWithTab('direct')}
                                >
                                    {t('Start a conversation')}
                                </Button>
                            </div>
                        ) : (
                            filteredRooms.map((room) => (
                                <ChatRoomListItem
                                    key={room.id}
                                    room={room}
                                    isActive={room.id === selectedRoomId}
                                    onSelect={setSelectedRoomId}
                                />
                            ))
                        )}
                    </div>
                </aside>

                {/* Panel kanan: area pesan */}
                <section
                    className={`bg-muted/25 dark:bg-background/60 flex flex-1 flex-col ${
                        selectedRoomId ? 'flex' : 'hidden md:flex'
                    }`}
                >
                    {!selectedRoom ? (
                        <div className="flex flex-1 items-center justify-center p-6">
                            <div className="border-border/70 bg-card w-full max-w-md rounded-2xl border p-6 shadow-xs">
                                <div className="flex items-start gap-3">
                                    <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-blue-600 dark:bg-blue-950/60 dark:text-blue-400">
                                        <MessagesSquare
                                            className="h-5 w-5"
                                            strokeWidth={1.5}
                                        />
                                    </div>
                                    <div className="min-w-0">
                                        <h2 className="text-sm font-semibold">
                                            {t('Live Chat')}
                                        </h2>
                                        <p className="text-muted-foreground mt-0.5 text-xs leading-5">
                                            {t(
                                                'Select a conversation or start a new chat',
                                            )}
                                        </p>
                                    </div>
                                </div>

                                <div className="bg-border/60 my-4 h-px" />

                                <div className="space-y-1.5">
                                    <button
                                        type="button"
                                        onClick={() =>
                                            openNewChatWithTab('direct')
                                        }
                                        className="hover:bg-muted/60 flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left transition-colors duration-150"
                                    >
                                        <div className="border-border/70 bg-muted/60 text-muted-foreground flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border">
                                            <User
                                                className="h-4 w-4"
                                                strokeWidth={1.5}
                                            />
                                        </div>
                                        <div className="min-w-0 flex-1">
                                            <p className="text-sm font-medium">
                                                {t('Direct message')}
                                            </p>
                                            <p className="text-muted-foreground text-xs">
                                                {t(
                                                    '1-on-1 discussion with colleagues',
                                                )}
                                            </p>
                                        </div>
                                        <ChevronRight
                                            className="text-muted-foreground h-4 w-4 shrink-0"
                                            strokeWidth={1.5}
                                        />
                                    </button>

                                    <button
                                        type="button"
                                        onClick={() =>
                                            openNewChatWithTab('workspaces')
                                        }
                                        className="hover:bg-muted/60 flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left transition-colors duration-150"
                                    >
                                        <div className="border-border/70 bg-muted/60 text-muted-foreground flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border">
                                            <Briefcase
                                                className="h-4 w-4"
                                                strokeWidth={1.5}
                                            />
                                        </div>
                                        <div className="min-w-0 flex-1">
                                            <p className="text-sm font-medium">
                                                {t('Workspace channel')}
                                            </p>
                                            <p className="text-muted-foreground text-xs">
                                                {t(
                                                    'Coordinate with workspace members',
                                                )}
                                            </p>
                                        </div>
                                        <ChevronRight
                                            className="text-muted-foreground h-4 w-4 shrink-0"
                                            strokeWidth={1.5}
                                        />
                                    </button>

                                    <button
                                        type="button"
                                        onClick={() =>
                                            openNewChatWithTab('projects')
                                        }
                                        className="hover:bg-muted/60 flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left transition-colors duration-150"
                                    >
                                        <div className="border-border/70 bg-muted/60 text-muted-foreground flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border">
                                            <FolderKanban
                                                className="h-4 w-4"
                                                strokeWidth={1.5}
                                            />
                                        </div>
                                        <div className="min-w-0 flex-1">
                                            <p className="text-sm font-medium">
                                                {t('Project channel')}
                                            </p>
                                            <p className="text-muted-foreground text-xs">
                                                {t(
                                                    'Discuss sprints, tasks, and delivery',
                                                )}
                                            </p>
                                        </div>
                                        <ChevronRight
                                            className="text-muted-foreground h-4 w-4 shrink-0"
                                            strokeWidth={1.5}
                                        />
                                    </button>
                                </div>
                            </div>
                        </div>
                    ) : (
                        <>
                            <header className="border-border/70 bg-card flex h-14 items-center justify-between border-b px-5">
                                <div className="flex min-w-0 items-center gap-3">
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        className="md:hidden"
                                        onClick={() => setSelectedRoomId(null)}
                                        aria-label="Back"
                                    >
                                        <ArrowLeft
                                            className="h-4 w-4"
                                            strokeWidth={1.5}
                                        />
                                    </Button>
                                    <RoomAvatar
                                        type={selectedRoom.type}
                                        name={selectedRoom.name}
                                    />
                                    <div className="min-w-0">
                                        <h2 className="truncate text-sm font-medium">
                                            {selectedRoom.name}
                                        </h2>
                                        <p className="text-muted-foreground truncate text-xs">
                                            {selectedRoom.subtitle}
                                        </p>
                                    </div>
                                </div>

                                <div
                                    className="text-muted-foreground flex shrink-0 items-center gap-2 font-mono text-xs tabular-nums"
                                    title={onlineUsers
                                        .map((u) => u.name)
                                        .join(', ')}
                                >
                                    <span className="inline-block h-2 w-2 rounded-full bg-emerald-500" />
                                    <Users
                                        className="h-4 w-4"
                                        strokeWidth={1.5}
                                    />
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
                                peerLastReadAt={selectedRoom.peer_last_read_at}
                            />
                        </>
                    )}
                </section>
            </div>

            <NewChatDialog
                open={newChatOpen}
                onOpenChange={setNewChatOpen}
                onRoomReady={handleRoomReady}
                initialTab={newChatTab}
            />
        </>
    );
}
