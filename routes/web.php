<?php

use App\Modules\DashboardCatalog\Presentation\Http\Controllers\TableauDashboardController;
use App\Modules\Identity\Presentation\Http\Controllers\Admin\AccessAuditController;
use App\Modules\Identity\Presentation\Http\Controllers\OrgLevelController;
use App\Modules\Identity\Presentation\Http\Controllers\OrgUnitController;
use App\Modules\Identity\Presentation\Http\Controllers\RBAC\MenuController;
use App\Modules\Identity\Presentation\Http\Controllers\RBAC\PermissionController;
use App\Modules\Identity\Presentation\Http\Controllers\RBAC\RoleController;
use App\Modules\Identity\Presentation\Http\Controllers\RBAC\UserController;
use App\Modules\Identity\Presentation\Http\Controllers\RBAC\UserRoleController;
use App\Modules\KnowledgeBase\Presentation\Http\Controllers\DocumentationController;
use App\Modules\Workload\Presentation\Http\Controllers\DashboardPageController;
use App\Modules\Workload\Presentation\Http\Controllers\GlobalIssuesPageController;
use App\Modules\Workload\Presentation\Http\Controllers\ImportWorkloadController;
use App\Modules\Workload\Presentation\Http\Controllers\ProjectIndexPageController;
use App\Modules\Workload\Presentation\Http\Controllers\ShowProjectPageController;
use App\Modules\Workload\Presentation\Http\Controllers\WorkspaceIssuesPageController;
use App\Shared\Presentation\Http\Controllers\LocaleController;
use Illuminate\Support\Facades\Route;

// Landing page baru. Halaman lama (resources/js/pages/welcome.tsx) hanya disembunyikan, tidak dihapus.
Route::inertia('/', 'landing')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', DashboardPageController::class)->name('dashboard');
    Route::inertia('/workspaces', 'Workspaces/Index')->middleware('can:workspaces.view')->name('workspaces.index');
    Route::get('/workspaces/{workspace_id}/issues', WorkspaceIssuesPageController::class)->name('workspaces.issues');

    // Placeholder routes untuk fitur yang belum di-build UI-nya (DRY Principle)
    Route::get('/projects', ProjectIndexPageController::class)->name('projects.index');
    Route::get('/projects/{project}', ShowProjectPageController::class)->name('projects.show');
    Route::get('/issues', GlobalIssuesPageController::class)->name('issues.index');
    Route::inertia('/chat', 'Chat/Index')->name('chat.index');
    // Laporan seluruh project (1 layar, bisa diekspor gambar) + rekap owner.
    Route::inertia('/reports/projects', 'Reports/Projects')->middleware('can:reports.view')->name('reports.projects');
    Route::get('/users', fn () => redirect('/settings/rbac'))->name('users.index');

    // Modul Katalog Dashboard Tableau (pencatatan dashboard existing & baru)
    Route::get('/dashboards', [TableauDashboardController::class, 'index'])->middleware('can:dashboards.view')->name('dashboards.index');
    Route::post('/dashboards', [TableauDashboardController::class, 'store'])->middleware('can:dashboards.create')->name('dashboards.store');
    Route::put('/dashboards/{id}', [TableauDashboardController::class, 'update'])->middleware('can:dashboards.edit')->name('dashboards.update');
    Route::delete('/dashboards/{id}', [TableauDashboardController::class, 'destroy'])->middleware('can:dashboards.delete')->name('dashboards.destroy');

    // Modul RBAC (Khusus Superadmin)
    Route::middleware('can:manage-rbac')->prefix('api/rbac')->group(function () {
        Route::get('/roles', [RoleController::class, 'index']);
        Route::post('/roles', [RoleController::class, 'store']);
        Route::get('/roles/{id}', [RoleController::class, 'show']);
        Route::put('/roles/{id}', [RoleController::class, 'update']);
        Route::delete('/roles/{id}', [RoleController::class, 'destroy']);
        Route::match(['put', 'post'], '/roles/{id}/permissions', [RoleController::class, 'syncPermissions']);
        Route::match(['put', 'post'], '/roles/{id}/menus', [RoleController::class, 'syncMenus']);

        Route::get('/permissions', [PermissionController::class, 'index']);
        Route::get('/menus', [MenuController::class, 'index']);

        Route::get('/users', [UserController::class, 'index']);
        Route::post('/users', [UserController::class, 'store']);
        Route::post('/users/bulk', [UserController::class, 'bulkStore']);
        Route::put('/users/{id}', [UserController::class, 'update']);

        Route::post('/user-roles/assign', [UserRoleController::class, 'assign']);
        Route::post('/user-roles/revoke', [UserRoleController::class, 'revoke']);
    });

    Route::middleware('can:audit.view')->prefix('api/admin')->group(function () {
        Route::get('/access-logs', [AccessAuditController::class, 'accessLogs']);
        Route::get('/audit-logs', [AccessAuditController::class, 'auditLogs']);
    });

    Route::middleware(['can:audit.export', 'throttle:exports'])->prefix('api/admin')->group(function () {
        Route::get('/access-logs/export', [AccessAuditController::class, 'exportAccessLogs']);
        Route::get('/audit-logs/export', [AccessAuditController::class, 'exportAuditLogs']);
    });
    // Modul Organisasi (Struktur Level & Unit)
    Route::middleware('can:manage-rbac')->group(function () {
        Route::prefix('api/org-levels')->group(function () {
            Route::get('/', [OrgLevelController::class, 'index']);
            Route::post('/', [OrgLevelController::class, 'store']);
            Route::put('/{id}', [OrgLevelController::class, 'update']);
            Route::delete('/{id}', [OrgLevelController::class, 'destroy']);
        });

        Route::prefix('api/org-units')->group(function () {
            Route::get('/', [OrgUnitController::class, 'index']);
            Route::post('/', [OrgUnitController::class, 'store']);
            Route::put('/{id}', [OrgUnitController::class, 'update']);
            Route::delete('/{id}', [OrgUnitController::class, 'destroy']);
        });
    });
});

require __DIR__.'/settings.php';

Route::post('/locale', [LocaleController::class, 'update'])->name('locale.update');

Route::middleware(['auth'])->group(function () {
    Route::get('/docs/{slug?}', [DocumentationController::class, 'show'])->name('docs.show');

    Route::middleware('can:manage-rbac')->group(function () {
        Route::get('/admin/docs', fn () => redirect('/settings/docs'));

        Route::get('/admin/import-workload', [ImportWorkloadController::class, 'index'])->name('admin.import-workload.index');
        Route::post('/admin/import-workload', [ImportWorkloadController::class, 'store'])
            ->middleware('throttle:imports')
            ->name('admin.import-workload.store');
    });
});
