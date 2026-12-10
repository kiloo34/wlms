import { Briefcase, FolderKanban, User } from 'lucide-react';
import type { ChatRoom, ChatRoomType } from '../types';
import { formatShortTime } from './ChatThread';

export function getInitials(name: string): string {
    const parts = name.trim().split(/\s+/).filter(Boolean);
    if (parts.length === 0) return '?';
    if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
    return `${parts[0][0] ?? ''}${parts[1][0] ?? ''}`.toUpperCase();
}

export function RoomIcon({
    type,
    className = 'h-4 w-4',
}: {
    type: ChatRoomType;
    className?: string;
}) {
    if (type === 'workspace') {
        return <Briefcase className={className} strokeWidth={1.5} />;
    }
    if (type === 'project') {
        return <FolderKanban className={className} strokeWidth={1.5} />;
    }
    return <User className={className} strokeWidth={1.5} />;
}

export function RoomAvatar({
    type,
    name,
}: {
    type: ChatRoomType;
    name: string;
}) {
    if (type === 'direct') {
        return (
            <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-blue-50 text-xs font-medium text-blue-700 dark:bg-blue-950/60 dark:text-blue-300">
                {getInitials(name)}
            </div>
        );
    }

    return (
        <div className="border-border/70 bg-muted/60 text-muted-foreground flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border">
            <RoomIcon type={type} className="h-4 w-4" />
        </div>
    );
}

interface ChatRoomListItemProps {
    room: ChatRoom;
    isActive?: boolean;
    compact?: boolean;
    onSelect: (roomId: string) => void;
}

export function ChatRoomListItem({
    room,
    isActive = false,
    compact = false,
    onSelect,
}: ChatRoomListItemProps) {
    return (
        <button
            type="button"
            onClick={() => onSelect(room.id)}
            className={`hover:bg-muted/60 focus-visible:ring-ring relative flex w-full items-start gap-3 text-left transition-colors duration-150 focus-visible:ring-2 focus-visible:outline-none ${
                compact ? 'px-3 py-2' : 'px-4 py-3'
            } ${
                isActive
                    ? 'bg-muted/80 before:absolute before:inset-y-2 before:left-0 before:w-0.5 before:rounded-full before:bg-blue-600 dark:before:bg-blue-500'
                    : ''
            }`}
        >
            <div className="mt-0.5">
                <RoomAvatar type={room.type} name={room.name} />
            </div>
            <div className="min-w-0 flex-1">
                <div className="flex items-center justify-between gap-2">
                    <span className="truncate text-sm font-medium">
                        {room.name}
                    </span>
                    <span className="text-muted-foreground shrink-0 font-mono text-xs tabular-nums">
                        {formatShortTime(
                            room.last_message?.created_at ?? room.updated_at,
                        )}
                    </span>
                </div>
                <div className="mt-1 flex items-center justify-between gap-2">
                    <p className="text-muted-foreground truncate text-xs">
                        {room.last_message
                            ? `${room.last_message.sender_name}: ${room.last_message.message}`
                            : room.subtitle}
                    </p>
                    {room.unread_count > 0 && (
                        <span className="shrink-0 rounded-md bg-blue-600 px-1.5 py-0.5 font-mono text-xs leading-none font-medium text-white tabular-nums dark:bg-blue-500">
                            {room.unread_count}
                        </span>
                    )}
                </div>
            </div>
        </button>
    );
}
