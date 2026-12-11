<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Mendaftarkan permission audit:* dan reports:* ke database produksi,
 * lalu memetakannya ke role Superadmin agar siap dikelola via Pengaturan RBAC.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Skip saat automated test agar tidak mengganggu isolasi fixture test.
        if (app()->environment('testing')) {
            return;
        }

        $superadmin = DB::table('roles')->where('name', 'Superadmin')->first();

        $permissions = [
            ['name' => 'audit:view', 'description' => 'View user access logs and system audit events'],
            ['name' => 'audit:export', 'description' => 'Export user access logs and audit events'],
            ['name' => 'audit:manage', 'description' => 'Full access to audit logs'],
            ['name' => 'reports:view', 'description' => 'View project, SLA, and aging reports'],
            ['name' => 'reports:export', 'description' => 'Export project, SLA, and aging reports'],
        ];

        foreach ($permissions as $perm) {
            $existing = DB::table('permissions')->where('name', $perm['name'])->first();
            $permId = $existing?->id;

            if (! $existing) {
                $permId = Str::uuid()->toString();
                DB::table('permissions')->insert([
                    'id' => $permId,
                    'name' => $perm['name'],
                    'description' => $perm['description'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            if ($superadmin && $permId) {
                $hasMapping = DB::table('role_permissions')
                    ->where('role_id', $superadmin->id)
                    ->where('permission_id', $permId)
                    ->exists();

                if (! $hasMapping) {
                    DB::table('role_permissions')->insert([
                        'role_id' => $superadmin->id,
                        'permission_id' => $permId,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        // Permission dibiarkan agar mapping role aktif tidak ikut terhapus.
    }
};
