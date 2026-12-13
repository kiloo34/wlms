import { useState } from 'react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Archive,
    ArrowRight,
    Building2,
    Edit,
    MoreVertical,
    Users,
} from 'lucide-react';
import { cn } from '@/lib/utils';
import { Workspace } from '../types';
import { EditWorkspaceDialog } from './EditWorkspaceDialog';
import { ArchiveWorkspaceDialog } from './ArchiveWorkspaceDialog';
import { WorkspaceMembersDialog } from './WorkspaceMembersDialog';
import { useTranslate } from '@/hooks/useTranslate';

interface WorkspaceCardProps {
    workspace: Workspace;
    onSelect?: (id: string) => void;
    onUpdate?: (id: string, name: string) => Promise<void>;
    onArchive?: (id: string) => Promise<void>;
    canManage?: boolean;
}

export function WorkspaceCard({
    workspace,
    onSelect,
    onUpdate,
    onArchive,
    canManage = false,
}: WorkspaceCardProps) {
    const { t } = useTranslate();
    const [editOpen, setEditOpen] = useState(false);
    const [archiveOpen, setArchiveOpen] = useState(false);
    const [membersOpen, setMembersOpen] = useState(false);
    const [isUpdating, setIsUpdating] = useState(false);
    const [isArchiving, setIsArchiving] = useState(false);

    const handleUpdate = async (name: string) => {
        if (!onUpdate) return;
        setIsUpdating(true);
        try {
            await onUpdate(workspace.id, name);
            setEditOpen(false);
        } finally {
            setIsUpdating(false);
        }
    };

    const handleArchive = async () => {
        if (!onArchive) return;
        setIsArchiving(true);
        try {
            await onArchive(workspace.id);
            setArchiveOpen(false);
        } finally {
            setIsArchiving(false);
        }
    };

    const isActive = workspace.status === 'ACTIVE';
    const ownerLabel = workspace.owner_group_name
        ? `${workspace.owner_group_name}${workspace.owner_group_code ? ` · ${workspace.owner_group_code}` : ''}`
        : `${
              (workspace.owner_group_id || workspace.ownerGroupId || '').split(
                  '-',
              )[0]
          }...`;

    return (
        <>
            <Card
                role={onSelect ? 'link' : undefined}
                tabIndex={onSelect ? 0 : undefined}
                onClick={() => onSelect?.(workspace.id)}
                onKeyDown={(e) => {
                    if (
                        onSelect &&
                        e.target === e.currentTarget &&
                        (e.key === 'Enter' || e.key === ' ')
                    ) {
                        e.preventDefault();
                        onSelect(workspace.id);
                    }
                }}
                className={cn(
                    'group flex flex-col justify-between gap-0 py-0 transition-colors duration-150',
                    onSelect
                        ? 'focus-visible:ring-ring cursor-pointer hover:border-blue-600/50 focus-visible:ring-2 focus-visible:outline-none'
                        : 'hover:border-border',
                )}
            >
                <CardHeader className="p-5 pb-3">
                    <div className="flex items-start justify-between gap-3">
                        <div className="min-w-0 space-y-1.5">
                            <CardTitle className="truncate text-base font-semibold transition-colors group-hover:text-blue-600 dark:group-hover:text-blue-400">
                                {workspace.name}
                            </CardTitle>
                            <div className="text-muted-foreground inline-flex items-center gap-1.5 text-xs">
                                <span
                                    className={cn(
                                        'h-2 w-2 rounded-full',
                                        isActive
                                            ? 'bg-emerald-500'
                                            : 'bg-muted-foreground/50',
                                    )}
                                />
                                <span>
                                    {isActive
                                        ? t('Active')
                                        : t(workspace.status)}
                                </span>
                            </div>
                        </div>

                        {canManage && (
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        className="h-8 w-8 shrink-0 p-0"
                                        onClick={(e) => e.stopPropagation()}
                                    >
                                        <span className="sr-only">
                                            {t('Open menu')}
                                        </span>
                                        <MoreVertical
                                            className="h-4 w-4"
                                            strokeWidth={1.5}
                                        />
                                    </Button>
                                </DropdownMenuTrigger>
                                {/* Menu di-portal, tapi event React tetap bubble ke Card — hentikan agar tidak ikut membuka ruang kerja. */}
                                <DropdownMenuContent
                                    align="end"
                                    onClick={(e) => e.stopPropagation()}
                                >
                                    <DropdownMenuItem
                                        onClick={() => setMembersOpen(true)}
                                    >
                                        <Users
                                            className="mr-2 h-4 w-4"
                                            strokeWidth={1.5}
                                        />
                                        <span>{t('Manage Members')}</span>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        onClick={() => setEditOpen(true)}
                                    >
                                        <Edit
                                            className="mr-2 h-4 w-4"
                                            strokeWidth={1.5}
                                        />
                                        <span>{t('Edit')}</span>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        onClick={() => setArchiveOpen(true)}
                                        className="text-destructive focus:text-destructive"
                                    >
                                        <Archive
                                            className="mr-2 h-4 w-4"
                                            strokeWidth={1.5}
                                        />
                                        <span>{t('Archive')}</span>
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        )}
                    </div>
                </CardHeader>

                <CardContent className="px-5 pt-0 pb-5">
                    <div className="text-muted-foreground flex items-center gap-2 text-xs">
                        <Building2
                            className="h-4 w-4 shrink-0"
                            strokeWidth={1.5}
                        />
                        <span className="truncate">{ownerLabel}</span>
                    </div>

                    <div className="mt-4 flex items-center justify-between border-t pt-3 text-xs">
                        <span className="text-muted-foreground">
                            {t('Team workspace')}
                        </span>
                        <span className="inline-flex items-center gap-1 font-medium text-blue-600 transition-transform duration-150 group-hover:translate-x-0.5 dark:text-blue-400">
                            {t('Open projects')}
                            <ArrowRight
                                className="h-3.5 w-3.5"
                                strokeWidth={1.5}
                            />
                        </span>
                    </div>
                </CardContent>
            </Card>

            <EditWorkspaceDialog
                open={editOpen}
                onOpenChange={setEditOpen}
                workspaceId={workspace.id}
                initialName={workspace.name}
                onSubmit={handleUpdate}
                isPending={isUpdating}
            />

            <ArchiveWorkspaceDialog
                open={archiveOpen}
                onOpenChange={setArchiveOpen}
                workspaceName={workspace.name}
                onConfirm={handleArchive}
                isPending={isArchiving}
            />

            <WorkspaceMembersDialog
                workspaceId={workspace.id}
                workspaceName={workspace.name}
                open={membersOpen}
                onOpenChange={setMembersOpen}
            />
        </>
    );
}
