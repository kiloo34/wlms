<?php

declare(strict_types=1);

namespace App\Modules\Notification\Presentation\Http\Controllers;

use App\Modules\Notification\Application\UseCases\MarkNotificationsReadUseCase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class MarkNotificationsReadController
{
    public function __invoke(Request $request, MarkNotificationsReadUseCase $useCase): JsonResponse
    {
        $affected = $useCase->execute((int) $request->user()->id);

        return response()->json([
            'message' => 'Notifications marked as read.',
            'affected' => $affected,
        ]);
    }
}
