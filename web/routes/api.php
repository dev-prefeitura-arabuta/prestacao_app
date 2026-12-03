<?php

use App\Http\Controllers\Api\MobileApiController;
use Illuminate\Support\Facades\Route;

Route::prefix('mobile')->group(function () {
    // Públicas
    Route::get('ping', [MobileApiController::class, 'ping']);
    Route::get('quick-users', [MobileApiController::class, 'quickLoginUsers']);
    Route::post('login', [MobileApiController::class, 'login'])->middleware('throttle:login');
    Route::post('forgot-password', [MobileApiController::class, 'forgotPassword'])->middleware('throttle:password-reset');
    Route::post('reset-password/verify', [MobileApiController::class, 'verifyResetCode'])->middleware('throttle:password-reset');
    Route::post('reset-password', [MobileApiController::class, 'resetPassword'])->middleware('throttle:password-reset');
    Route::post('logout', [MobileApiController::class, 'logout']);
    Route::get('avatar/{id}', [MobileApiController::class, 'avatar'])->whereNumber('id');

    // Usuário autenticado (inclui a conta de desenvolvedor): somente o próprio perfil
    Route::middleware('auth.mobile')->group(function () {
        Route::get('me', [MobileApiController::class, 'me']);
        Route::post('profile', [MobileApiController::class, 'updateProfile']);
        Route::delete('profile/avatar', [MobileApiController::class, 'removeAvatar']);
    });

    // Área de negócio (a conta de desenvolvedor usa só o painel web)
    // 'readonly': o Visualizador consulta tudo, mas não grava nada.
    Route::middleware(['auth.mobile', 'mobile.business', 'readonly'])->group(function () {
        Route::get('accountabilities', [MobileApiController::class, 'accountabilities']);
        Route::get('accountabilities/{id}', [MobileApiController::class, 'showAccountability'])->whereNumber('id');
        Route::post('accountabilities/{id}/upload/{itemNumber}', [MobileApiController::class, 'uploadAttachment'])
            ->whereNumber('id')
            ->whereNumber('itemNumber');
        Route::post('accountabilities/{id}/submit', [MobileApiController::class, 'submitAccountability'])
            ->whereNumber('id');
        Route::post('accountabilities/{id}/rag-ask', [MobileApiController::class, 'ragAsk'])
            ->whereNumber('id');
        Route::get('attachments/{attachmentId}/preview', [MobileApiController::class, 'previewAttachment'])
            ->whereNumber('attachmentId')
            ->name('mobile.attachments.preview');
        Route::delete('attachments/{attachmentId}', [MobileApiController::class, 'deleteAttachment'])
            ->whereNumber('attachmentId');

        // Sininho: cada usuário vê as próprias notificações (admin: atividades; usuário: cobranças recebidas)
        Route::get('notifications', [MobileApiController::class, 'notifications']);
        Route::post('notifications/toggle', [MobileApiController::class, 'toggleNotifications']);
        Route::post('notifications/read-all', [MobileApiController::class, 'markAllNotificationsRead']);
        Route::post('notifications/{id}/read', [MobileApiController::class, 'markNotificationRead'])->whereNumber('id');
    });

    // Administrador e Visualizador: consultas
    Route::middleware(['auth.mobile:staff', 'mobile.business', 'readonly'])->group(function () {
        Route::get('review-queue', [MobileApiController::class, 'reviewQueue']);
        Route::get('pending-by-user', [MobileApiController::class, 'pendingByUser']);
        Route::get('annual-history', [MobileApiController::class, 'annualHistory']);
        Route::get('audit-history', [MobileApiController::class, 'auditHistory']);
    });

    // Somente administradores
    Route::middleware(['auth.mobile:admin', 'mobile.business'])->group(function () {
        Route::post('accountabilities', [MobileApiController::class, 'createAccountability']);
        Route::get('checklist-items', [MobileApiController::class, 'checklistItems']);
        Route::post('accountabilities/{id}/remind-whatsapp', [MobileApiController::class, 'remindWhatsapp'])
            ->whereNumber('id');
        Route::post('accountabilities/{id}/items/{itemNumber}/status', [MobileApiController::class, 'updateItemStatus'])
            ->whereNumber('id')
            ->whereNumber('itemNumber');
        Route::post('accountabilities/{id}/confirm-sent', [MobileApiController::class, 'confirmAllSent'])
            ->whereNumber('id');
        Route::get('users', [MobileApiController::class, 'usersList']);
        Route::get('users/{id}', [MobileApiController::class, 'showUser'])->whereNumber('id');
        Route::post('users/{id}', [MobileApiController::class, 'updateUser'])->whereNumber('id');
        Route::get('settings-summary', [MobileApiController::class, 'settingsSummary']);
    });
});
