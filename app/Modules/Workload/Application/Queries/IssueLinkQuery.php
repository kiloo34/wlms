<?php

declare(strict_types=1);

namespace App\Modules\Workload\Application\Queries;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class IssueLinkQuery
{
    public function findProjectKey(string $projectId): string
    {
        return (string) DB::table('projects')->where('id', $projectId)->value('key');
    }

    /**
     * @param  Collection<int, mixed>  $projectIds
     * @return Collection<string, string>
     */
    public function findProjectKeys(Collection $projectIds): Collection
    {
        /** @var Collection<string, string> */
        return DB::table('projects')->whereIn('id', $projectIds)->pluck('key', 'id');
    }

    /**
     * @param  Collection<int, mixed>  $linkTypeIds
     * @return Collection<string, string>
     */
    public function findLinkTypeSlugs(Collection $linkTypeIds): Collection
    {
        /** @var Collection<string, string> */
        return DB::table('issue_link_types')->whereIn('id', $linkTypeIds)->pluck('slug', 'id');
    }

    public function firstOrCreateLinkTypeId(string $slug): string
    {
        $typeId = DB::table('issue_link_types')->where('slug', $slug)->value('id');
        if (! $typeId) {
            $typeId = (string) Str::uuid();
            DB::table('issue_link_types')->insert([
                'id' => $typeId,
                'name' => Str::headline($slug),
                'slug' => $slug,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return (string) $typeId;
    }
}
