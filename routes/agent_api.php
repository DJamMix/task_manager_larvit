<?php

declare(strict_types=1);

use App\Http\Controllers\Api\McpController;
use App\Http\Controllers\Api\V1\AgentApiController;
use App\Http\Middleware\EnsureAgentAbility;
use App\Support\AgentTokenAbilities;
use Illuminate\Support\Facades\Route;

// Публичная спецификация OpenAPI и справка по MCP
Route::get('/v1/openapi.json', [AgentApiController::class, 'openapi']);
Route::get('/mcp', [McpController::class, 'info']);

// Streamable HTTP MCP Server (Bearer token с явными scopes)
Route::middleware(['auth:sanctum', EnsureAgentAbility::class])->group(function () {
    Route::post('/mcp', [McpController::class, 'handle']);
    Route::delete('/mcp', [McpController::class, 'destroy']);
});

// REST API /api/v1/* (пересечение прав пользователя ∩ abilities токена)
Route::prefix('v1')->middleware(['auth:sanctum'])->group(function () {
    Route::middleware(EnsureAgentAbility::class.':'.AgentTokenAbilities::TASKS_READ)->group(function () {
        Route::get('/context', [AgentApiController::class, 'context']);
        Route::get('/summary', [AgentApiController::class, 'summary']);
        Route::get('/tasks', [AgentApiController::class, 'listTasks']);
        Route::get('/tasks/{idOrKey}', [AgentApiController::class, 'showTask']);
        Route::get('/tasks/{idOrKey}/time', [AgentApiController::class, 'listTime']);
        Route::get('/boards', [AgentApiController::class, 'boards']);
        Route::get('/sprints', [AgentApiController::class, 'sprints']);
    });

    Route::post('/tasks', [AgentApiController::class, 'createTask'])
        ->middleware(EnsureAgentAbility::class.':'.AgentTokenAbilities::TASKS_CREATE);

    Route::middleware(EnsureAgentAbility::class.':'.AgentTokenAbilities::TASKS_UPDATE)->group(function () {
        Route::post('/tasks/batch-status', [AgentApiController::class, 'batchStatus']);
        Route::patch('/tasks/{idOrKey}', [AgentApiController::class, 'updateTask']);
        Route::post('/tasks/{idOrKey}/status', [AgentApiController::class, 'changeStatus']);
        Route::post('/tasks/{idOrKey}/links', [AgentApiController::class, 'linkTasks']);
    });

    Route::post('/tasks/{idOrKey}/comments', [AgentApiController::class, 'addComment'])
        ->middleware(EnsureAgentAbility::class.':'.AgentTokenAbilities::COMMENTS_WRITE);

    Route::post('/tasks/{idOrKey}/time', [AgentApiController::class, 'logTime'])
        ->middleware(EnsureAgentAbility::class.':'.AgentTokenAbilities::TIME_WRITE);

    Route::middleware(EnsureAgentAbility::class.':'.AgentTokenAbilities::BOARDS_WRITE)->group(function () {
        Route::post('/boards/move-task', [AgentApiController::class, 'moveBoardTask']);
        Route::post('/sprints/assign', [AgentApiController::class, 'assignSprint']);
    });

    Route::middleware(EnsureAgentAbility::class.':'.AgentTokenAbilities::CHATS_READ)->group(function () {
        Route::get('/chats', [AgentApiController::class, 'listChats']);
        Route::get('/chats/{chatId}/messages', [AgentApiController::class, 'chatMessages']);
    });

    Route::post('/chats/{chatId}/messages', [AgentApiController::class, 'sendChatMessage'])
        ->middleware(EnsureAgentAbility::class.':'.AgentTokenAbilities::CHATS_WRITE);
});
