<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('menus') || DB::table('menus')->count() === 0) {
            return;
        }

        $now = now();

        // 1. Ensure top-level dropdown parents exist: Workload & Insights
        $workloadId = $this->upsertMenu('workload', [
            'parent_id' => null,
            'label' => 'Workload',
            'route' => null,
            'icon' => 'briefcase',
            'sort_order' => 20,
            'is_active' => true,
        ], $now);

        $insightsId = $this->upsertMenu('insights', [
            'parent_id' => null,
            'label' => 'Insights',
            'route' => null,
            'icon' => 'pie-chart',
            'sort_order' => 30,
            'is_active' => true,
        ], $now);

        // 2. Group Workload children: Workspaces, Projects, Issues
        $workloadChildren = [
            'workspaces' => ['label' => 'Workspaces', 'route' => '/workspaces', 'icon' => 'briefcase', 'sort_order' => 10],
            'projects' => ['label' => 'Projects', 'route' => '/projects', 'icon' => 'folder-kanban', 'sort_order' => 20],
            'issues' => ['label' => 'Issues', 'route' => '/issues', 'icon' => 'ticket', 'sort_order' => 30],
        ];
        $workloadChildIds = [];
        foreach ($workloadChildren as $key => $attrs) {
            $workloadChildIds[] = $this->upsertMenu($key, array_merge($attrs, [
                'parent_id' => $workloadId,
                'is_active' => true,
            ]), $now);
        }

        // 3. Group Insights children: Project Report, Dashboard Catalog
        $insightsChildren = [
            'reports.projects' => ['label' => 'Project Report', 'route' => '/reports/projects', 'icon' => 'pie-chart', 'sort_order' => 10],
            'dashboards' => ['label' => 'Dashboard Catalog', 'route' => '/dashboards', 'icon' => 'gauge', 'sort_order' => 20],
        ];
        $insightsChildIds = [];
        foreach ($insightsChildren as $key => $attrs) {
            $insightsChildIds[] = $this->upsertMenu($key, array_merge($attrs, [
                'parent_id' => $insightsId,
                'is_active' => true,
            ]), $now);
        }

        if (! Schema::hasTable('role_menus')) {
            return;
        }

        // 4. Preserve access for existing roles: attach parent whenever a role has any child
        $this->attachParentToRolesWithChildren($workloadId, $workloadChildIds);
        $this->attachParentToRolesWithChildren($insightsId, $insightsChildIds);

        // 5. Ensure Superadmin has the new parent & report menus
        if (Schema::hasTable('roles')) {
            $superadmin = DB::table('roles')->where('name', 'Superadmin')->first();
            if ($superadmin) {
                $superadminMenus = array_merge([$workloadId, $insightsId], $workloadChildIds, $insightsChildIds);
                foreach ($superadminMenus as $menuId) {
                    DB::table('role_menus')->insertOrIgnore([
                        'role_id' => $superadmin->id,
                        'menu_id' => $menuId,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('menus') || DB::table('menus')->count() === 0) {
            return;
        }

        DB::table('menus')
            ->whereIn('key', ['workspaces', 'projects', 'issues', 'dashboards', 'reports.projects'])
            ->update(['parent_id' => null, 'updated_at' => now()]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function upsertMenu(string $key, array $attributes, mixed $now): string
    {
        $existing = DB::table('menus')->where('key', $key)->first();
        if ($existing) {
            DB::table('menus')->where('id', $existing->id)->update(array_merge($attributes, [
                'updated_at' => $now,
            ]));

            return (string) $existing->id;
        }

        $id = Str::uuid()->toString();
        DB::table('menus')->insert(array_merge($attributes, [
            'id' => $id,
            'key' => $key,
            'created_at' => $now,
            'updated_at' => $now,
        ]));

        return $id;
    }

    /**
     * @param  array<int, string>  $childIds
     */
    private function attachParentToRolesWithChildren(string $parentId, array $childIds): void
    {
        if (empty($childIds)) {
            return;
        }

        $roleIds = DB::table('role_menus')
            ->whereIn('menu_id', $childIds)
            ->distinct()
            ->pluck('role_id');

        foreach ($roleIds as $roleId) {
            DB::table('role_menus')->insertOrIgnore([
                'role_id' => $roleId,
                'menu_id' => $parentId,
            ]);
        }
    }
};
