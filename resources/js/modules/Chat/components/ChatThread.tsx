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
            toast.error('Gagal mengirim pesan.');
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
            toast.error('Gagal mengunggah lampiran.');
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
            toast.error('Gagal mengirim pesan.');
        }
    };

    const handleDismiss = (tempId: string) => {
        setPendingMessages((prev) => prev.filter((p) => p.tempId !== tempId));
    };

    const isSending = sendMessage.isPending || uploadAttachment.isPending;

    return (
        <>
            <div
                className={`flex-1 space-y-3 overflow-y-auto ${
                    compact ? 'p-3' : 'p-4'
                }`}
            >
                {hasMore && (
                    <div className="flex justify-center pb-1">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="h-7 text-xs"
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
                        Loading...
                    </p>
                ) : messages.length === 0 && roomPending.length === 0 ? (
                    <p className="text-muted-foreground py-8 text-center text-sm">
                        {t('No messages yet. Say hello!')}
                    </p>
                ) : (
                    <>
                        {messages.map((msg) => {
                            const isMine = msg.sender_id === currentUser?.id;
                            const attachments = msg.attachments ?? [];
                            const isRead =
                                isMine &&
                                Boolean(peerLastReadAt && msg.created_at) &&
                                new Date(peerLastReadAt as string).getTime() >=
                                    new Date(
                                        msg.created_at as string,
                                    ).getTime();
                            return (
                                <div
                                    key={msg.id}
                                    className={`flex flex-col ${
                                        isMine ? 'items-end' : 'items-start'
                                    }`}
                                >
                                    {!isMine && (
                                        <span className="text-muted-foreground mb-1 px-1 text-[11px] font-medium">
                                            {msg.sender_name}
                                        </span>
                                    )}
                                    <div
                                        className={`max-w-[82%] space-y-1.5 rounded-2xl px-3.5 py-2 text-sm break-words whitespace-pre-wrap ${
                                            isMine
                                                ? 'bg-primary text-primary-foreground'
                                                : 'bg-muted text-foreground'
                                        }`}
                                    >
                                        {msg.message && (
                                            <div>{msg.message}</div>
                                        )}
                                        {attachments.length > 0 && (
                                            <div className="space-y-1 pt-0.5">
                                                {attachments.map((att) => (
                                                    <a
                                                        key={att.id}
                                                        href={att.download_url}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className={`flex items-center gap-2 rounded-lg border px-2.5 py-1.5 text-xs transition-colors ${
                                                            isMine
                                                                ? 'border-primary-foreground/25 bg-primary-foreground/10 hover:bg-primary-foreground/20 text-primary-foreground'
                                                                : 'border-border bg-background/80 hover:bg-background text-foreground'
                                                        }`}
                                                    >
                                                        <Paperclip className="h-3.5 w-3.5 shrink-0" />
                                                        <span className="truncate font-medium">
                                                            {att.file_name}
                                                        </span>
                                                        <span className="shrink-0 opacity-75">
                                                            {formatBytes(
                                                                att.file_size,
                                                            )}
                                                        </span>
                                                        <Download className="ml-auto h-3.5 w-3.5 shrink-0" />
                                                    </a>
                                                ))}
                                            </div>
                                        )}
                                    </div>
                                    <span className="text-muted-foreground mt-0.5 inline-flex items-center gap-1 px-1 text-[10px]">
                                        {formatShortTime(msg.created_at)}
                                        {isMine &&
                                            (isRead ? (
                                                <CheckCheck
                                                    className="h-3.5 w-3.5 text-sky-500"
                                                    aria-label={t('Read')}
                                                    data-testid="msg-status-read"
                                                />
                                            ) : (
                                                <Check
                                                    className="h-3 w-3"
                                                    aria-label={t('Sent')}
                                                    data-testid="msg-status-sent"
                                                />
                                            ))}
                                    </span>
                                </div>
                            );
                        })}

                        {roomPending.map((pending) => (
                            <div
                                key={pending.tempId}
                                className="flex flex-col items-end"
                            >
                                <div
                                    className={`bg-primary/80 text-primary-foreground max-w-[82%] space-y-1.5 rounded-2xl px-3.5 py-2 text-sm break-words whitespace-pre-wrap ${
                                        pending.status === 'failed'
                                            ? 'border-destructive/60 border'
                                            : ''
                                    }`}
                                >
                                    {pending.message && (
                                        <div>{pending.message}</div>
                                    )}
                                    {pending.file && (
                                        <div className="border-primary-foreground/25 bg-primary-foreground/10 flex items-center gap-2 rounded-lg border px-2.5 py-1.5 text-xs">
                                            <Paperclip className="h-3.5 w-3.5 shrink-0" />
                                            <span className="truncate font-medium">
                                                {pending.file.name}
                                            </span>
                                            <span className="shrink-0 opacity-75">
                                                {formatBytes(pending.file.size)}
                                            </span>
                                        </div>
                                    )}
                                </div>
                                {pending.status === 'sending' ? (
                                    <span
                                        className="text-muted-foreground mt-0.5 inline-flex items-center gap-1 px-1 text-[10px]"
                                        data-testid="msg-status-sending"
                                    >
                                        <Clock className="h-3 w-3 animate-pulse" />
                                        {t('Sending...')}
                                    </span>
                                ) : (
                                    <span
                                        className="text-destructive mt-0.5 inline-flex items-center gap-1.5 px-1 text-[10px]"
                                        data-testid="msg-status-failed"
                                    >
                                        <AlertCircle className="h-3 w-3" />
                                        <span>{t('Failed to send')}</span>
                                        <button
                                            type="button"
                                            onClick={() =>
                                                void handleRetry(pending)
                                            }
                                            className="inline-flex items-center gap-0.5 font-medium underline"
                                        >
                                            <RotateCcw className="h-2.5 w-2.5" />
                                            {t('Retry')}
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() =>
                                                handleDismiss(pending.tempId)
                                            }
                                            className="text-muted-foreground hover:text-foreground inline-flex items-center gap-0.5"
                                            aria-label={t('Dismiss')}
                                        >
                                            <X className="h-3 w-3" />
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
                <div className="text-muted-foreground px-4 pb-1 text-xs italic">
                    {t(':name is typing...', { name: typingUser.name })}
                </div>
            )}

            <form
                onSubmit={handleSubmit}
                className={`flex items-end gap-2 border-t ${
                    compact ? 'p-2.5' : 'p-3'
                }`}
            >
                <input
                    ref={fileInputRef}
                    type="file"
                    className="hidden"
                    onChange={handleFileSelected}
                    aria-label={t('Attach file')}
                />
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    disabled={isSending}
                    onClick={() => fileInputRef.current?.click()}
                    aria-label={t('Attach file')}
                    title={t('Attach file')}
                >
                    {uploadAttachment.isPending ? (
                        <Loader2 className="h-4 w-4 animate-spin" />
                    ) : (
                        <Paperclip className="h-4 w-4" />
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
                    placeholder={t('Type a message...')}
                    rows={1}
                    className="max-h-32 min-h-[40px] resize-none"
                />
                <Button
                    type="submit"
                    size="icon"
                    disabled={!draft.trim() || isSending}
                    aria-label={t('Send')}
                >
                    {sendMessage.isPending ? (
                        <Loader2 className="h-4 w-4 animate-spin" />
                    ) : (
                        <Send className="h-4 w-4" />
                    )}
                </Button>
            </form>
        </>
    );
}
