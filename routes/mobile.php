<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Mobile\AttachmentController;
use App\Http\Controllers\Api\Mobile\AuthController;
use App\Http\Controllers\Api\Mobile\CallController;
use App\Http\Controllers\Api\Mobile\ChatController;
use App\Http\Controllers\Api\Mobile\DashboardController;
use App\Http\Controllers\Api\Mobile\DeviceController;
use App\Http\Controllers\Api\Mobile\InviteController as MobileInviteController;
use App\Http\Controllers\Api\Mobile\ProjectController;
use App\Http\Controllers\Api\Mobile\TaskController;
use App\Http\Controllers\Api\Mobile\UserController;
use App\Http\Controllers\Api\Mobile\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::prefix('mobile')->group(function () {
    Route::post('login', [AuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('me', [AuthController::class, 'me']);
        Route::post('logout', [AuthController::class, 'logout']);

        Route::get('chats', [ChatController::class, 'index']);
        Route::get('chats/poll', [ChatController::class, 'poll']);
        Route::get('chats/search', [ChatController::class, 'search']);
        Route::get('chats/picker', [ChatController::class, 'picker']);
        Route::get('chats/interlocutors', [ChatController::class, 'interlocutors']);
        Route::post('chats/direct', [ChatController::class, 'createDirect']);
        Route::post('chats/group', [ChatController::class, 'createGroup']);
        Route::get('chats/{chat}', [ChatController::class, 'show']);
        Route::get('chats/{chat}/messages', [ChatController::class, 'history']);
        Route::post('chats/{chat}/messages', [ChatController::class, 'send']);
        Route::post('chats/{chat}/messages/delete', [ChatController::class, 'delete']);
        Route::post('chats/{chat}/messages/forward', [ChatController::class, 'forward']);
        Route::post('chats/{chat}/typing', [ChatController::class, 'typing']);
        Route::post('chats/{chat}/pin', [ChatController::class, 'pin']);
        Route::post('chats/{chat}/mute', [ChatController::class, 'mute']);

        Route::post('chats/{chat}/calls/start', [CallController::class, 'start']);
        Route::post('calls/{call}/join', [CallController::class, 'join']);
        Route::post('calls/{call}/leave', [CallController::class, 'leave']);
        Route::post('calls/{call}/end', [CallController::class, 'end']);

        Route::get('tasks', [TaskController::class, 'index']);
        Route::get('tasks/meta', [TaskController::class, 'meta']);
        Route::post('tasks', [TaskController::class, 'store']);
        Route::get('tasks/{task}', [TaskController::class, 'show']);
        Route::post('tasks/{task}/comments', [TaskController::class, 'comment']);
        Route::post('tasks/{task}/status', [TaskController::class, 'changeStatus']);

        Route::get('projects', [ProjectController::class, 'index']);
        Route::post('projects', [ProjectController::class, 'store']);

        Route::get('roles', [WorkspaceController::class, 'roles']);
        Route::get('boards', [WorkspaceController::class, 'boards']);
        Route::post('boards', [WorkspaceController::class, 'createBoard']);
        Route::post('boards/move-task', [WorkspaceController::class, 'moveBoardTask']);
        Route::get('sprints', [WorkspaceController::class, 'sprints']);
        Route::post('sprints', [WorkspaceController::class, 'createSprint']);
        Route::post('sprints/{sprint}/status', [WorkspaceController::class, 'updateSprintStatus']);
        Route::get('workflow', [WorkspaceController::class, 'workflow']);
        Route::get('acts', [WorkspaceController::class, 'acts']);
        Route::get('categories', [WorkspaceController::class, 'categories']);
        Route::post('categories', [WorkspaceController::class, 'createCategory']);
        Route::delete('categories/{category}', [WorkspaceController::class, 'deleteCategory']);
        Route::get('queues', [WorkspaceController::class, 'queues']);
        Route::post('queues', [WorkspaceController::class, 'createQueue']);
        Route::delete('queues/{queue}', [WorkspaceController::class, 'deleteQueue']);
        Route::get('bots', [WorkspaceController::class, 'bots']);
        Route::post('bots', [WorkspaceController::class, 'createBot']);
        Route::post('bots/{bot}/toggle', [WorkspaceController::class, 'toggleBot']);

        Route::get('dashboard', [DashboardController::class, 'summary']);

        Route::get('users', [UserController::class, 'index']);
        Route::get('users/meta', [UserController::class, 'meta']);
        Route::post('users', [UserController::class, 'store']);
        Route::post('users/{user}/impersonate', [UserController::class, 'impersonate']);

        Route::get('invites', [MobileInviteController::class, 'index']);
        Route::post('invites', [MobileInviteController::class, 'store']);

        Route::post('device/push-token', [DeviceController::class, 'storePushToken']);

        Route::get('attachments/{attachment}', [AttachmentController::class, 'show']);
    });
});
