<?php

declare(strict_types=1);

namespace App\Modules\Workload\Application\Queries;

use Illuminate\Support\Facades\DB;

final class GetPeopleDirectoryQuery
{
    /**
     * @return array<int, array{id: int, name: string, email: string, employee_id: mixed, org_unit_name: mixed}>
     */
    public function execute(): array
    {
        return DB::table('users')
            ->leftJoin('org_units', 'org_units.id', '=', 'users.org_unit_id')
            ->where('users.status', 'ACTIVE')
            ->orderBy('users.name')
            ->limit(2000)
            ->get(['users.id', 'users.name', 'users.email', 'users.employee_id', 'org_units.name as org_unit_name'])
            ->map(fn ($row): array => [
                'id' => (int) $row->id,
                'name' => (string) $row->name,
                'email' => (string) $row->email,
                'employee_id' => $row->employee_id,
                'org_unit_name' => $row->org_unit_name,
            ])
            ->values()
            ->all();
    }
}
