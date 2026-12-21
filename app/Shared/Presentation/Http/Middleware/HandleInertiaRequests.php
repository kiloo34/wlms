<?php

namespace App\Shared\Presentation\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    public static function forgetUserPermissions(int|string $userId): void
    {
        $key = "auth:perm:u_ver:{$userId}";
        $current = (int) Cache::get($key, 0);
        Cache::forever($key, $current + 1);
    }

    public static function bumpGlobalPermissionsVersion(): void
    {
        $key = 'auth:perm:g_ver';
        $current = (int) Cache::get($key, 0);
        Cache::forever($key, $current + 1);
    }

    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        $menus = [];
        $permissions = [];
        $scopedPermissions = [];
        $roles = [];

        if ($user) {
            $globalVer = (int) Cache::get('auth:perm:g_ver', 0);
            $userVer = (int) Cache::get("auth:perm:u_ver:{$user->id}", 0);
            $cacheKey = "auth:perm:v2:{$user->id}:g{$globalVer}:u{$userVer}";

            /** @var array{menus: array<int, array<string, mixed>>, permissions: array<int, string>, scoped_permissions?: array<string, array<int, string>>, roles: array<int, string>} $authz */
            $authz = Cache::flexible($cacheKey, [300, 600], function () use ($user): array {
                $user->loadMissing(['userRoles.role.permissions', 'userRoles.role.menus']);

                $uniqueMenus = [];
                $permissions = [];
                $scopedPermissions = [];
                $roles = [];

                foreach ($user->userRoles as $userRole) {
                    if ($userRole->role) {
                        $isGlobal = $userRole->context_type === null
                            || strtoupper((string) $userRole->context_type) === 'GLOBAL'
                            || $userRole->context_id === null;

                        $expandedRolePerms = [];
                        foreach ($userRole->role->permissions as $perm) {
                            $expandedRolePerms[] = $perm->name;
                            // Implied permissions untuk frontend
                            if (str_ends_with($perm->name, ':manage')) {
                                $module = explode(':', $perm->name)[0];
                                $expandedRolePerms[] = "{$module}:view";
                                $expandedRolePerms[] = "{$module}:create";
                                $expandedRolePerms[] = "{$module}:edit";
                                $expandedRolePerms[] = "{$module}:assign";
                                $expandedRolePerms[] = "{$module}:delete";
                            }
                        }

                        if ($isGlobal) {
                            array_push($permissions, ...$expandedRolePerms);
                            $roles[] = $userRole->role->name;
                        } else {
                            $scopeKey = strtoupper((string) $userRole->context_type).':'.$userRole->context_id;
                            $scopedPermissions[$scopeKey] = array_values(array_unique(array_merge(
                                $scopedPermissions[$scopeKey] ?? [],
                                $expandedRolePerms,
                            )));
                        }

                        foreach ($userRole->role->menus as $menu) {
                            if (! $menu->is_active) {
                                continue;
                            }

                            // Store by ID to ensure uniqueness across multiple roles
                            // Kirim parent + child agar Sidebar dapat merender dropdown atau auto-promote 1 child
                            $uniqueMenus[$menu->id] = [
                                'id' => $menu->id,
                                'parent_id' => $menu->parent_id,
                                'key' => $menu->key,
                                'title' => $menu->label,
                                'url' => $menu->route,
                                'icon_name' => $menu->icon,
                                'order' => $menu->sort_order ?? 0,
                            ];
                        }
                    }
                }

                $menus = array_values($uniqueMenus);
                usort($menus, fn ($a, $b) => $a['order'] <=> $b['order']);

                $permissions = array_values(array_unique($permissions));
                $roles = array_values(array_unique($roles));

                // Cek menggunakan Gate yang sudah didefinisikan
                $isSuperAdmin = Gate::allows('manage-rbac');

                if ($isSuperAdmin) {
                    // Jika Superadmin belum di-assign menu spesifik, muat seluruh menu aktif secara dinamis dari DB
                    if (empty($menus)) {
                        $menus = $user->getAllActiveMenus();
                    }
                    // '*' artinya memiliki semua hak akses
                    $permissions = ['*'];
                }

                return [
                    'menus' => $menus,
                    'permissions' => $permissions,
                    'scoped_permissions' => $scopedPermissions,
                    'roles' => $roles,
                ];
            });

            $menus = $authz['menus'];
            $permissions = $authz['permissions'];
            $scopedPermissions = $authz['scoped_permissions'] ?? [];
            $roles = $authz['roles'];

            $user->loadMissing(['orgUnit.level', 'orgUnit.lineage.level']);
            $user->unsetRelation('userRoles');
        }

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user ? array_merge($user->toArray(), [
                    'menus' => $menus,
                    'permissions' => array_values($permissions),
                    'scoped_permissions' => $scopedPermissions,
                    'roles' => array_values($roles),
                ]) : null,
            ],

            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'locale' => app()->getLocale(),
            'available_locales' => config('app.available_locales', [
                'en' => 'English',
                'id' => 'Indonesia',
            ]),
            'translations' => function () {
                $path = base_path('lang/'.app()->getLocale().'.json');

                $json = file_exists($path) ? file_get_contents($path) : false;

                return $json !== false ? json_decode($json, true) : [];
            },
        ];

    }
}
