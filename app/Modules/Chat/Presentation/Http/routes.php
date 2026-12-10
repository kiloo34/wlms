<?php

declare(strict_types=1);

use App\Modules\Chat\Presentation\Http\Controllers\ChatController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum'])->prefix('chat')->group(function () {
    Route::get('/users', [ChatController::class, 'users']);
    Route::get('/contexts', [ChatController::class, 'contexts']);
    Route::get('/rooms', [ChatController::class, 'rooms']);
    Route::post('/rooms/direct', [ChatController::class, 'storeDirectRoom']);
    Route::post('/rooms/context', [ChatController::class, 'storeContextRoom']);
    Route::get('/rooms/{roomId}/messages', [ChatController::class, 'messages']);
    Route::post('/rooms/{roomId}/messages', [ChatController::class, 'sendMessage'])->middleware('throttle:60,1');
    Route::post('/rooms/{roomId}/read', [ChatController::class, 'markRead']);
    Route::post('/rooms/{roomId}/attachments', [ChatController::class, 'uploadAttachment'])->middleware('throttle:30,1');
    Route::get('/attachments/{attachmentId}/download', [ChatController::class, 'downloadAttachment']);
});
