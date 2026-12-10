import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
    useInfiniteQuery,
    useMutation,
    useQuery,
    useQueryClient,
} from '@tanstack/react-query';
import axios from '@/lib/axios';
import { initEcho } from '@/lib/echo';
import type {
    ChatContextsResponse,
    ChatMessage,
    ChatPresenceUser,
    ChatRoom,
    ChatUser,
} from '../types';

type EchoConnectionLike = {
    state?: string;
    bind?: (event: string, cb: () => void) => void;
    unbind?: (event: string, cb: () => void) => void;
};

type EchoInstanceLike = {
    connector?: {
        pusher?: {
            connection?: EchoConnectionLike;
        };
    };
};

function subscribeEchoConnection(
    echo: unknown,
    onChange: (connected: boolean) => void,
): () => void {
    const conn = (echo as EchoInstanceLike | null)?.connector?.pusher
        ?.connection;
    if (!conn?.bind) {
        onChange(false);
        return () => {};
    }

    onChange(conn.state === 'connected');
    const onConnected = () => onChange(true);
    const onDisconnected = () => onChange(false);

    conn.bind('connected', onConnected);
    conn.bind('disconnected', onDisconnected);
    conn.bind('unavailable', onDisconnected);
    conn.bind('failed', onDisconnected);

    return () => {
        conn.unbind?.('connected', onConnected);
        conn.unbind?.('disconnected', onDisconnected);
        conn.unbind?.('unavailable', onDisconnected);
        conn.unbind?.('failed', onDisconnected);
    };
}

export function useChatRooms(currentUserId?: number) {
    const queryClient = useQueryClient();
    const [wsConnected, setWsConnected] = useState(false);

    const query = useQuery<ChatRoom[]>({
        queryKey: ['chat', 'rooms'],
        queryFn: async () => {
            const { data } = await axios.get('/api/chat/rooms');
            return data?.data ?? [];
        },
        enabled: !!currentUserId,
        refetchInterval: wsConnected ? false : 8000,
        refetchIntervalInBackground: false,
    });

    useEffect(() => {
        if (!currentUserId) {
            setWsConnected(false);
            return;
        }

        const echo = initEcho();
        if (!echo) {
            setWsConnected(false);
            return;
        }

        const unbindConn = subscribeEchoConnection(echo, setWsConnected);
        const channelName = `user.${currentUserId}`;
        const channel = echo.private(channelName);

        channel.listen('.chat.room.updated', () => {
            void queryClient.invalidateQueries({ queryKey: ['chat', 'rooms'] });
        });

        // Channel user.{id} dipakai bersama useNotifications; hentikan event ini saja.
        return () => {
            unbindConn();
            channel.stopListening('.chat.room.updated');
        };
    }, [currentUserId, queryClient]);

    return query;
}

