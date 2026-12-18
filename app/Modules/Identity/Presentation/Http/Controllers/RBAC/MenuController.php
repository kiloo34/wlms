<?php

namespace App\Modules\Identity\Presentation\Http\Controllers\RBAC;

use App\Modules\Identity\Application\Queries\ListMenusQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;

class MenuController extends Controller
{
    public function index(ListMenusQuery $query): JsonResponse
    {
        try {
            $menus = $query->execute();

            return response()->json(['data' => $menus]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Gagal mengambil data menu',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
