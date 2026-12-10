<?php

declare(strict_types=1);

namespace App\Modules\Workload\Application\Queries;

use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final class GetWorkspaceMemberCandidatesQuery
{
    /**
     * Kandidat undangan: user ACTIVE yang belum menjadi member workspace.
     *
     * @return Collection<int, UserModel>
     */
    public function execute(string $workspaceId): Collection
    {
        return UserModel::select('id', 'name', 'email')
            ->where('status', 'ACTIVE')
            ->whereNotIn(
                'id',
                DB::table('workspace_members')->where('workspace_id', $workspaceId)->select('user_id')
            )
            ->orderBy('name')
            ->get();
    }
}