export function useChatRoom(
    roomId: string | null,
    currentUser?: ChatPresenceUser | null,
) {
    const queryClient = useQueryClient();
    const [onlineUsers, setOnlineUsers] = useState<ChatPresenceUser[]>([]);
    const [typingUser, setTypingUser] = useState<ChatPresenceUser | null>(null);
    const [wsConnected, setWsConnected] = useState(false);
    const channelRef = useRef<{
        whisper?: (event: string, data: unknown) => void;
    } | null>(null);
    const typingTimeoutRef = useRef<ReturnType<typeof setTimeout> | null>(null);
    const lastWhisperAtRef = useRef<number>(0);

    const messagesQuery = useInfiniteQuery({
        queryKey: ['chat', 'rooms', roomId, 'messages'],
        initialPageParam: undefined as
            | { before: string; before_id: string }
            | undefined,
        queryFn: async ({
            pageParam,
        }): Promise<{ messages: ChatMessage[]; has_more: boolean }> => {
            const { data } = await axios.get(
                `/api/chat/rooms/${roomId}/messages`,
                {
                    params: pageParam
                        ? {
                              before: pageParam.before,
                              before_id: pageParam.before_id,
                          }
                        : undefined,
                },
            );
            return {
                messages: data?.data ?? [],
                has_more: Boolean(data?.meta?.has_more),
            };
        },
        getNextPageParam: (lastPage) => {
            const oldest = lastPage.messages[0];
            if (!lastPage.has_more || !oldest?.created_at) {
                return undefined;
            }
            return { before: oldest.created_at, before_id: oldest.id };
        },
        enabled: !!roomId,
        refetchInterval: wsConnected ? false : 3000,
        refetchIntervalInBackground: false,
    });

    const messages = useMemo(() => {
        const pages = messagesQuery.data?.pages ?? [];
        if (pages.length === 0) return [];
        const flattened = [...pages].reverse().flatMap((page) => page.messages);
        const seen = new Set<string>();
        return flattened.filter((msg) => {
            if (seen.has(msg.id)) return false;
            seen.add(msg.id);
            return true;
        });
    }, [messagesQuery.data]);

    useEffect(() => {
        if (!roomId) {
            setOnlineUsers([]);
            setTypingUser(null);
            setWsConnected(false);
            channelRef.current = null;
            return;
        }

        const echo = initEcho();
        if (!echo) {
            setWsConnected(false);
            return;
        }

        const unbindConn = subscribeEchoConnection(echo, setWsConnected);
        const channelName = `chat.room.${roomId}`;
        const channel = echo.join(channelName);
        channelRef.current = channel as unknown as {
            whisper?: (event: string, data: unknown) => void;
        };

        channel
            .here((users: ChatPresenceUser[]) => {
                setOnlineUsers(users);
            })
            .joining((user: ChatPresenceUser) => {
                setOnlineUsers((prev) =>
                    prev.some((u) => u.id === user.id) ? prev : [...prev, user],
                );
            })
            .leaving((user: ChatPresenceUser) => {
                setOnlineUsers((prev) => prev.filter((u) => u.id !== user.id));
            })
            .listen('.chat.message.sent', (payload: { sender_id?: number }) => {
                void queryClient.invalidateQueries({
                    queryKey: ['chat', 'rooms', roomId, 'messages'],
                });
                void queryClient.invalidateQueries({
                    queryKey: ['chat', 'rooms'],
                });

                if (
                    payload?.sender_id !== undefined &&
                    payload.sender_id !== currentUser?.id
                ) {
                    void axios
                        .post(`/api/chat/rooms/${roomId}/read`)
                        .then(() =>
                            queryClient.invalidateQueries({
                                queryKey: ['chat', 'rooms'],
                            }),
                        )
                        .catch(() => {});
                }
            })
            .listen('.chat.room.read', (payload: { reader_id?: number }) => {
                if (payload?.reader_id !== currentUser?.id) {
                    void queryClient.invalidateQueries({
                        queryKey: ['chat', 'rooms'],
                    });
                }
            })
            .listenForWhisper('typing', (user: ChatPresenceUser) => {
                if (!user || user.id === currentUser?.id) return;
                setTypingUser(user);
                if (typingTimeoutRef.current) {
                    clearTimeout(typingTimeoutRef.current);
                }
                typingTimeoutRef.current = setTimeout(() => {
                    setTypingUser(null);
                }, 2500);
            });

        return () => {
            if (typingTimeoutRef.current) {
                clearTimeout(typingTimeoutRef.current);
                typingTimeoutRef.current = null;
            }
            unbindConn();
            channelRef.current = null;
            echo.leave(channelName);
            setOnlineUsers([]);
            setTypingUser(null);
            setWsConnected(false);
        };
    }, [roomId, currentUser?.id, queryClient]);

    const notifyTyping = useCallback(() => {
        if (!currentUser || !channelRef.current?.whisper) return;
        const now = Date.now();
        if (now - lastWhisperAtRef.current < 1500) return;
        lastWhisperAtRef.current = now;
        channelRef.current.whisper('typing', {
            id: currentUser.id,
            name: currentUser.name,
        });
    }, [currentUser]);

    return {
        messages,
        hasMore: Boolean(messagesQuery.hasNextPage),
        loadOlder: () => void messagesQuery.fetchNextPage(),
        isFetchingOlder: messagesQuery.isFetchingNextPage,
        isLoading: messagesQuery.isLoading,
        onlineUsers,
        typingUser,
        notifyTyping,
    };
}

export function useChatUsers(enabled: boolean) {
    return useQuery<ChatUser[]>({
        queryKey: ['chat', 'users'],
        queryFn: async () => {
            const { data } = await axios.get('/api/chat/users');
            return data?.data ?? [];
        },
        enabled,
        staleTime: 5 * 60 * 1000,
    });
}

export function useChatContexts(enabled: boolean) {
    return useQuery<ChatContextsResponse>({
        queryKey: ['chat', 'contexts'],
        queryFn: async () => {
            const { data } = await axios.get('/api/chat/contexts');
            return data?.data ?? { workspaces: [], projects: [] };
        },
        enabled,
        staleTime: 60 * 1000,
    });
}

export function useStartDirectChat() {
    const queryClient = useQueryClient();

    return useMutation<ChatRoom, Error, number>({
        mutationFn: async (targetUserId: number) => {
            const { data } = await axios.post('/api/chat/rooms/direct', {
                target_user_id: targetUserId,
            });
            return data.data;
        },
        onSuccess: () => {
            void queryClient.invalidateQueries({ queryKey: ['chat', 'rooms'] });
        },
    });
}

