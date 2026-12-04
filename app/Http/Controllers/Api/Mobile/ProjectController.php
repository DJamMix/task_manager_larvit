<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile;

use App\CoreLayer\Enums\TaskStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProjectController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->loadMissing('roles');

        if ($user->isGuestChat()) {
            abort(403, 'Нет доступа к проектам');
        }

        $query = Project::query()->orderBy('name');

        if (!$user->hasAccess('platform.systems.projects') && !$user->hasAccess('platform.systems.tasks')) {
            if ($user->isClientAccount()) {
                $ids = $user->projects()->pluck('projects.id');
                $query->whereIn('id', $ids);
            } else {
                // Сотрудник видит проекты, где у него есть задачи
                $uid = (int) $user->id;
                $query->whereHas('tasks', fn ($q) => $q->where('executor_id', $uid));
            }
        }

        $closed = [
            TaskStatusEnum::COMPLETED->value,
            TaskStatusEnum::CANCELED->value,
        ];

        $projects = $query
            ->withCount([
                'tasks as total_tasks',
                'tasks as active_tasks' => fn ($q) => $q->whereNotIn('status', $closed),
                'tasks as completed_tasks' => fn ($q) => $q->where('status', TaskStatusEnum::COMPLETED->value),
            ])
            ->get()
            ->map(fn (Project $p) => [
                'id' => (int) $p->id,
                'name' => (string) $p->name,
                'code' => (string) ($p->code ?? ''),
                'description' => (string) ($p->description ?? ''),
                'total_tasks' => (int) ($p->total_tasks ?? 0),
                'active_tasks' => (int) ($p->active_tasks ?? 0),
                'completed_tasks' => (int) ($p->completed_tasks ?? 0),
            ])
            ->values();

        return response()->json(['projects' => $projects]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (!$user->hasAccess('platform.systems.projects')) {
            abort(403, 'Нет права создавать проекты');
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'code' => ['nullable', 'string', 'max:20'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $project = Project::query()->create([
            'name' => trim($data['name']),
            'code' => $data['code'] ? strtoupper(trim($data['code'])) : null,
            'description' => $data['description'] ?? null,
        ]);

        return response()->json(['project' => $project], 201);
    }
}
