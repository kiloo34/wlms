<?php

declare(strict_types=1);

namespace App\Modules\Workload\Presentation\Http\Controllers;

use App\Modules\Workload\Application\Queries\GetDashboardDataQuery;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class DashboardPageController
{
    public function __construct(
        private readonly GetDashboardDataQuery $query
    ) {}

    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $userId = $user ? $user->id : 0;
        $orgUnitId = $user?->org_unit_id ? (string) $user->org_unit_id : null;

        [
            'accessible_project_ids' => $accessibleProjectIds,
            'active_projects' => $activeProjects,
        ] = $this->query->accessibleProjectIds($userId, $orgUnitId);

        $core = $this->query->executeCore($userId, $accessibleProjectIds, $activeProjects);

        return Inertia::render('dashboard', [
            ...$core,
            'recent_activities' => Inertia::defer(
                fn (): array => $this->query->executeRecentActivities($accessibleProjectIds)
            ),
        ]);
    }
}
