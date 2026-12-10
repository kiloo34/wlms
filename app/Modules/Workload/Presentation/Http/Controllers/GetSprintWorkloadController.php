<?php

declare(strict_types=1);

namespace App\Modules\Workload\Presentation\Http\Controllers;

use App\Modules\Workload\Application\Queries\GetSprintWorkloadQuery;
use App\Modules\Workload\Application\Services\WorkloadAccessChecker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class GetSprintWorkloadController
{
    public function __construct(
        private readonly GetSprintWorkloadQuery $query,
    ) {}

    public function __invoke(Request $request, string $sprintId): JsonResponse
    {
        $user = $request->user();
        if (! $user || ! WorkloadAccessChecker::canViewSprint($user->id, $sprintId)) {
            abort(403, 'Unauthorized.');
        }

        return response()->json(['data' => $this->query->execute($sprintId)]);
    }
}
