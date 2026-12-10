import { Download, Paperclip, Send } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { useTranslate } from '@/hooks/useTranslate';
import { useSendMessage, useUploadChatAttachment } from '../hooks/useChat';
import type { ChatMessage, ChatPresenceUser } from '../types';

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
    compact = false,
}: ChatThreadProps) {
    const { t } = useTranslate();
    const [draft, setDraft] = useState('');
    const fileInputRef = useRef<HTMLInputElement | null>(null);
    const messagesEndRef = useRef<HTMLDivElement | null>(null);
    const lastNewestIdRef = useRef<string | null>(null);
    const lastRoomIdRef = useRef<string | null>(null);

    const sendMessage = useSendMessage(roomId);
    const uploadAttachment = useUploadChatAttachment(roomId);

    const newestId =
        messages.length > 0 ? messages[messages.length - 1].id : null;

    // Auto-scroll hanya saat pindah room atau ada pesan terbaru masuk di bawah.
    useEffect(() => {
        if (
            roomId !== lastRoomIdRef.current ||
            newestId !== lastNewestIdRef.current
        ) {
            lastRoomIdRef.current = roomId;
            lastNewestIdRef.current = newestId;
            messagesEndRef.current?.scrollIntoView({ behavior: 'smooth' });
        }
    }, [roomId, newestId]);

    const handleSubmit = async (e?: React.FormEvent) => {
        e?.preventDefault();
        const trimmed = draft.trim();
        if (!trimmed || sendMessage.isPending || uploadAttachment.isPending) {
            return;
        }

        setDraft('');
        try {
            await sendMessage.mutateAsync(trimmed);
        } catch {
            setDraft(trimmed);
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
        try {
            await uploadAttachment.mutateAsync({ file, message: caption });
            if (caption) setDraft('');
        } catch {
            toast.error('Gagal mengunggah lampiran.');
        }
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
                ) : messages.length === 0 ? (
                    <p className="text-muted-foreground py-8 text-center text-sm">
                        {t('No messages yet. Say hello!')}
                    </p>
                ) : (
                    messages.map((msg) => {
                        const isMine = msg.sender_id === currentUser?.id;
                        const attachments = msg.attachments ?? [];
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
                                    {msg.message && <div>{msg.message}</div>}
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
                                <span className="text-muted-foreground mt-0.5 px-1 text-[10px]">
                                    {formatShortTime(msg.created_at)}
                                </span>
                            </div>
                        );
                    })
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
                    <Paperclip className="h-4 w-4" />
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
                    <Send className="h-4 w-4" />
                </Button>
            </form>
        </>
    );
}
