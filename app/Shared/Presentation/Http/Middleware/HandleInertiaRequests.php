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
        $roles = [];

        if ($user) {
            $globalVer = (int) Cache::get('auth:perm:g_ver', 0);
            $userVer = (int) Cache::get("auth:perm:u_ver:{$user->id}", 0);
            $cacheKey = "auth:perm:v2:{$user->id}:g{$globalVer}:u{$userVer}";

            /** @var array{menus: array<int, array<string, mixed>>, permissions: array<int, string>, roles: array<int, string>} $authz */
            $authz = Cache::flexible($cacheKey, [300, 600], function () use ($user): array {
                $user->loadMissing(['userRoles.role.permissions', 'userRoles.role.menus']);

                $uniqueMenus = [];
                $permissions = [];
                $roles = [];

                foreach ($user->userRoles as $userRole) {
                    if ($userRole->role) {
                        $isGlobal = $userRole->context_type === null
                            || strtoupper((string) $userRole->context_type) === 'GLOBAL'
                            || $userRole->context_id === null;

                        if ($isGlobal) {
                            foreach ($userRole->role->permissions as $perm) {
                                $permissions[] = $perm->name;
                                // Implied permissions untuk frontend
                                if (str_ends_with($perm->name, ':manage')) {
                                    $module = explode(':', $perm->name)[0];
                                    $permissions[] = "{$module}:view";
                                    $permissions[] = "{$module}:create";
                                    $permissions[] = "{$module}:edit";
                                    $permissions[] = "{$module}:assign";
                                    $permissions[] = "{$module}:delete";
                                }
                            }
                            $roles[] = $userRole->role->name;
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
                    // If superadmin has NO menus explicitly assigned, fallback to default hierarchical access
                    if (empty($menus)) {
                        $menus = [
                            ['id' => 'fallback-workload', 'parent_id' => null, 'key' => 'workload', 'title' => 'Workload', 'url' => null, 'icon_name' => 'briefcase', 'order' => 20],
                            ['id' => 'fallback-workspaces', 'parent_id' => 'fallback-workload', 'key' => 'workspaces', 'title' => 'Workspaces', 'url' => '/workspaces', 'icon_name' => 'briefcase', 'order' => 10],
                            ['id' => 'fallback-projects', 'parent_id' => 'fallback-workload', 'key' => 'projects', 'title' => 'Projects', 'url' => '/projects', 'icon_name' => 'folder-kanban', 'order' => 20],
                            ['id' => 'fallback-issues', 'parent_id' => 'fallback-workload', 'key' => 'issues', 'title' => 'Issues', 'url' => '/issues', 'icon_name' => 'ticket', 'order' => 30],
                            ['id' => 'fallback-insights', 'parent_id' => null, 'key' => 'insights', 'title' => 'Insights', 'url' => null, 'icon_name' => 'pie-chart', 'order' => 30],
                            ['id' => 'fallback-reports', 'parent_id' => 'fallback-insights', 'key' => 'reports.projects', 'title' => 'Project Report', 'url' => '/reports/projects', 'icon_name' => 'pie-chart', 'order' => 10],
                            ['id' => 'fallback-dashboards', 'parent_id' => 'fallback-insights', 'key' => 'dashboards', 'title' => 'Dashboard Catalog', 'url' => '/dashboards', 'icon_name' => 'gauge', 'order' => 20],
                        ];
                    }
                    // '*' artinya memiliki semua hak akses
                    $permissions = ['*'];
                }

                return [
                    'menus' => $menus,
                    'permissions' => $permissions,
                    'roles' => $roles,
                ];
            });

            $menus = $authz['menus'];
            $permissions = $authz['permissions'];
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
                    'roles' => array_values($roles),
                ]) : null,
            ],

            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'locale' => app()->getLocale(),
            'translations' => function () {
                $path = base_path('lang/'.app()->getLocale().'.json');

                $json = file_exists($path) ? file_get_contents($path) : false;

                return $json !== false ? json_decode($json, true) : [];
            },
        ];

    }
}
