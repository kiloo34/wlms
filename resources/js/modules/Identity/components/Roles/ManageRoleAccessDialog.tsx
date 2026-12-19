import { useState, useEffect, useMemo } from 'react';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { Checkbox } from '@/components/ui/checkbox';
import { Shield, Search } from 'lucide-react';
import { cn } from '@/lib/utils';
import { toast } from 'sonner';
import { Role, useSyncPermissions, useSyncMenus } from '../../hooks/use-roles';
import { usePermissions } from '../../hooks/use-permissions';
import { Menu, useMenus } from '../../hooks/use-menus';
import { isAxiosError } from 'axios';
import { useTranslate } from '@/hooks/useTranslate';

interface ManageRoleAccessDialogProps {
    role: Role | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}

export function ManageRoleAccessDialog({
    role,
    open,
    onOpenChange,
}: ManageRoleAccessDialogProps) {
    const { t } = useTranslate();
    const { data: permissions } = usePermissions();
    const { data: menus } = useMenus();
    const syncPermissions = useSyncPermissions();
    const syncMenus = useSyncMenus();

    const [selectedPermissionIds, setSelectedPermissionIds] = useState<
        string[]
    >([]);
    const [selectedMenuIds, setSelectedMenuIds] = useState<string[]>([]);
    const [searchQuery, setSearchQuery] = useState('');
    const [menuSearchQuery, setMenuSearchQuery] = useState('');

    useEffect(() => {
        if (role && open) {
            setSelectedPermissionIds(role.permissions?.map((p) => p.id) || []);
            setSelectedMenuIds(role.menus?.map((m) => m.id) || []);
            setSearchQuery('');
            setMenuSearchQuery('');
        }
    }, [role, open]);

    const isModuleManaged = (mod: string) => {
        const managePerm = permissions?.find(
            (item) => item.name === `${mod}:manage`,
        );
        return managePerm
            ? selectedPermissionIds.includes(managePerm.id)
            : false;
    };

    const togglePermission = (id: string) => {
        const target = permissions?.find((p) => p.id === id);
        if (!target) return;

        const [targetModule, targetAction] = target.name.split(':');

        // Jika modul sudah di-manage, sub-aksi tidak bisa diubah langsung (otomatis terdisable)
        if (targetAction !== 'manage' && isModuleManaged(targetModule)) {
            return;
        }

        if (targetAction === 'manage') {
            if (selectedPermissionIds.includes(id)) {
                // Matikan manage: hilangkan ID manage
                setSelectedPermissionIds((prev) =>
                    prev.filter((pId) => pId !== id),
                );
            } else {
                // Aktifkan manage: tambahkan ID manage dan bersihkan ID sub-aksi modul ini
                const subPermissionIds =
                    permissions
                        ?.filter(
                            (p) =>
                                p.name.startsWith(`${targetModule}:`) &&
                                p.id !== id,
                        )
                        .map((p) => p.id) || [];

                setSelectedPermissionIds((prev) => [
                    ...prev.filter((pId) => !subPermissionIds.includes(pId)),
                    id,
                ]);
            }
        } else {
            setSelectedPermissionIds((prev) =>
                prev.includes(id)
                    ? prev.filter((pId) => pId !== id)
                    : [...prev, id],
            );
        }
    };

    // Kelompokkan permission berdasarkan resource/modul
    const groupedPermissions = useMemo(() => {
        if (!permissions) return {};
        const groups: Record<string, typeof permissions> = {};

        const filtered = searchQuery.trim()
            ? permissions.filter(
                  (p) =>
                      p.name
                          .toLowerCase()
                          .includes(searchQuery.toLowerCase()) ||
                      (p.description &&
                          p.description
                              .toLowerCase()
                              .includes(searchQuery.toLowerCase())),
              )
            : permissions;

        for (const p of filtered) {
            const [module] = p.name.split(':');
            if (!groups[module]) groups[module] = [];
            groups[module].push(p);
        }

        // Urutkan supaya :manage selalu paling atas
        for (const mod in groups) {
            groups[mod].sort((a, b) => {
                const aIsManage = a.name.endsWith(':manage');
                const bIsManage = b.name.endsWith(':manage');
                if (aIsManage && !bIsManage) return -1;
                if (!aIsManage && bIsManage) return 1;
                return a.name.localeCompare(b.name);
            });
        }

        return groups;
    }, [permissions, searchQuery]);

    const handleSavePermissions = () => {
        if (!role) return;
        syncPermissions.mutate(
            {
                roleId: role.id,
                permissionIds: selectedPermissionIds,
            },
            {
                onSuccess: () => {
                    toast.success(t('Permissions updated successfully'));
                },
                onError: (error) => {
                    if (isAxiosError(error)) {
                        toast.error(
                            error.response?.data?.message ||
                                'Failed to update permissions',
                        );
                    } else {
                        toast.error(
                            t('An error occurred while updating permissions'),
                        );
                    }
                },
            },
        );
    };

    const handleSaveMenus = () => {
        if (!role) return;
        syncMenus.mutate(
            {
                roleId: role.id,
                menuIds: selectedMenuIds,
            },
            {
                onSuccess: () => {
                    toast.success(t('Menus updated successfully'));
                },
                onError: (error) => {
                    if (isAxiosError(error)) {
                        toast.error(
                            error.response?.data?.message ||
                                'Failed to update menus',
                        );
                    } else {
                        toast.error(
                            t('An error occurred while updating menus'),
                        );
                    }
                },
            },
        );
    };

    const menuTree = useMemo(() => {
        if (!menus) return [];

        const nonGlobal = menus.filter(
            (m) =>
                m.key !== 'dashboard' &&
                m.route !== '/dashboard' &&
                m.route !== '/chat' &&
                m.route !== '/docs',
        );

        const parents = nonGlobal.filter((m) => !m.parent_id);
        const childrenByParent = new Map<string, Menu[]>();
        const parentIds = new Set(parents.map((p) => p.id));

        for (const m of nonGlobal) {
            if (m.parent_id && parentIds.has(m.parent_id)) {
                const list = childrenByParent.get(m.parent_id) ?? [];
                list.push(m);
                childrenByParent.set(m.parent_id, list);
            }
        }

        const q = menuSearchQuery.trim().toLowerCase();

        return parents
            .map((parent) => {
                const allChildren = childrenByParent.get(parent.id) ?? [];
                const parentMatches =
                    !q ||
                    parent.label.toLowerCase().includes(q) ||
                    parent.key.toLowerCase().includes(q) ||
                    (parent.route ?? '').toLowerCase().includes(q);
                const visibleChildren = parentMatches
                    ? allChildren
                    : allChildren.filter(
                          (c) =>
                              c.label.toLowerCase().includes(q) ||
                              c.key.toLowerCase().includes(q) ||
                              (c.route ?? '').toLowerCase().includes(q),
                      );

                if (!parentMatches && visibleChildren.length === 0) {
                    return null;
                }

                return {
                    parent,
                    allChildren,
                    visibleChildren,
                };
            })
            .filter((node): node is NonNullable<typeof node> => node !== null);
    }, [menus, menuSearchQuery]);

    const toggleParentMenu = (parent: Menu, children: Menu[]) => {
        const childIds = children.map((c) => c.id);
        setSelectedMenuIds((prev) => {
            if (childIds.length === 0) {
                return prev.includes(parent.id)
                    ? prev.filter((id) => id !== parent.id)
                    : [...prev, parent.id];
            }

            const allChildrenSelected = childIds.every((id) =>
                prev.includes(id),
            );
            if (allChildrenSelected) {
                return prev.filter(
                    (id) => id !== parent.id && !childIds.includes(id),
                );
            }

            const next = new Set(prev);
            next.add(parent.id);
            for (const id of childIds) next.add(id);
            return Array.from(next);
        });
    };

    const toggleChildMenu = (
        parent: Menu,
        childId: string,
        siblings: Menu[],
    ) => {
        const siblingIds = siblings.map((c) => c.id);
        setSelectedMenuIds((prev) => {
            const next = new Set(prev);
            if (next.has(childId)) {
                next.delete(childId);
            } else {
                next.add(childId);
            }

            const hasAnySelectedChild = siblingIds.some((id) => next.has(id));
            if (hasAnySelectedChild) {
                next.add(parent.id);
            } else {
                next.delete(parent.id);
            }

            return Array.from(next);
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="flex h-[650px] flex-col sm:max-w-[700px]">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2">
                        <Shield className="text-primary h-5 w-5" />
                        Manage Access: {role?.name}
                    </DialogTitle>
                </DialogHeader>

                <Tabs
                    defaultValue="permissions"
                    className="flex min-h-0 w-full flex-1 flex-col"
                >
                    <TabsList className="grid w-full grid-cols-2">
                        <TabsTrigger value="permissions">
                            {t('Permissions')}
                        </TabsTrigger>
                        <TabsTrigger value="menus">{t('Menus')}</TabsTrigger>
                    </TabsList>

                    {/* PERMISSIONS TAB */}
                    <TabsContent
                        value="permissions"
                        className="flex min-h-0 flex-1 flex-col space-y-3 pt-3"
                    >
                        <div className="flex items-center justify-between gap-2">
                            <div className="relative flex-1">
                                <Search className="text-muted-foreground absolute top-2.5 left-2.5 h-4 w-4" />
                                <Input
                                    placeholder={t(
                                        'Search permissions or modules...',
                                    )}
                                    value={searchQuery}
                                    onChange={(e) =>
                                        setSearchQuery(e.target.value)
                                    }
                                    className="h-9 pl-8"
                                />
                            </div>
                            <Badge
                                variant="outline"
                                className="shrink-0 text-xs"
                            >
                                {selectedPermissionIds.length} {t('selected')}
                            </Badge>
                        </div>

                        {/* GROUPED PERMISSIONS LIST */}
                        <div className="min-h-0 flex-1 space-y-3 overflow-y-auto pr-1">
                            {Object.keys(groupedPermissions).length === 0 ? (
                                <div className="text-muted-foreground py-8 text-center text-sm">
                                    {t('No permissions found.')}
                                </div>
                            ) : (
                                Object.entries(groupedPermissions).map(
                                    ([mod, items]) => {
                                        const hasManage = isModuleManaged(mod);
                                        const manageItem = items.find((p) =>
                                            p.name.endsWith(':manage'),
                                        );
                                        const subItems = items.filter(
                                            (p) => !p.name.endsWith(':manage'),
                                        );

                                        return (
                                            <div
                                                key={mod}
                                                className="bg-card space-y-2.5 rounded-lg border p-3 shadow-xs"
                                            >
                                                <div className="flex items-center justify-between border-b pb-2">
                                                    <div className="flex items-center gap-2">
                                                        <span className="text-sm font-semibold capitalize">
                                                            {mod}
                                                        </span>
                                                        {hasManage && (
                                                            <Badge
                                                                variant="default"
                                                                className="h-5 bg-emerald-600 text-[10px] hover:bg-emerald-700"
                                                            >
                                                                Full Access
                                                            </Badge>
                                                        )}
                                                    </div>

                                                    {/* MANAGE CHECKBOX */}
                                                    {manageItem && (
                                                        <label
                                                            className="text-primary flex cursor-pointer items-center gap-2 text-xs font-medium select-none hover:opacity-80"
                                                            onClick={(e) =>
                                                                e.stopPropagation()
                                                            }
                                                        >
                                                            <Checkbox
                                                                checked={selectedPermissionIds.includes(
                                                                    manageItem.id,
                                                                )}
                                                                onCheckedChange={() =>
                                                                    togglePermission(
                                                                        manageItem.id,
                                                                    )
                                                                }
                                                            />
                                                            <span>
                                                                {
                                                                    manageItem.name
                                                                }{' '}
                                                                (Manage All)
                                                            </span>
                                                        </label>
                                                    )}
                                                </div>

                                                {/* SUB ACTIONS (view, create, edit, assign, delete, etc.) */}
                                                {subItems.length > 0 && (
                                                    <div className="grid grid-cols-1 gap-2 pt-1 pl-1 sm:grid-cols-2">
                                                        {subItems.map((p) => {
                                                            const isChecked =
                                                                hasManage ||
                                                                selectedPermissionIds.includes(
                                                                    p.id,
                                                                );
                                                            const isDisabled =
                                                                hasManage;

                                                            return (
                                                                <div
                                                                    key={p.id}
                                                                    onClick={() => {
                                                                        if (
                                                                            !isDisabled
                                                                        ) {
                                                                            togglePermission(
                                                                                p.id,
                                                                            );
                                                                        }
                                                                    }}
                                                                    className={cn(
                                                                        'flex items-start gap-2 rounded-md border p-2 text-xs transition-colors',
                                                                        isDisabled
                                                                            ? 'bg-muted/40 cursor-not-allowed border-dashed opacity-70'
                                                                            : 'hover:bg-accent border-border cursor-pointer',
                                                                        isChecked &&
                                                                            !isDisabled &&
                                                                            'bg-primary/5 border-primary/30',
                                                                    )}
                                                                >
                                                                    <Checkbox
                                                                        checked={
                                                                            isChecked
                                                                        }
                                                                        disabled={
                                                                            isDisabled
                                                                        }
                                                                        className="mt-0.5 shrink-0"
                                                                        onCheckedChange={() => {
                                                                            if (
                                                                                !isDisabled
                                                                            ) {
                                                                                togglePermission(
                                                                                    p.id,
                                                                                );
                                                                            }
                                                                        }}
                                                                    />
                                                                    <div className="flex min-w-0 flex-1 flex-col">
                                                                        <div className="flex items-center justify-between gap-1">
                                                                            <span className="truncate font-mono text-[11px] font-medium">
                                                                                {
                                                                                    p.name
                                                                                }
                                                                            </span>
                                                                            {hasManage && (
                                                                                <span className="text-muted-foreground shrink-0 text-[10px] italic">
                                                                                    (Tercakup)
                                                                                </span>
                                                                            )}
                                                                        </div>
                                                                        {p.description && (
                                                                            <span className="text-muted-foreground line-clamp-1 text-[10px]">
                                                                                {
                                                                                    p.description
                                                                                }
                                                                            </span>
                                                                        )}
                                                                    </div>
                                                                </div>
                                                            );
                                                        })}
                                                    </div>
                                                )}
                                            </div>
                                        );
                                    },
                                )
                            )}
                        </div>

                        <div className="flex justify-end border-t pt-2">
                            <Button
                                onClick={handleSavePermissions}
                                disabled={syncPermissions.isPending}
                            >
                                {syncPermissions.isPending
                                    ? t('Saving...')
                                    : t('Save Permissions')}
                            </Button>
                        </div>
                    </TabsContent>

                    {/* MENUS TAB */}
                    <TabsContent
                        value="menus"
                        className="flex min-h-0 flex-1 flex-col space-y-3 pt-3"
                    >
                        <div className="flex items-center justify-between gap-2">
                            <div className="relative flex-1">
                                <Search className="text-muted-foreground absolute top-2.5 left-2.5 h-4 w-4" />
                                <Input
                                    placeholder={t('Search menus...')}
                                    value={menuSearchQuery}
                                    onChange={(e) =>
                                        setMenuSearchQuery(e.target.value)
                                    }
                                    className="h-9 pl-8"
                                />
                            </div>
                            <Badge variant="outline" className="shrink-0">
                                {selectedMenuIds.length} {t('selected')}
                            </Badge>
                        </div>

                        <div className="bg-muted/40 border-border/80 rounded-lg border border-dashed px-3 py-2.5">
                            <div className="mb-1.5 flex items-center justify-between gap-2">
                                <span className="text-muted-foreground text-xs font-medium">
                                    {t(
                                        'Always visible for all signed-in users',
                                    )}
                                </span>
                                <Badge
                                    variant="secondary"
                                    className="text-[10px]"
                                >
                                    {t('Global')}
                                </Badge>
                            </div>
                            <div className="flex flex-wrap gap-1.5">
                                <Badge variant="outline" className="text-xs">
                                    {t('Dashboard')} (/dashboard)
                                </Badge>
                                <Badge variant="outline" className="text-xs">
                                    {t('Live Chat')} (/chat)
                                </Badge>
                                <Badge variant="outline" className="text-xs">
                                    {t('Documentation')} (/docs)
                                </Badge>
                            </div>
                        </div>

                        <div className="min-h-0 flex-1 space-y-2.5 overflow-y-auto pr-1">
                            {menuTree.length === 0 ? (
                                <div className="text-muted-foreground py-8 text-center text-sm">
                                    {t('No menus found.')}
                                </div>
                            ) : (
                                menuTree.map(
                                    ({
                                        parent,
                                        allChildren,
                                        visibleChildren,
                                    }) => {
                                        const hasChildren =
                                            allChildren.length > 0;
                                        const selectedChildCount =
                                            allChildren.filter((c) =>
                                                selectedMenuIds.includes(c.id),
                                            ).length;

                                        const parentChecked:
                                            | boolean
                                            | 'indeterminate' = hasChildren
                                            ? selectedChildCount ===
                                              allChildren.length
                                                ? true
                                                : selectedChildCount > 0
                                                  ? 'indeterminate'
                                                  : false
                                            : selectedMenuIds.includes(
                                                  parent.id,
                                              );

                                        const modeLabel = !hasChildren
                                            ? selectedMenuIds.includes(
                                                  parent.id,
                                              )
                                                ? t('Direct link')
                                                : t('Hidden')
                                            : selectedChildCount === 0
                                              ? t('Hidden')
                                              : selectedChildCount === 1
                                                ? t('Auto-direct (1 child)')
                                                : `${t('Dropdown')} (${selectedChildCount})`;

                                        return (
                                            <div
                                                key={parent.id}
                                                className="overflow-hidden rounded-lg border"
                                            >
                                                <label className="bg-muted/40 hover:bg-muted/60 flex cursor-pointer items-center justify-between gap-3 px-3.5 py-2.5 transition-colors">
                                                    <div className="flex min-w-0 items-center gap-2.5">
                                                        <Checkbox
                                                            checked={
                                                                parentChecked
                                                            }
                                                            onCheckedChange={() =>
                                                                toggleParentMenu(
                                                                    parent,
                                                                    allChildren,
                                                                )
                                                            }
                                                        />
                                                        <div className="min-w-0">
                                                            <div className="truncate text-sm font-semibold">
                                                                {t(
                                                                    parent.label,
                                                                )}
                                                            </div>
                                                            <div className="text-muted-foreground truncate font-mono text-[11px]">
                                                                {parent.route ||
                                                                    parent.key}
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <Badge
                                                        variant={
                                                            selectedChildCount >=
                                                            2
                                                                ? 'default'
                                                                : selectedChildCount ===
                                                                        1 ||
                                                                    (!hasChildren &&
                                                                        selectedMenuIds.includes(
                                                                            parent.id,
                                                                        ))
                                                                  ? 'secondary'
                                                                  : 'outline'
                                                        }
                                                        className="shrink-0 text-[11px]"
                                                    >
                                                        {modeLabel}
                                                    </Badge>
                                                </label>

                                                {hasChildren && (
                                                    <div className="divide-y border-t">
                                                        {visibleChildren.map(
                                                            (child) => {
                                                                const isChecked =
                                                                    selectedMenuIds.includes(
                                                                        child.id,
                                                                    );
                                                                return (
                                                                    <label
                                                                        key={
                                                                            child.id
                                                                        }
                                                                        className="hover:bg-accent/40 flex cursor-pointer items-center justify-between gap-3 py-2 pr-3.5 pl-9 transition-colors"
                                                                    >
                                                                        <div className="flex min-w-0 items-center gap-2.5">
                                                                            <Checkbox
                                                                                checked={
                                                                                    isChecked
                                                                                }
                                                                                onCheckedChange={() =>
                                                                                    toggleChildMenu(
                                                                                        parent,
                                                                                        child.id,
                                                                                        allChildren,
                                                                                    )
                                                                                }
                                                                            />
                                                                            <div className="min-w-0">
                                                                                <div className="truncate text-sm font-medium">
                                                                                    {t(
                                                                                        child.label,
                                                                                    )}
                                                                                </div>
                                                                                {child.route && (
                                                                                    <div className="text-muted-foreground truncate font-mono text-[11px]">
                                                                                        {
                                                                                            child.route
                                                                                        }
                                                                                    </div>
                                                                                )}
                                                                            </div>
                                                                        </div>
                                                                        <span
                                                                            className={cn(
                                                                                'text-xs font-medium',
                                                                                isChecked
                                                                                    ? 'text-foreground'
                                                                                    : 'text-muted-foreground',
                                                                            )}
                                                                        >
                                                                            {isChecked
                                                                                ? t(
                                                                                      'Visible',
                                                                                  )
                                                                                : t(
                                                                                      'Off',
                                                                                  )}
                                                                        </span>
                                                                    </label>
                                                                );
                                                            },
                                                        )}
                                                    </div>
                                                )}
                                            </div>
                                        );
                                    },
                                )
                            )}
                        </div>

                        <div className="flex items-center justify-between border-t pt-2">
                            <div className="flex items-center gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() =>
                                        setSelectedMenuIds(
                                            (menus || [])
                                                .filter(
                                                    (m) =>
                                                        m.key !== 'dashboard' &&
                                                        m.route !==
                                                            '/dashboard' &&
                                                        m.route !== '/chat' &&
                                                        m.route !== '/docs',
                                                )
                                                .map((m) => m.id),
                                        )
                                    }
                                >
                                    {t('Select all')}
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => setSelectedMenuIds([])}
                                >
                                    {t('Clear')}
                                </Button>
                            </div>
                            <Button
                                onClick={handleSaveMenus}
                                disabled={syncMenus.isPending}
                            >
                                {syncMenus.isPending
                                    ? t('Saving...')
                                    : t('Save Menus')}
                            </Button>
                        </div>
                    </TabsContent>
                </Tabs>
            </DialogContent>
        </Dialog>
    );
}
