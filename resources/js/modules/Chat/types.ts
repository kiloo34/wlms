export type ChatRoomType = 'direct' | 'workspace' | 'project';

export interface ChatAttachment {
    id: string;
    file_name: string;
    file_size: number;
    mime_type: string;
    download_url: string;
}

export interface ChatLastMessage {
    id: string;
    message: string;
    sender_id: number;
    sender_name: string;
    created_at: string | null;
}

export interface ChatRoom {
    id: string;
    type: ChatRoomType;
    name: string;
    subtitle: string;
    context_id: string | null;
    unread_count: number;
    peer_last_read_at?: string | null;
    last_message: ChatLastMessage | null;
    updated_at: string | null;
}

export interface ChatMessage {
    id: string;
    chat_room_id: string;
    sender_id: number;
    sender_name: string;
    message: string;
    type: string;
    attachments?: ChatAttachment[];
    created_at: string | null;
}

export interface ChatUser {
    id: number;
    name: string;
    email: string;
    employee_id?: string | null;
    org_unit_name?: string | null;
}

export interface ChatContextsResponse {
    workspaces: { id: string; name: string }[];
    projects: { id: string; key: string; name: string; workspace_id: string }[];
}

export interface ChatPresenceUser {
    id: number;
    name: string;
}

export interface PendingChatMessage {
    tempId: string;
    roomId: string;
    message: string;
    file?: File;
    createdAt: string;
    status: 'sending' | 'failed';
}
