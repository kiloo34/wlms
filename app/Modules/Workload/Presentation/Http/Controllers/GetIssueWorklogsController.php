<?php

declare(strict_types=1);

namespace App\Modules\Workload\Presentation\Http\Controllers;

use App\Modules\Workload\Application\Services\WorkloadAccessChecker;
use App\Modules\Workload\Infrastructure\Persistence\Eloquent\Models\WorklogModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class GetIssueWorklogsController
{
    public function __invoke(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        if (! $user || ! WorkloadAccessChecker::canViewIssue($user->id, $id)) {
            abort(403, 'Unauthorized.');
        }

        $worklogs = WorklogModel::with('author')
            ->where('issue_id', $id)
            ->orderBy('started_at', 'desc')
            ->get();

        return response()->json([
            'data' => $worklogs,
        ]);
    }
}
