import { Briefcase, FolderKanban, User } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import type { ChatRoom, ChatRoomType } from '../types';
import { formatShortTime } from './ChatThread';

export function RoomIcon({
    type,
    className = 'h-4 w-4',
}: {
    type: ChatRoomType;
    className?: string;
}) {
    if (type === 'workspace') return <Briefcase className={className} />;
    if (type === 'project') return <FolderKanban className={className} />;
    return <User className={className} />;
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
            className={`hover:bg-muted/60 flex w-full items-start text-left transition-colors ${
                compact ? 'gap-2.5 px-3 py-2.5' : 'gap-3 px-4 py-3'
            } ${isActive ? 'bg-muted' : ''}`}
        >
            <div
                className={`bg-primary/10 text-primary mt-0.5 flex shrink-0 items-center justify-center rounded-full ${
                    compact ? 'h-8 w-8' : 'h-9 w-9'
                }`}
            >
                <RoomIcon
                    type={room.type}
                    className={compact ? 'h-3.5 w-3.5' : 'h-4 w-4'}
                />
            </div>
            <div className="min-w-0 flex-1">
                <div className="flex items-center justify-between gap-2">
                    <span className="truncate text-sm font-medium">
                        {room.name}
                    </span>
                    <span
                        className={`text-muted-foreground shrink-0 ${
                            compact ? 'text-[10px]' : 'text-[11px]'
                        }`}
                    >
                        {formatShortTime(
                            room.last_message?.created_at ?? room.updated_at,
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
                            className={`shrink-0 justify-center ${
                                compact
                                    ? 'h-4 min-w-4 px-1 text-[10px]'
                                    : 'h-5 min-w-5 px-1.5 text-[11px]'
                            }`}
                        >
                            {room.unread_count}
                        </Badge>
                    )}
                </div>
            </div>
        </button>
    );
}
