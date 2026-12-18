<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application\Queries;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class ListMenusQuery
{
    /**
     * @return Collection<int, \stdClass>
     */
    public function execute(): Collection
    {
        return DB::table('menus')->orderBy('sort_order')->get();
    }
}
