<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile;

use App\CoreLayer\Enums\TaskStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\Act;
use App\Models\Board;
use App\Models\Bot;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\TaskCategory;
use App\Models\TaskQueue;
use App\Models\User;
use App\Models\WorkflowStatus;
use App\Models\WorkflowTransition;
use App\Services\BotService;
use App\Services\TaskLogger;
use App\Services\WorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Orchid\Platform\Models\Role;

class WorkspaceController extends Controller
{
    public function roles(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        if (!$actor->hasAccess('platform.systems.roles') && !$actor->hasAccess('platform.systems.users')) {
            abort(403, 'Нет доступа к ролям');
        }

        $roles = Role::query()
            ->withCount('users')
            ->orderBy('name')
            ->get()
            ->map(fn (Role $r) => [
                'id' => (int) $r->id,
                'slug' => (string) $r->slug,
                'name' => (string) $r->name,
                'users_count' => (int) ($r->users_count ?? 0),
                'permissions' => array_keys(array_filter((array) ($r->permissions ?? []))),
            ])
            ->values();

        return response()->json(['roles' => $roles]);
    }

    public function boards(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        if (!$actor->hasAccess('platform.systems.tasks') && !$actor->hasAccess('platform.systems.my_tasks')) {
            abort(403);
        }

        $boards = Board::query()->with('project')->orderByDesc('is_default')->orderBy('name')->get();
        $boardId = (int) $request->query('board_id', $boards->first()?->id ?? 0);
        $projectId = (int) $request->query('project_id', 0);

        $statuses = WorkflowStatus::query()->where('is_active', true)->orderBy('sort_order')->get();
        if ($statuses->isEmpty()) {
            $columns = collect(TaskStatusEnum::cases())->map(fn (TaskStatusEnum $s) => [
                'slug' => $s->value,
                'name' => $s->label(),
                'color' => $s->color(),
            ])->values();
        } else {
            $columns = $statuses->map(fn (WorkflowStatus $s) => [
                'slug' => (string) $s->slug,
                'name' => (string) $s->name,
                'color' => (string) ($s->color ?: '#3b82f6'),
            ])->values();
        }

        $taskQuery = Task::query()
            ->with(['project', 'executor', 'queue'])
            ->orderByDesc('id')
            ->limit(250);

        if ($projectId > 0) {
            $taskQuery->where('project_id', $projectId);
        } elseif ($boardId > 0 && ($selectedBoard = $boards->firstWhere('id', $boardId)) && $selectedBoard->project_id) {
            $taskQuery->where('project_id', $selectedBoard->project_id);
        }

        if (!$actor->hasAccess('platform.systems.tasks')) {
            $uid = (int) $actor->id;
            $taskQuery->where('executor_id', $uid);
        }

        $tasks = $taskQuery->get()->map(fn (Task $t) => [
            'id' => (int) $t->id,
            'key' => $t->displayKey(),
            'name' => (string) $t->name,
            'status' => (string) $t->status,
            'priority' => (string) ($t->priority ?? 'normal'),
            'project' => $t->project?->name,
            'executor' => $t->executor?->name,
            'end_label' => $t->end_datetime?->format('d.m H:i'),
        ])->values();

        return response()->json([
            'boards' => $boards->map(fn (Board $b) => [
                'id' => (int) $b->id,
                'name' => (string) $b->name,
                'type' => (string) ($b->type ?? 'kanban'),
                'project_id' => $b->project_id ? (int) $b->project_id : null,
                'project_name' => $b->project?->name,
            ])->values(),
            'active_board_id' => $boardId,
            'columns' => $columns,
            'tasks' => $tasks,
        ]);
    }

    public function createBoard(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        if (!$actor->hasAccess('platform.systems.tasks')) {
            abort(403);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'type' => ['nullable', 'string', 'in:kanban,scrum'],
        ]);

        $board = Board::query()->create([
            'name' => trim($data['name']),
            'project_id' => $data['project_id'] ?? null,
            'type' => $data['type'] ?? 'kanban',
            'created_by' => $actor->id,
        ]);

