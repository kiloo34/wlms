<?php

declare(strict_types=1);

namespace App\Modules\Workload\Presentation\Http\Controllers;

use App\Modules\Workload\Application\Queries\GetPeopleDirectoryQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Direktori user aktif untuk memilih owner project / owner tugas.
 */
final class PeopleDirectoryController
{
    public function __construct(
        private readonly GetPeopleDirectoryQuery $query,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        if (! $request->user()) {
            abort(401, 'Unauthenticated.');
        }

        return response()->json(['data' => $this->query->execute()]);
    }
}
