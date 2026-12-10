import {
    AlertCircle,
    Check,
    CheckCheck,
    Clock,
    Download,
    Loader2,
    Paperclip,
    RotateCcw,
    Send,
    X,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { useTranslate } from '@/hooks/useTranslate';
import { useSendMessage, useUploadChatAttachment } from '../hooks/useChat';
import type {
    ChatMessage,
    ChatPresenceUser,
    PendingChatMessage,
} from '../types';

export function formatShortTime(iso: string | null): string {
    if (!iso) return '';
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) return '';
    return date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
}

function toDayKey(iso: string | null): string | null {
    if (!iso) return null;
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) return null;
    return `${date.getFullYear()}-${date.getMonth()}-${date.getDate()}`;
}

function formatDayLabel(
    iso: string | null,
    t: (key: string) => string,
): string {
    if (!iso) return '';
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) return '';

    const today = new Date();
    const yesterday = new Date();
    yesterday.setDate(today.getDate() - 1);

    if (toDayKey(iso) === toDayKey(today.toISOString())) return t('Today');
    if (toDayKey(iso) === toDayKey(yesterday.toISOString())) {
        return t('Yesterday');
    }

    return date.toLocaleDateString([], { day: 'numeric', month: 'short' });
}

function formatBytes(bytes: number): string {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

interface ChatThreadProps {
    roomId: string;
    currentUser: ChatPresenceUser | null;
    messages: ChatMessage[];
    isLoading: boolean;
    hasMore: boolean;
    isFetchingOlder: boolean;
    onLoadOlder: () => void;
    typingUser: ChatPresenceUser | null;
    onNotifyTyping: () => void;
    peerLastReadAt?: string | null;
    compact?: boolean;
}

export function ChatThread({
    roomId,
    currentUser,
    messages,
    isLoading,
    hasMore,
    isFetchingOlder,
    onLoadOlder,
    typingUser,
    onNotifyTyping,
    peerLastReadAt = null,
    compact = false,
}: ChatThreadProps) {
    const { t } = useTranslate();
    const [draft, setDraft] = useState('');
    const [pendingMessages, setPendingMessages] = useState<
        PendingChatMessage[]
    >([]);
    const fileInputRef = useRef<HTMLInputElement | null>(null);
    const messagesEndRef = useRef<HTMLDivElement | null>(null);
    const lastNewestIdRef = useRef<string | null>(null);
    const lastRoomIdRef = useRef<string | null>(null);
    const lastPendingCountRef = useRef<number>(0);

    const sendMessage = useSendMessage(roomId);
    const uploadAttachment = useUploadChatAttachment(roomId);

    const roomPending = pendingMessages.filter((p) => p.roomId === roomId);
    const newestId =
        messages.length > 0 ? messages[messages.length - 1].id : null;

    // Auto-scroll hanya saat pindah room, ada pesan masuk, atau bubble pending bertambah.
    useEffect(() => {
        if (
            roomId !== lastRoomIdRef.current ||
            newestId !== lastNewestIdRef.current ||
            roomPending.length > lastPendingCountRef.current
        ) {
            lastRoomIdRef.current = roomId;
            lastNewestIdRef.current = newestId;
            messagesEndRef.current?.scrollIntoView({ behavior: 'smooth' });
        }
        lastPendingCountRef.current = roomPending.length;
    }, [roomId, newestId, roomPending.length]);

    const handleSubmit = async (e?: React.FormEvent) => {
        e?.preventDefault();
        const trimmed = draft.trim();
        if (!trimmed || sendMessage.isPending || uploadAttachment.isPending) {
            return;
        }

        const tempId = `pending-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`;
        setPendingMessages((prev) => [
            ...prev,
            {
                tempId,
                roomId,
                message: trimmed,
                createdAt: new Date().toISOString(),
                status: 'sending',
            },
        ]);
        setDraft('');
        try {
            await sendMessage.mutateAsync(trimmed);
            setPendingMessages((prev) =>
                prev.filter((p) => p.tempId !== tempId),
            );
        } catch {
            setPendingMessages((prev) =>
                prev.map((p) =>
                    p.tempId === tempId ? { ...p, status: 'failed' } : p,
                ),
            );
            toast.error('Gagal mengirim pesan');
        }
    };

    const handleFileSelected = async (
        e: React.ChangeEvent<HTMLInputElement>,
    ) => {
        const file = e.target.files?.[0];
        e.target.value = '';
        if (!file) return;

        const caption = draft.trim();
        const tempId = `pending-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`;
        setPendingMessages((prev) => [
            ...prev,
            {
                tempId,
                roomId,
                message: caption || file.name,
                file,
                createdAt: new Date().toISOString(),
                status: 'sending',
            },
        ]);
        if (caption) setDraft('');

        try {
            await uploadAttachment.mutateAsync({ file, message: caption });
            setPendingMessages((prev) =>
                prev.filter((p) => p.tempId !== tempId),
            );
        } catch {
            setPendingMessages((prev) =>
                prev.map((p) =>
                    p.tempId === tempId ? { ...p, status: 'failed' } : p,
                ),
            );
            toast.error('Gagal mengunggah lampiran');
        }
    };

    const handleRetry = async (item: PendingChatMessage) => {
        setPendingMessages((prev) =>
            prev.map((p) =>
                p.tempId === item.tempId ? { ...p, status: 'sending' } : p,
            ),
        );
        try {
            if (item.file) {
                const caption =
                    item.message !== item.file.name ? item.message : undefined;
                await uploadAttachment.mutateAsync({
                    file: item.file,
                    message: caption,
                });
            } else {
                await sendMessage.mutateAsync(item.message);
            }
            setPendingMessages((prev) =>
                prev.filter((p) => p.tempId !== item.tempId),
            );
        } catch {
            setPendingMessages((prev) =>
                prev.map((p) =>
                    p.tempId === item.tempId ? { ...p, status: 'failed' } : p,
                ),
            );
            toast.error('Gagal mengirim pesan');
        }
    };

    const handleDismiss = (tempId: string) => {
        setPendingMessages((prev) => prev.filter((p) => p.tempId !== tempId));
    };

    const isSending = sendMessage.isPending || uploadAttachment.isPending;

    return (
        <>
            <div
                className={`bg-muted/20 flex-1 overflow-y-auto dark:bg-transparent ${
                    compact ? 'space-y-3 p-3' : 'space-y-4 p-4'
                }`}
            >
                {hasMore && (
                    <div className="flex justify-center pb-1">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="h-8 text-xs"
                            disabled={isFetchingOlder}
                            onClick={onLoadOlder}
                        >
                            {isFetchingOlder
                                ? t('Loading older messages...')
                                : t('Load older messages')}
                        </Button>
                    </div>
                )}

                {isLoading ? (
                    <p className="text-muted-foreground py-8 text-center text-sm">
                        Loading
                    </p>
                ) : messages.length === 0 && roomPending.length === 0 ? (
                    <p className="text-muted-foreground py-8 text-center text-sm">
                        {t('No messages yet')}
                    </p>
                ) : (
                    <>
                        {messages.map((msg, idx) => {
                            const isMine = msg.sender_id === currentUser?.id;
                            const attachments = msg.attachments ?? [];
                            const isRead =
                                isMine &&
                                Boolean(peerLastReadAt && msg.created_at) &&
                                new Date(peerLastReadAt as string).getTime() >=
                                    new Date(
                                        msg.created_at as string,
                                    ).getTime();
                            const dayKey = toDayKey(msg.created_at);
                            const prevDayKey =
                                idx > 0
                                    ? toDayKey(messages[idx - 1].created_at)
                                    : null;
                            const showDayDivider =
                                Boolean(dayKey) && dayKey !== prevDayKey;

                            return (
                                <div key={msg.id} className="space-y-3">
                                    {showDayDivider && (
                                        <div className="flex items-center gap-3 py-1">
                                            <div className="bg-border/70 h-px flex-1" />
                                            <span className="border-border/70 bg-card text-muted-foreground rounded-full border px-2.5 py-0.5 font-mono text-xs">
                                                {formatDayLabel(
                                                    msg.created_at,
                                                    t,
                                                )}
                                            </span>
                                            <div className="bg-border/70 h-px flex-1" />
                                        </div>
                                    )}
                                    <div
                                        className={`flex flex-col ${
                                            isMine ? 'items-end' : 'items-start'
                                        }`}
                                    >
                                        {!isMine && (
                                            <span className="text-muted-foreground mb-1 px-1 text-xs font-medium">
                                                {msg.sender_name}
                                            </span>
                                        )}
                                        <div
                                            className={`max-w-xl space-y-2 rounded-xl px-3 py-2 text-sm break-words whitespace-pre-wrap ${
                                                isMine
                                                    ? 'rounded-br-sm bg-blue-600 text-white'
                                                    : 'border-border/70 bg-card text-foreground rounded-bl-sm border shadow-2xs'
                                            }`}
                                        >
                                            {msg.message && (
                                                <div>{msg.message}</div>
                                            )}
                                            {attachments.length > 0 && (
                                                <div className="space-y-1 pt-1">
                                                    {attachments.map((att) => (
                                                        <a
                                                            key={att.id}
                                                            href={
                                                                att.download_url
                                                            }
                                                            target="_blank"
                                                            rel="noreferrer"
                                                            className={`flex items-center gap-2 rounded-lg border px-3 py-2 text-xs transition-colors duration-150 ${
                                                                isMine
                                                                    ? 'border-white/25 bg-white/10 text-white hover:bg-white/20'
                                                                    : 'border-border/80 bg-muted/40 hover:bg-muted text-foreground'
                                                            }`}
                                                        >
                                                            <Paperclip
                                                                className="h-4 w-4 shrink-0"
                                                                strokeWidth={
                                                                    1.5
                                                                }
                                                            />
                                                            <span className="truncate font-medium">
                                                                {att.file_name}
                                                            </span>
                                                            <span className="shrink-0 font-mono text-xs tabular-nums opacity-75">
                                                                {formatBytes(
                                                                    att.file_size,
                                                                )}
                                                            </span>
                                                            <Download
                                                                className="ml-auto h-4 w-4 shrink-0"
                                                                strokeWidth={
                                                                    1.5
                                                                }
                                                            />
                                                        </a>
                                                    ))}
                                                </div>
                                            )}
                                        </div>
                                        <span className="text-muted-foreground mt-1 inline-flex items-center gap-1 px-1 font-mono text-xs tabular-nums">
                                            {formatShortTime(msg.created_at)}
                                            {isMine &&
                                                (isRead ? (
                                                    <CheckCheck
                                                        className="h-3.5 w-3.5 text-sky-500"
                                                        strokeWidth={1.5}
                                                        aria-label={t('Read')}
                                                        data-testid="msg-status-read"
                                                    />
                                                ) : (
                                                    <Check
                                                        className="h-3.5 w-3.5"
                                                        strokeWidth={1.5}
                                                        aria-label={t('Sent')}
                                                        data-testid="msg-status-sent"
                                                    />
                                                ))}
                                        </span>
                                    </div>
                                </div>
                            );
                        })}

                        {roomPending.map((pending) => (
                            <div
                                key={pending.tempId}
                                className="flex flex-col items-end"
                            >
                                <div
                                    className={`max-w-xl space-y-2 rounded-xl rounded-br-sm bg-blue-600/80 px-3 py-2 text-sm break-words whitespace-pre-wrap text-white ${
                                        pending.status === 'failed'
                                            ? 'border-destructive/60 border'
                                            : ''
                                    }`}
                                >
                                    {pending.message && (
                                        <div>{pending.message}</div>
                                    )}
                                    {pending.file && (
                                        <div className="flex items-center gap-2 rounded-lg border border-white/25 bg-white/10 px-3 py-2 text-xs text-white">
                                            <Paperclip
                                                className="h-4 w-4 shrink-0"
                                                strokeWidth={1.5}
                                            />
                                            <span className="truncate font-medium">
                                                {pending.file.name}
                                            </span>
                                            <span className="shrink-0 font-mono text-xs tabular-nums opacity-75">
                                                {formatBytes(pending.file.size)}
                                            </span>
                                        </div>
                                    )}
                                </div>
                                {pending.status === 'sending' ? (
                                    <span
                                        className="text-muted-foreground mt-1 inline-flex items-center gap-1 px-1 font-mono text-xs"
                                        data-testid="msg-status-sending"
                                    >
                                        <Clock
                                            className="h-3.5 w-3.5"
                                            strokeWidth={1.5}
                                        />
                                        {t('Sending...')}
                                    </span>
                                ) : (
                                    <span
                                        className="text-destructive mt-1 inline-flex items-center gap-2 px-1 text-xs"
                                        data-testid="msg-status-failed"
                                    >
                                        <AlertCircle
                                            className="h-3.5 w-3.5"
                                            strokeWidth={1.5}
                                        />
                                        <span>{t('Failed to send')}</span>
                                        <button
                                            type="button"
                                            onClick={() =>
                                                void handleRetry(pending)
                                            }
                                            className="inline-flex items-center gap-1 font-medium underline"
                                        >
                                            <RotateCcw
                                                className="h-3.5 w-3.5"
                                                strokeWidth={1.5}
                                            />
                                            {t('Retry')}
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() =>
                                                handleDismiss(pending.tempId)
                                            }
                                            className="text-muted-foreground hover:text-foreground inline-flex items-center"
                                            aria-label={t('Dismiss')}
                                        >
                                            <X
                                                className="h-3.5 w-3.5"
                                                strokeWidth={1.5}
                                            />
                                        </button>
                                    </span>
                                )}
                            </div>
                        ))}
                    </>
                )}
                <div ref={messagesEndRef} />
            </div>

            {typingUser && (
                <div className="text-muted-foreground px-4 pb-2 text-xs">
                    {t(':name is typing...', { name: typingUser.name })}
                </div>
            )}

            <div className="border-border/70 bg-card border-t">
                <form
                    onSubmit={handleSubmit}
                    className={compact ? 'p-3' : 'px-4 py-3'}
                >
                    <input
                        ref={fileInputRef}
                        type="file"
                        className="hidden"
                        onChange={handleFileSelected}
                        aria-label={t('Attach file')}
                    />
                    <div className="border-border/80 bg-background flex items-end gap-2 rounded-xl border p-1.5 transition-colors focus-within:border-blue-600/50 focus-within:ring-2 focus-within:ring-blue-600/15">
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            className="h-8 w-8 shrink-0"
                            disabled={isSending}
                            onClick={() => fileInputRef.current?.click()}
                            aria-label={t('Attach file')}
                            title={t('Attach file')}
                        >
                            {uploadAttachment.isPending ? (
                                <Loader2
                                    className="h-4 w-4 animate-spin"
                                    strokeWidth={1.5}
                                />
                            ) : (
                                <Paperclip
                                    className="h-4 w-4"
                                    strokeWidth={1.5}
                                />
                            )}
                        </Button>
                        <Textarea
                            value={draft}
                            onChange={(e) => {
                                setDraft(e.target.value);
                                onNotifyTyping();
                            }}
                            onKeyDown={(e) => {
                                if (e.key === 'Enter' && !e.shiftKey) {
                                    e.preventDefault();
                                    void handleSubmit();
                                }
                            }}
                            placeholder={t('Write a message')}
                            rows={1}
                            className="max-h-32 min-h-[36px] resize-none border-0 bg-transparent px-1 py-1.5 shadow-none focus-visible:ring-0"
                        />
                        <Button
                            type="submit"
                            size="icon"
                            className="disabled:bg-muted disabled:text-muted-foreground h-8 w-8 shrink-0 bg-blue-600 text-white hover:bg-blue-700"
                            disabled={!draft.trim() || isSending}
                            aria-label={t('Send')}
                        >
                            {sendMessage.isPending ? (
                                <Loader2
                                    className="h-4 w-4 animate-spin"
                                    strokeWidth={1.5}
                                />
                            ) : (
                                <Send className="h-4 w-4" strokeWidth={1.5} />
                            )}
                        </Button>
                    </div>
                </form>

                {!compact && (
                    <div className="text-muted-foreground hidden items-center gap-3 px-4 pb-2 text-xs sm:flex">
                        <span className="inline-flex items-center gap-1">
                            <kbd className="border-border bg-muted rounded border px-1.5 py-0.5 font-mono text-xs">
                                Enter
                            </kbd>
                            <span>{t('Send')}</span>
                        </span>
                        <span className="inline-flex items-center gap-1">
                            <kbd className="border-border bg-muted rounded border px-1.5 py-0.5 font-mono text-xs">
                                Shift + Enter
                            </kbd>
                            <span>{t('New line')}</span>
                        </span>
                    </div>
                )}
            </div>
        </>
    );
}