        return response()->json(['board' => $board], 201);
    }

    public function moveBoardTask(Request $request, WorkflowService $workflows): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validate([
            'task_id' => ['required', 'integer', 'exists:tasks,id'],
            'status' => ['required', 'string', 'max:64'],
        ]);

        $task = Task::query()->findOrFail((int) $data['task_id']);
        if (!$actor->hasAccess('platform.systems.tasks') && (int) $task->executor_id !== (int) $actor->id) {
            abort(403);
        }

        try {
            $updated = $workflows->changeStatus($task, $actor, $data['status']);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => collect($e->errors())->flatten()->first() ?: 'Переход запрещён',
                'errors' => $e->errors(),
            ], 422);
        }

        return response()->json(['ok' => true, 'status' => $updated->status]);
    }

    public function sprints(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        if (!$actor->hasAccess('platform.systems.tasks') && !$actor->hasAccess('platform.systems.my_tasks')) {
            abort(403);
        }

        $sprints = Sprint::query()
            ->with(['project', 'board'])
            ->orderByDesc('id')
            ->get()
            ->map(fn (Sprint $s) => [
                'id' => (int) $s->id,
                'name' => (string) $s->name,
                'goal' => (string) ($s->goal ?? ''),
                'status' => (string) ($s->status ?? 'planned'),
                'project_name' => $s->project?->name,
                'board_name' => $s->board?->name,
                'start_date' => $s->start_date?->format('Y-m-d'),
                'end_date' => $s->end_date?->format('Y-m-d'),
            ])
            ->values();

        return response()->json(['sprints' => $sprints]);
    }

    public function createSprint(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        if (!$actor->hasAccess('platform.systems.tasks')) {
            abort(403);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'goal' => ['nullable', 'string', 'max:500'],
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
        ]);

        $sprint = Sprint::query()->create([
            'name' => trim($data['name']),
            'goal' => $data['goal'] ?? null,
            'project_id' => $data['project_id'] ?? null,
            'status' => 'planned',
            'start_date' => $data['start_date'] ?? null,
            'end_date' => $data['end_date'] ?? null,
            'created_by' => $actor->id,
        ]);

        return response()->json(['sprint' => $sprint], 201);
    }

    public function updateSprintStatus(Request $request, Sprint $sprint): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        if (!$actor->hasAccess('platform.systems.tasks')) {
            abort(403);
        }

        $data = $request->validate([
            'status' => ['required', 'in:planned,active,closed,completed'],
        ]);

        $sprint->status = $data['status'] === 'completed' ? 'closed' : $data['status'];
        $sprint->save();

        return response()->json(['ok' => true, 'status' => $sprint->status]);
    }

    public function workflow(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        if (!$actor->hasAccess('platform.systems.tasks') && !$actor->hasAccess('platform.systems.my_tasks')) {
            abort(403);
        }

        $statuses = WorkflowStatus::query()->orderBy('sort_order')->get();
        $transitions = WorkflowTransition::query()->with(['fromStatus', 'toStatus'])->get();

        return response()->json([
            'statuses' => $statuses,
            'transitions' => $transitions->map(fn (WorkflowTransition $t) => [
                'id' => (int) $t->id,
                'name' => (string) ($t->name ?? ''),
                'from' => $t->fromStatus?->name ?? $t->from_status_id,
                'to' => $t->toStatus?->name ?? $t->to_status_id,
            ])->values(),
        ]);
    }

    public function acts(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        if (!$actor->hasAccess('platform.systems.acts')) {
            abort(403, 'Нет доступа к актам');
        }

        $acts = Act::query()
            ->with('project')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (Act $a) => [
                'id' => (int) $a->id,
                'number' => (string) ($a->number ?? '#' . $a->id),
                'date' => (string) ($a->date ?? ''),
                'project_name' => $a->project?->name,
                'customer' => (string) ($a->customer ?? ''),
                'executor' => (string) ($a->executor ?? ''),
                'total_hours' => $a->total_hours,
                'total_tasks' => $a->total_tasks,
                'status' => (string) ($a->status ?? ''),
            ])
            ->values();

        return response()->json(['acts' => $acts]);
    }

    public function categories(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        if (
            !$actor->hasAccess('platform.systems.task_categories')
            && !$actor->hasAccess('platform.systems.tasks')
            && !$actor->hasAccess('platform.systems.my_tasks')
            && !$actor->hasAccess('platform.systems.client.project.tasks')
        ) {
            abort(403, 'Нет доступа к категориям');
        }

        $query = TaskCategory::query()->orderBy('name');
        if ($actor->hasAccess('platform.systems.tasks') || $actor->hasAccess('platform.systems.task_categories')) {
            $query->withCount('tasks');
        }

        return response()->json(['categories' => $query->get()]);
    }

    public function createCategory(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        if (!$actor->hasAccess('platform.systems.task_categories') && !$actor->hasAccess('platform.systems.tasks')) {
            abort(403);
        }
        $data = $request->validate(['name' => ['required', 'string', 'min:2', 'max:120']]);
        $cat = TaskCategory::query()->create(['name' => trim($data['name'])]);
        return response()->json(['category' => $cat], 201);
    }

    public function deleteCategory(Request $request, TaskCategory $category): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        if (!$actor->hasAccess('platform.systems.task_categories') && !$actor->hasAccess('platform.systems.tasks')) {
            abort(403);
        }
        $category->delete();
        return response()->json(['ok' => true]);
    }

    public function queues(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        if (
            !$actor->hasAccess('platform.systems.tasks')
            && !$actor->hasAccess('platform.systems.my_tasks')
            && !$actor->hasAccess('platform.systems.client.project.tasks')
        ) {
            abort(403, 'Нет доступа к очередям');
        }

        $queues = TaskQueue::query()->orderBy('key')->get();
        return response()->json(['queues' => $queues]);
    }

    public function createQueue(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        if (!$actor->hasAccess('platform.systems.tasks')) {
            abort(403);
        }
        $data = $request->validate([
            'key' => ['required', 'string', 'min:2', 'max:16', 'unique:task_queues,key'],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'description' => ['nullable', 'string', 'max:300'],
        ]);
        $q = TaskQueue::query()->create([
            'key' => strtoupper(trim($data['key'])),
            'name' => trim($data['name']),
            'description' => $data['description'] ?? null,
            'next_number' => 1,
            'is_active' => true,
        ]);
        return response()->json(['queue' => $q], 201);
    }

    public function deleteQueue(Request $request, TaskQueue $queue): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        if (!$actor->hasAccess('platform.systems.tasks')) {
            abort(403);
        }
        $queue->delete();
        return response()->json(['ok' => true]);
    }

    public function bots(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        if (!$actor->hasAccess('platform.systems.bots')) {
            abort(403, 'Нет доступа к ботам');
        }

        $bots = Bot::query()->orderByDesc('id')->get();
        return response()->json([
            'bots' => $bots->map(fn (Bot $b) => [
                'id' => (int) $b->id,
                'name' => (string) $b->name,
                'username' => (string) $b->username,
                'description' => (string) ($b->description ?? ''),
                'token_hint' => (string) ($b->token_hint ?? ''),
                'is_active' => (bool) $b->is_active,
                'can_join_groups' => (bool) $b->can_join_groups,
                'webhook_url' => (string) ($b->webhook_url ?? ''),
            ])->values(),
            'api_base' => url('/api/bot'),
        ]);
    }

    public function createBot(Request $request, BotService $bots): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        if (!$actor->hasAccess('platform.systems.bots')) {
            abort(403);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'username' => ['required', 'string', 'min:3', 'max:64', 'unique:bots,username'],
            'description' => ['nullable', 'string', 'max:300'],
            'webhook_url' => ['nullable', 'url', 'max:300'],
        ]);

        $created = $bots->create($actor, $data);
        $bot = $created['bot'];

        if (!empty($data['webhook_url'])) {
            $bot = $bots->update($bot, $actor, ['webhook_url' => $data['webhook_url']]);
        }

        return response()->json([
            'bot' => $bot,
            'plain_token' => $created['token'],
        ], 201);
    }

    public function toggleBot(Request $request, Bot $bot): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        if (!$actor->hasAccess('platform.systems.bots')) {
            abort(403);
        }
        $bot->is_active = !$bot->is_active;
        $bot->save();
        return response()->json(['is_active' => (bool) $bot->is_active]);
    }
}
