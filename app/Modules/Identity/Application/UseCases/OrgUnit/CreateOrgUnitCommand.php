<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application\UseCases\OrgUnit;

use App\Modules\Identity\Application\Services\OrgUnitTreeService;
use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\OrgUnitModel;
use Illuminate\Support\Facades\DB;

final class CreateOrgUnitCommand
{
    public function __construct(
        private readonly OrgUnitTreeService $treeService = new OrgUnitTreeService
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function execute(array $attributes): OrgUnitModel
    {
        return DB::transaction(function () use ($attributes): OrgUnitModel {
            $newUnit = OrgUnitModel::create($attributes);
            $parentId = isset($attributes['parent_id']) && is_string($attributes['parent_id'])
                ? $attributes['parent_id']
                : null;
            $this->treeService->registerUnit($newUnit->id, $parentId);

            return $newUnit;
        });
    }
}