export function useOpenContextChat() {
    const queryClient = useQueryClient();

    return useMutation<
        ChatRoom,
        Error,
        { type: 'workspace' | 'project'; context_id: string }
    >({
        mutationFn: async (payload) => {
            const { data } = await axios.post(
                '/api/chat/rooms/context',
                payload,
            );
            return data.data;
        },
        onSuccess: () => {
            void queryClient.invalidateQueries({ queryKey: ['chat', 'rooms'] });
        },
    });
}

export function useSendMessage(roomId: string | null) {
    const queryClient = useQueryClient();

    return useMutation<ChatMessage, Error, string>({
        mutationFn: async (message: string) => {
            const { data } = await axios.post(
                `/api/chat/rooms/${roomId}/messages`,
                { message },
            );
            return data.data;
        },
        onSuccess: (createdMsg) => {
            if (roomId) {
                if (createdMsg?.id && typeof createdMsg.message === 'string') {
                    queryClient.setQueryData<{
                        pages: { messages: ChatMessage[]; has_more: boolean }[];
                        pageParams: unknown[];
                    }>(['chat', 'rooms', roomId, 'messages'], (old) => {
                        if (!old || old.pages.length === 0) return old;
                        const exists = old.pages.some((p) =>
                            p.messages.some((m) => m.id === createdMsg.id),
                        );
                        if (exists) return old;
                        const [firstPage, ...rest] = old.pages;
                        return {
                            ...old,
                            pages: [
                                {
                                    ...firstPage,
                                    messages: [
                                        ...firstPage.messages,
                                        createdMsg,
                                    ],
                                },
                                ...rest,
                            ],
                        };
                    });
                }
                void queryClient.invalidateQueries({
                    queryKey: ['chat', 'rooms', roomId, 'messages'],
                });
            }
            void queryClient.invalidateQueries({ queryKey: ['chat', 'rooms'] });
        },
    });
}

export function useUploadChatAttachment(roomId: string | null) {
    const queryClient = useQueryClient();

    return useMutation<ChatMessage, Error, { file: File; message?: string }>({
        mutationFn: async ({ file, message }) => {
            const formData = new FormData();
            formData.append('file', file);
            if (message && message.trim() !== '') {
                formData.append('message', message.trim());
            }
            const { data } = await axios.post(
                `/api/chat/rooms/${roomId}/attachments`,
                formData,
                {
                    headers: { 'Content-Type': 'multipart/form-data' },
                },
            );
            return data.data;
        },
        onSuccess: (createdMsg) => {
            if (roomId) {
                if (createdMsg?.id && typeof createdMsg.message === 'string') {
                    queryClient.setQueryData<{
                        pages: { messages: ChatMessage[]; has_more: boolean }[];
                        pageParams: unknown[];
                    }>(['chat', 'rooms', roomId, 'messages'], (old) => {
                        if (!old || old.pages.length === 0) return old;
                        const exists = old.pages.some((p) =>
                            p.messages.some((m) => m.id === createdMsg.id),
                        );
                        if (exists) return old;
                        const [firstPage, ...rest] = old.pages;
                        return {
                            ...old,
                            pages: [
                                {
                                    ...firstPage,
                                    messages: [
                                        ...firstPage.messages,
                                        createdMsg,
                                    ],
                                },
                                ...rest,
                            ],
                        };
                    });
                }
                void queryClient.invalidateQueries({
                    queryKey: ['chat', 'rooms', roomId, 'messages'],
                });
            }
            void queryClient.invalidateQueries({ queryKey: ['chat', 'rooms'] });
        },
    });
}

export function useMarkRoomRead() {
    const queryClient = useQueryClient();

    return useMutation<void, Error, string>({
        mutationFn: async (roomId: string) => {
            await axios.post(`/api/chat/rooms/${roomId}/read`);
        },
        onSuccess: () => {
            void queryClient.invalidateQueries({ queryKey: ['chat', 'rooms'] });
        },
    });
}

export function useAutoMarkRoomRead(
    activeRoomId: string | null,
    rooms: ChatRoom[],
) {
    const { mutate: markRead, isPending } = useMarkRoomRead();
    const lastMarkedKeyRef = useRef<string | null>(null);

    useEffect(() => {
        if (!activeRoomId) return;
        const room = rooms.find((r) => r.id === activeRoomId);
        if (!room || room.unread_count <= 0 || isPending) return;

        const key = `${activeRoomId}:${room.unread_count}:${room.updated_at ?? ''}`;
        if (lastMarkedKeyRef.current === key) return;
        lastMarkedKeyRef.current = key;
        markRead(activeRoomId);
    }, [activeRoomId, rooms, isPending, markRead]);
}
