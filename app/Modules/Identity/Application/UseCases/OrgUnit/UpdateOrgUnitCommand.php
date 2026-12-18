<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application\UseCases\OrgUnit;

use App\Modules\Identity\Application\Services\OrgUnitTreeService;
use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\OrgUnitModel;
use Illuminate\Support\Facades\DB;

final class UpdateOrgUnitCommand
{
    public function __construct(
        private readonly OrgUnitTreeService $treeService = new OrgUnitTreeService
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function execute(OrgUnitModel $unit, array $attributes): void
    {
        DB::transaction(function () use ($unit, $attributes): void {
            $oldParentId = $unit->parent_id;
            $rawNewParentId = array_key_exists('parent_id', $attributes) ? $attributes['parent_id'] : $oldParentId;
            $newParentId = is_string($rawNewParentId) ? $rawNewParentId : null;

            if ($newParentId === $unit->id) {
                abort(422, 'Cannot set an organization unit as its own parent.');
            }

            $unit->update($attributes);

            if ($oldParentId !== $newParentId) {
                $this->treeService->moveSubtree($unit->id, $newParentId);
            }
        });
    }
}
