import {
    act,
    fireEvent,
    render,
    renderHook,
    screen,
    waitFor,
} from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import '@testing-library/jest-dom/vitest';
import type { ReactNode } from 'react';
import axios from '@/lib/axios';
import { FloatingChatDrawer } from '@/modules/Chat/components/FloatingChatDrawer';
import ChatIndex from '@/pages/Chat/Index';
import { useChatRoom, useChatRooms } from '../hooks/useChat';

const listenHandlers: Record<string, (payload?: unknown) => void> = {};
const whisperHandlers: Record<string, (payload?: unknown) => void> = {};
let hereCb: ((users: { id: number; name: string }[]) => void) | null = null;
let joiningCb: ((user: { id: number; name: string }) => void) | null = null;
let leavingCb: ((user: { id: number; name: string }) => void) | null = null;

const mockLeave = vi.fn();
const mockStopListening = vi.fn();
const mockWhisper = vi.fn();

const mockPrivate = vi.fn(() => ({
    listen: (event: string, cb: (payload?: unknown) => void) => {
        listenHandlers[event] = cb;
    },
    stopListening: mockStopListening,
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
        listen: (event: string, cb: (payload?: unknown) => void) => {
            listenHandlers[event] = cb;
            return channel;
        },
        listenForWhisper: (event: string, cb: (payload?: unknown) => void) => {
            whisperHandlers[event] = cb;
            return channel;
        },
        whisper: mockWhisper,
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

const mockUsePage = vi.fn(() => ({
    url: '/dashboard',
    props: {
        auth: { user: { id: 1, name: 'Andi' } },
    },
}));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({
        href,
        children,
        ...rest
    }: {
        href: string;
        children: ReactNode;
        [key: string]: unknown;
    }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
    usePage: () => mockUsePage(),
}));

vi.mock('@/hooks/useTranslate', () => ({
    useTranslate: () => ({
        t: (key: string) => key,
        locale: 'en',
    }),
}));

describe('Live Chat Hooks & Page', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        Object.keys(listenHandlers).forEach((k) => delete listenHandlers[k]);
        Object.keys(whisperHandlers).forEach((k) => delete whisperHandlers[k]);
        hereCb = null;
        joiningCb = null;
        leavingCb = null;
        Element.prototype.scrollIntoView = vi.fn();
        mockUsePage.mockReturnValue({
            url: '/dashboard',
            props: {
                auth: { user: { id: 1, name: 'Andi' } },
            },
        });
    });

    it('useChatRooms stops listening on shared user channel without leaving it on unmount', () => {
        const queryClient = new QueryClient({
            defaultOptions: { queries: { retry: false } },
        });
        vi.spyOn(axios, 'get').mockResolvedValue({ data: { data: [] } });
        const wrapper = ({ children }: { children: ReactNode }) => (
            <QueryClientProvider client={queryClient}>
                {children}
            </QueryClientProvider>
        );

        const { unmount } = renderHook(() => useChatRooms(1), { wrapper });

        expect(mockPrivate).toHaveBeenCalledWith('user.1');
        expect(listenHandlers['.chat.room.updated']).toBeTypeOf('function');

        unmount();
        expect(mockStopListening).toHaveBeenCalledWith('.chat.room.updated');
        expect(mockLeave).not.toHaveBeenCalled();
    });

    it('useChatRoom tracks online presence, typing whisper, and message invalidation', () => {
        const queryClient = new QueryClient({
            defaultOptions: { queries: { retry: false } },
        });
        const invalidateSpy = vi.spyOn(queryClient, 'invalidateQueries');
        vi.spyOn(axios, 'get').mockResolvedValue({
            data: { data: [], meta: { has_more: false } },
        });
        vi.spyOn(axios, 'post').mockResolvedValue({ data: { status: 'ok' } });

        const wrapper = ({ children }: { children: ReactNode }) => (
            <QueryClientProvider client={queryClient}>
                {children}
            </QueryClientProvider>
        );

        const { result, unmount } = renderHook(
            () => useChatRoom('room-abc', { id: 1, name: 'Andi' }),
            { wrapper },
        );

        expect(mockJoin).toHaveBeenCalledWith('chat.room.room-abc');

        act(() => {
            hereCb?.([{ id: 1, name: 'Andi' }]);
            joiningCb?.({ id: 2, name: 'Sari' });
        });
        expect(result.current.onlineUsers).toEqual([
            { id: 1, name: 'Andi' },
            { id: 2, name: 'Sari' },
        ]);

        act(() => {
            whisperHandlers.typing?.({ id: 2, name: 'Sari' });
        });
        expect(result.current.typingUser).toEqual({ id: 2, name: 'Sari' });

        act(() => {
            listenHandlers['.chat.message.sent']?.({ sender_id: 2 });
        });
        expect(invalidateSpy).toHaveBeenCalledWith({
            queryKey: ['chat', 'rooms', 'room-abc', 'messages'],
        });
        expect(invalidateSpy).toHaveBeenCalledWith({
            queryKey: ['chat', 'rooms'],
        });

        act(() => {
            leavingCb?.({ id: 2, name: 'Sari' });
        });
        expect(result.current.onlineUsers).toEqual([{ id: 1, name: 'Andi' }]);

        unmount();
        expect(mockLeave).toHaveBeenCalledWith('chat.room.room-abc');
    });

    it('ChatIndex renders rooms with unread badge and sends a message on Enter', async () => {
        const queryClient = new QueryClient({
            defaultOptions: { queries: { retry: false } },
        });

        vi.spyOn(axios, 'get').mockImplementation(async (url: string) => {
            if (url === '/api/chat/rooms') {
                return {
                    data: {
                        data: [
                            {
                                id: 'room-1',
                                type: 'direct',
                                name: 'Sari MII',
                                subtitle: 'MII Vendor',
                                context_id: null,
                                unread_count: 2,
                                last_message: {
                                    id: 'msg-1',
                                    message: 'Siap pak',
                                    sender_id: 2,
                                    sender_name: 'Sari MII',
                                    created_at: '2026-12-01T10:00:00Z',
                                },
                                updated_at: '2026-12-01T10:00:00Z',
                            },
                        ],
                    },
                };
            }
            return {
                data: {
                    data: [
                        {
                            id: 'msg-1',
                            chat_room_id: 'room-1',
                            sender_id: 2,
                            sender_name: 'Sari MII',
                            message: 'Siap pak',
                            type: 'text',
                            created_at: '2026-12-01T10:00:00Z',
                        },
                    ],
                    meta: { has_more: false },
                },
            };
        });

        const postSpy = vi
            .spyOn(axios, 'post')
            .mockResolvedValue({ data: { data: { id: 'msg-2' } } });

        render(
            <QueryClientProvider client={queryClient}>
                <ChatIndex />
            </QueryClientProvider>,
        );

        expect(
            await screen.findByText(
                'Select a conversation or start a new chat',
            ),
        ).toBeInTheDocument();

        const roomButton = await screen.findByText('Sari MII');
        expect(screen.getByText('2')).toBeInTheDocument();

        fireEvent.click(roomButton);

        expect(await screen.findByText('Siap pak')).toBeInTheDocument();

        const input = screen.getByPlaceholderText('Type a message...');
        fireEvent.change(input, { target: { value: 'Lanjut deploy' } });
        fireEvent.keyDown(input, { key: 'Enter', shiftKey: false });

        await waitFor(() => {
            expect(postSpy).toHaveBeenCalledWith(
                '/api/chat/rooms/room-1/messages',
                {
                    message: 'Lanjut deploy',
                },
            );
        });
    });

    it('loads older messages using before cursor when Load older messages is clicked', async () => {
        const queryClient = new QueryClient({
            defaultOptions: { queries: { retry: false } },
        });

        const getSpy = vi
            .spyOn(axios, 'get')
            .mockImplementation(
                async (url: string, config?: { params?: unknown }) => {
                    if (url === '/api/chat/rooms') {
                        return {
                            data: {
                                data: [
                                    {
                                        id: 'room-1',
                                        type: 'direct',
                                        name: 'Sari MII',
                                        subtitle: 'MII Vendor',
                                        context_id: null,
                                        unread_count: 0,
                                        last_message: null,
                                        updated_at: '2026-12-01T10:05:00Z',
                                    },
                                ],
                            },
                        };
                    }
                    const params = config?.params as
                        | { before?: string }
                        | undefined;
                    if (params?.before) {
                        return {
                            data: {
                                data: [
                                    {
                                        id: 'msg-old',
                                        chat_room_id: 'room-1',
                                        sender_id: 2,
                                        sender_name: 'Sari MII',
                                        message: 'Pesan lama',
                                        type: 'text',
                                        attachments: [],
                                        created_at: '2026-12-01T09:00:00Z',
                                    },
                                ],
                                meta: { has_more: false },
                            },
                        };
                    }
                    return {
                        data: {
                            data: [
                                {
                                    id: 'msg-new',
                                    chat_room_id: 'room-1',
                                    sender_id: 1,
                                    sender_name: 'Andi',
                                    message: 'Pesan baru',
                                    type: 'text',
                                    attachments: [],
                                    created_at: '2026-12-01T10:05:00Z',
                                },
                            ],
                            meta: { has_more: true },
                        },
                    };
                },
            );

        render(
            <QueryClientProvider client={queryClient}>
                <ChatIndex />
            </QueryClientProvider>,
        );

        fireEvent.click(await screen.findByText('Sari MII'));
        expect(await screen.findByText('Pesan baru')).toBeInTheDocument();

        const loadOlderBtn = await screen.findByText('Load older messages');
        fireEvent.click(loadOlderBtn);

        expect(await screen.findByText('Pesan lama')).toBeInTheDocument();
        expect(getSpy).toHaveBeenCalledWith('/api/chat/rooms/room-1/messages', {
            params: { before: '2026-12-01T10:05:00Z', before_id: 'msg-new' },
        });
    });

    it('re-invalidates rooms after incoming message read receipt resolves and swallows read errors', async () => {
        const queryClient = new QueryClient({
            defaultOptions: { queries: { retry: false } },
        });
        const invalidateSpy = vi.spyOn(queryClient, 'invalidateQueries');
        vi.spyOn(axios, 'get').mockResolvedValue({
            data: { data: [], meta: { has_more: false } },
        });

        let resolveRead!: () => void;
        const postSpy = vi
            .spyOn(axios, 'post')
            .mockImplementationOnce(
                () =>
                    new Promise<unknown>((resolve) => {
                        resolveRead = () => resolve({ data: { status: 'ok' } });
                    }),
            )
            .mockRejectedValueOnce(new Error('Network error'));

        const wrapper = ({ children }: { children: ReactNode }) => (
            <QueryClientProvider client={queryClient}>
                {children}
            </QueryClientProvider>
        );

        renderHook(() => useChatRoom('room-xyz', { id: 1, name: 'Andi' }), {
            wrapper,
        });

        act(() => {
            listenHandlers['.chat.message.sent']?.({ sender_id: 2 });
        });

        expect(postSpy).toHaveBeenCalledWith('/api/chat/rooms/room-xyz/read');
        const initialRoomInvalidations = invalidateSpy.mock.calls.filter(
            ([arg]) =>
                JSON.stringify(arg?.queryKey) ===
                JSON.stringify(['chat', 'rooms']),
        ).length;

        await act(async () => {
            resolveRead();
            await Promise.resolve();
        });

        const afterResolveInvalidations = invalidateSpy.mock.calls.filter(
            ([arg]) =>
                JSON.stringify(arg?.queryKey) ===
                JSON.stringify(['chat', 'rooms']),
        ).length;
        expect(afterResolveInvalidations).toBeGreaterThan(
            initialRoomInvalidations,
        );

        // Second event rejects -> no unhandled rejection thrown.
        act(() => {
            listenHandlers['.chat.message.sent']?.({ sender_id: 2 });
        });
        await act(async () => {
            await Promise.resolve();
        });
    });

    it('FloatingChatDrawer displays unread badge, opens drawer on click, and hides on /chat', async () => {
        const queryClient = new QueryClient({
            defaultOptions: { queries: { retry: false } },
        });

        vi.spyOn(axios, 'get').mockResolvedValue({
            data: {
                data: [
                    {
                        id: 'room-9',
                        type: 'workspace',
                        name: 'Bank Jatim Core',
                        subtitle: 'Workspace',
                        context_id: 'ws-1',
                        unread_count: 3,
                        last_message: {
                            id: 'm1',
                            message: 'Halo tim',
                            sender_id: 2,
                            sender_name: 'Sari MII',
                            created_at: '2026-12-01T11:00:00Z',
                        },
                        updated_at: '2026-12-01T11:00:00Z',
                    },
                ],
            },
        });

        const { rerender } = render(
            <QueryClientProvider client={queryClient}>
                <FloatingChatDrawer />
            </QueryClientProvider>,
        );

        const trigger = await screen.findByTestId('floating-chat-trigger');
        await waitFor(() => {
            expect(trigger).toHaveTextContent('3');
        });

        fireEvent.click(trigger);
        expect(
            await screen.findByTestId('floating-chat-drawer'),
        ).toBeInTheDocument();
        expect(screen.getByText('Bank Jatim Core')).toBeInTheDocument();

        mockUsePage.mockReturnValue({
            url: '/chat',
            props: { auth: { user: { id: 1, name: 'Andi' } } },
        });
        rerender(
            <QueryClientProvider client={queryClient}>
                <FloatingChatDrawer />
            </QueryClientProvider>,
        );
        expect(
            screen.queryByTestId('floating-chat-trigger'),
        ).not.toBeInTheDocument();
        expect(
            screen.queryByTestId('floating-chat-drawer'),
        ).not.toBeInTheDocument();
    });

    it('renders Sent vs Read checkmarks and shows Sending/Failed with Retry for optimistic messages', async () => {
        const queryClient = new QueryClient({
            defaultOptions: { queries: { retry: false } },
        });

        vi.spyOn(axios, 'get').mockImplementation(async (url: string) => {
            if (url === '/api/chat/rooms') {
                return {
                    data: {
                        data: [
                            {
                                id: 'room-status',
                                type: 'direct',
                                name: 'Sari MII',
                                subtitle: 'MII Vendor',
                                context_id: null,
                                unread_count: 0,
                                peer_last_read_at: '2026-12-01T10:05:00Z',
                                last_message: null,
                                updated_at: '2026-12-01T10:10:00Z',
                            },
                        ],
                    },
                };
            }
            return {
                data: {
                    data: [
                        {
                            id: 'msg-read',
                            chat_room_id: 'room-status',
                            sender_id: 1,
                            sender_name: 'Andi',
                            message: 'Sudah dibaca',
                            type: 'text',
                            created_at: '2026-12-01T10:00:00Z',
                        },
                        {
                            id: 'msg-sent',
                            chat_room_id: 'room-status',
                            sender_id: 1,
                            sender_name: 'Andi',
                            message: 'Baru terkirim',
                            type: 'text',
                            created_at: '2026-12-01T10:10:00Z',
                        },
                    ],
                    meta: { has_more: false },
                },
            };
        });

        let rejectFirst!: () => void;
        let resolveRetry!: (val: unknown) => void;
        vi.spyOn(axios, 'post')
            .mockImplementationOnce(
                () =>
                    new Promise((_res, rej) => {
                        rejectFirst = () => rej(new Error('Network down'));
                    }),
            )
            .mockImplementationOnce(
                () =>
                    new Promise((res) => {
                        resolveRetry = res;
                    }),
            );

        render(
            <QueryClientProvider client={queryClient}>
                <ChatIndex />
            </QueryClientProvider>,
        );

        fireEvent.click(await screen.findByText('Sari MII'));
        expect(
            await screen.findByTestId('msg-status-read'),
        ).toBeInTheDocument();
        expect(
            await screen.findByTestId('msg-status-sent'),
        ).toBeInTheDocument();

        const input = screen.getByPlaceholderText('Type a message...');
        fireEvent.change(input, { target: { value: 'Cek status' } });
        fireEvent.keyDown(input, { key: 'Enter', shiftKey: false });

        expect(
            await screen.findByTestId('msg-status-sending'),
        ).toHaveTextContent('Sending...');

        await act(async () => {
            rejectFirst();
            await Promise.resolve();
        });

        const failedEl = await screen.findByTestId('msg-status-failed');
        expect(failedEl).toHaveTextContent('Failed to send');

        fireEvent.click(screen.getByText('Retry'));
        expect(
            await screen.findByTestId('msg-status-sending'),
        ).toBeInTheDocument();

        await act(async () => {
            resolveRetry({
                data: {
                    data: {
                        id: 'msg-3',
                        chat_room_id: 'room-status',
                        sender_id: 1,
                        sender_name: 'Andi',
                        message: 'Cek status',
                        type: 'text',
                        attachments: [],
                        created_at: '2026-12-01T10:15:00Z',
                    },
                },
            });
            await Promise.resolve();
        });

        await waitFor(() => {
            expect(
                screen.queryByTestId('msg-status-sending'),
            ).not.toBeInTheDocument();
            expect(
                screen.queryByTestId('msg-status-failed'),
            ).not.toBeInTheDocument();
        });
    });

    it('useChatRoom invalidates chat rooms when another user triggers .chat.room.read', () => {
        const queryClient = new QueryClient({
            defaultOptions: { queries: { retry: false } },
        });
        const invalidateSpy = vi.spyOn(queryClient, 'invalidateQueries');
        vi.spyOn(axios, 'get').mockResolvedValue({
            data: { data: [], meta: { has_more: false } },
        });

        const wrapper = ({ children }: { children: ReactNode }) => (
            <QueryClientProvider client={queryClient}>
                {children}
            </QueryClientProvider>
        );

        renderHook(
            () => useChatRoom('room-read-evt', { id: 1, name: 'Andi' }),
            {
                wrapper,
            },
        );

        expect(listenHandlers['.chat.room.read']).toBeTypeOf('function');

        // Self read event should be ignored
        act(() => {
            listenHandlers['.chat.room.read']?.({ reader_id: 1 });
        });
        expect(invalidateSpy).not.toHaveBeenCalledWith({
            queryKey: ['chat', 'rooms'],
        });

        // Peer read event triggers invalidation to refresh CheckCheck read marks
        act(() => {
            listenHandlers['.chat.room.read']?.({ reader_id: 2 });
        });
        expect(invalidateSpy).toHaveBeenCalledWith({
            queryKey: ['chat', 'rooms'],
        });
    });
});
