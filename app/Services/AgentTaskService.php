<?php

declare(strict_types=1);

namespace App\Services;

use App\CoreLayer\Enums\TaskPriorityEnum;
use App\CoreLayer\Enums\TaskStatusEnum;
use App\CoreLayer\Enums\TaskTypeEnum;
use App\Models\Board;
use App\Models\Comment;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\TaskCategory;
use App\Models\TaskLink;
use App\Models\TaskQueue;
use App\Models\TrackingTime;
use App\Models\User;
use App\Models\WorkflowStatus;
use App\Support\AgentTokenAbilities;
use App\Support\RoleCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AgentTaskService
{
    public function __construct(
        private readonly ProjectContext $projectContext,
        private readonly WorkflowService $workflows,
        private readonly CommentService $comments,
        private readonly TaskLogger $logger,
        private readonly MessageHtmlRenderer $htmlRenderer,
    ) {}

    public function context(User $user, array $grantedAbilities): array
    {
        $user->loadMissing('roles');
        $isManager = $this->isTaskManager($user);
        $projects = $this->projectContext->projectsForUser($user);
        $projectIds = $projects->pluck('id')->all();

        $statuses = $this->activeStatuses();
        $categories = TaskCategory::query()->orderBy('name')->get(['id', 'name']);
        $queues = TaskQueue::query()->where('is_active', true)->orderBy('key')->get(['id', 'key', 'name']);

        $boards = Board::query()
            ->when(! $isManager && $projectIds !== [], fn ($q) => $q->whereIn('project_id', $projectIds)->orWhereNull('project_id'))
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get(['id', 'name', 'type', 'project_id', 'is_default']);

        $sprints = Sprint::query()
            ->whereIn('status', ['active', 'planned'])
            ->when(! $isManager && $projectIds !== [], fn ($q) => $q->whereIn('project_id', $projectIds)->orWhereNull('project_id'))
            ->orderByRaw("FIELD(status, 'active', 'planned')")
            ->orderByDesc('id')
            ->limit(20)
            ->get(['id', 'name', 'status', 'project_id', 'board_id', 'start_date', 'end_date']);

        $executors = [];
        if ($isManager) {
            $executors = User::query()
                ->where(fn ($q) => $q->where('is_bot', false)->orWhereNull('is_bot'))
                ->whereHas('roles', fn ($q) => $q->whereIn('slug', RoleCatalog::STAFF_SLUGS))
                ->orderBy('name')
                ->get(['id', 'name', 'position'])
                ->map(fn (User $u) => [
                    'id' => (int) $u->id,
                    'name' => $u->displayName(),
                ])
                ->values()
                ->all();
        } else {
            $executors = [[
                'id' => (int) $user->id,
                'name' => $user->displayName(),
            ]];
        }

        return [
            'user' => [
                'id' => (int) $user->id,
                'name' => (string) $user->name,
                'position' => $user->position,
                'email' => (string) $user->email,
                'roles' => $user->roles->pluck('slug')->values()->all(),
                'is_task_manager' => $isManager,
                'can_assign_others' => $isManager,
                'can_create_in_any_project' => $isManager,
            ],
            'granted_abilities' => $grantedAbilities,
            'projects' => $projects->map(fn (Project $p) => [
                'id' => (int) $p->id,
                'name' => (string) $p->name,
            ])->values()->all(),
            'categories' => $categories->map(fn (TaskCategory $c) => [
                'id' => (int) $c->id,
                'name' => (string) $c->name,
            ])->values()->all(),
            'queues' => $queues->map(fn (TaskQueue $q) => [
                'id' => (int) $q->id,
                'key' => (string) $q->key,
                'name' => (string) $q->name,
            ])->values()->all(),
            'statuses' => $statuses,
            'priorities' => array_map(fn (TaskPriorityEnum $p) => [
                'value' => $p->value,
                'code' => $p->code(),
                'label' => $p->label(),
            ], TaskPriorityEnum::orderedCases()),
            'types' => array_map(fn (TaskTypeEnum $t) => [
                'value' => $t->value,
                'label' => $t->label(),
            ], TaskTypeEnum::cases()),
            'link_relations' => TaskLink::relationLabels(),
            'executors' => $executors,
            'boards' => $boards->map(fn (Board $b) => [
                'id' => (int) $b->id,
                'name' => (string) $b->name,
                'type' => (string) ($b->type ?? 'kanban'),
                'project_id' => $b->project_id ? (int) $b->project_id : null,
                'is_default' => (bool) $b->is_default,
            ])->values()->all(),
            'sprints' => $sprints->map(fn (Sprint $s) => [
                'id' => (int) $s->id,
                'name' => (string) $s->name,
                'status' => (string) $s->status,
                'project_id' => $s->project_id ? (int) $s->project_id : null,
                'board_id' => $s->board_id ? (int) $s->board_id : null,
                'start_date' => $s->start_date?->format('Y-m-d'),
                'end_date' => $s->end_date?->format('Y-m-d'),
            ])->values()->all(),
        ];
    }

    public function summary(User $user, array $grantedAbilities): array
    {
        $userId = (int) $user->id;
        $closedStatuses = [TaskStatusEnum::COMPLETED->value, TaskStatusEnum::CANCELED->value];

        $myQuery = $this->baseVisibleQuery($user)->where('executor_id', $userId);

        $inboxCount = (clone $myQuery)->whereIn('status', [
            TaskStatusEnum::NEW->value,
            TaskStatusEnum::ESTIMATION->value,
        ])->count();

        $inProgressCount = (clone $myQuery)->where('status', TaskStatusEnum::IN_PROGRESS->value)->count();

        $testingCount = (clone $myQuery)->whereIn('status', [
            TaskStatusEnum::TESTING_STAGE->value,
            TaskStatusEnum::TESTING_PROD->value,
            TaskStatusEnum::DEMO->value,
        ])->count();

        $activeCount = (clone $myQuery)->whereNotIn('status', $closedStatuses)->count();

        $overdueTasks = (clone $myQuery)
            ->with(['project:id,name', 'queue:id,key', 'executor:id,name'])
            ->whereNotIn('status', array_merge($closedStatuses, [TaskStatusEnum::UNPAID->value]))
            ->whereNotNull('end_datetime')
            ->where('end_datetime', '<', now())
            ->orderBy('end_datetime')
            ->limit(10)
            ->get();

        $urgentTasks = (clone $myQuery)
            ->with(['project:id,name', 'queue:id,key', 'executor:id,name'])
            ->whereNotIn('status', array_merge($closedStatuses, [TaskStatusEnum::UNPAID->value, TaskStatusEnum::DEMO->value]))
            ->orderByRaw("FIELD(priority, 'emergency', 'blocker', 'high', 'medium', 'low', 'trivial')")
            ->orderByRaw('CASE WHEN end_datetime IS NOT NULL THEN 0 ELSE 1 END')
            ->orderBy('end_datetime')
            ->limit(10)
            ->get();

        $createdActiveCount = $this->baseVisibleQuery($user)
            ->where('creator_id', $userId)
            ->whereNotIn('status', $closedStatuses)
            ->count();

        $today = Carbon::today();
        $weekStart = Carbon::now()->startOfWeek();
        $monthStart = Carbon::now()->startOfMonth();

        $hoursToday = (float) TrackingTime::query()
            ->where('user_id', $userId)
            ->whereDate('work_date', $today)
            ->sum('hours_spent');

        $hoursWeek = (float) TrackingTime::query()
            ->where('user_id', $userId)
            ->whereDate('work_date', '>=', $weekStart)
            ->sum('hours_spent');

        $hoursMonth = (float) TrackingTime::query()
            ->where('user_id', $userId)
            ->whereDate('work_date', '>=', $monthStart)
            ->sum('hours_spent');

        $result = [
            'counts' => [
                'my_active' => $activeCount,
                'inbox' => $inboxCount,
                'in_progress' => $inProgressCount,
                'testing_and_demo' => $testingCount,
                'overdue' => $overdueTasks->count(),
                'created_by_me_active' => $createdActiveCount,
            ],
            'hours' => [
                'today' => round($hoursToday, 2),
                'this_week' => round($hoursWeek, 2),
                'this_month' => round($hoursMonth, 2),
            ],
            'overdue_tasks' => $overdueTasks->map(fn (Task $t) => $this->compactTask($t))->values()->all(),
            'top_tasks' => $urgentTasks->map(fn (Task $t) => $this->compactTask($t))->values()->all(),
        ];

        if (in_array(AgentTokenAbilities::CHATS_READ, $grantedAbilities, true)) {
            try {
                $unreadChats = app(ChatService::class)->chatsFor($user)
                    ->filter(fn ($chat) => (int) ($chat->unread_count ?? 0) > 0)
                    ->count();
                $result['unread_chats'] = $unreadChats;
            } catch (\Throwable) {
                $result['unread_chats'] = null;
            }
        }

        return $result;
    }

    public function listTasks(User $user, array $filters = []): array
    {
        $userId = (int) $user->id;
        $isManager = $this->isTaskManager($user);
        $scope = (string) ($filters['scope'] ?? ($isManager ? 'active' : 'my'));

        $query = $this->baseVisibleQuery($user)
            ->with(['project:id,name', 'category:id,name', 'executor:id,name,position', 'queue:id,key', 'sprint:id,name']);

        $closedStatuses = [TaskStatusEnum::COMPLETED->value, TaskStatusEnum::CANCELED->value];

        match ($scope) {
            'inbox' => $query
                ->where('executor_id', $userId)
                ->whereIn('status', [TaskStatusEnum::NEW->value, TaskStatusEnum::ESTIMATION->value, TaskStatusEnum::DRAFT->value]),
            'created' => $query->where('creator_id', $userId),
            'watching' => $query->whereRaw('JSON_CONTAINS(COALESCE(observers_ids, "[]"), ?)', [json_encode($userId)]),
            'completed' => $query->whereIn('status', $closedStatuses),
            'overdue' => $query
                ->whereNotIn('status', array_merge($closedStatuses, [TaskStatusEnum::UNPAID->value]))
                ->whereNotNull('end_datetime')
                ->where('end_datetime', '<', now()),
            'active' => $query->whereNotIn('status', $closedStatuses),
            'all' => $isManager ? $query : $query, // baseVisibleQuery уже ограничивает видимость
            default => $query // 'my'
                ->where(function ($q) use ($userId) {
                    $q->where('executor_id', $userId)
                        ->orWhere('creator_id', $userId)
                        ->orWhereRaw('JSON_CONTAINS(COALESCE(observers_ids, "[]"), ?)', [json_encode($userId)]);
                })
                ->whereNotIn('status', $closedStatuses),
        };

        if (! empty($filters['project_id'])) {
            $query->where('project_id', (int) $filters['project_id']);
        }

        if (! empty($filters['status'])) {
            $statuses = $this->normalizeListParam($filters['status']);
            if ($statuses !== []) {
                $query->whereIn('status', $statuses);
            }
        }

        if (! empty($filters['priority'])) {
            $priorities = $this->normalizeListParam($filters['priority']);
            if ($priorities !== []) {
                $query->whereIn('priority', $priorities);
            }
        }

        if (! empty($filters['executor_id'])) {
            $query->where('executor_id', (int) $filters['executor_id']);
        }

        if (! empty($filters['creator_id'])) {
            $query->where('creator_id', (int) $filters['creator_id']);
        }

        if (! empty($filters['category_id'])) {
            $query->where('task_category_id', (int) $filters['category_id']);
        }

        if (! empty($filters['queue_id'])) {
            $query->where('queue_id', (int) $filters['queue_id']);
        }

        if (array_key_exists('sprint_id', $filters) && $filters['sprint_id'] !== null && $filters['sprint_id'] !== '') {
            $sprintVal = $filters['sprint_id'];
            if ($sprintVal === 'none' || $sprintVal === 0 || $sprintVal === '0') {
                $query->whereNull('sprint_id');
            } else {
                $query->where('sprint_id', (int) $sprintVal);
            }
        }

        if (! empty($filters['board_id'])) {
            $query->where('board_id', (int) $filters['board_id']);
        }

        if (! empty($filters['type_task'])) {
            $query->where('type_task', (string) $filters['type_task']);
        }

        if (! empty($filters['overdue'])) {
            $query->whereNotIn('status', array_merge($closedStatuses, [TaskStatusEnum::UNPAID->value]))
                ->whereNotNull('end_datetime')
                ->where('end_datetime', '<', now());
        }

        if (! empty($filters['q'])) {
            $search = trim((string) $filters['q']);
            if (preg_match('/^([A-Za-z0-9_]+)-(\d+)$/', $search, $m)) {
                $queueId = TaskQueue::query()->whereRaw('UPPER(`key`) = ?', [strtoupper($m[1])])->value('id');
                if ($queueId) {
                    $query->where('queue_id', $queueId)->where('queue_number', (int) $m[2]);
                } else {
                    $query->where('name', 'like', "%{$search}%");
                }
            } else {
                $numeric = ctype_digit(ltrim($search, '#')) ? (int) ltrim($search, '#') : null;
                $query->where(function ($q) use ($search, $numeric) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                    if ($numeric !== null && $numeric > 0) {
                        $q->orWhere('id', $numeric)->orWhere('queue_number', $numeric);
                    }
                });
            }
        }

        $sort = (string) ($filters['sort'] ?? 'priority');
        match ($sort) {
            'newest', 'created_desc' => $query->orderByDesc('id'),
            'oldest', 'created_asc' => $query->orderBy('id'),
            'deadline' => $query->orderByRaw('CASE WHEN end_datetime IS NULL THEN 1 ELSE 0 END')->orderBy('end_datetime'),
            'updated' => $query->orderByDesc('updated_at'),
            default => $query
                ->orderByRaw("FIELD(priority, 'emergency', 'blocker', 'high', 'medium', 'low', 'trivial')")
                ->orderByRaw('CASE WHEN end_datetime IS NOT NULL AND end_datetime < NOW() THEN 0 ELSE 1 END')
                ->orderByDesc('id'),
        };

        $limit = max(1, min(100, (int) ($filters['limit'] ?? 25)));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $paginator = $query->paginate($limit, ['*'], 'page', $page);

        $fields = $this->normalizeListParam($filters['fields'] ?? []);

        $items = collect($paginator->items())
            ->map(function (Task $t) use ($fields) {
                $card = $this->compactTask($t);
                if ($fields !== []) {
                    $keep = array_unique(array_merge(['id', 'key'], $fields));

                    return array_intersect_key($card, array_flip($keep));
                }

                return $card;
            })
            ->values()
            ->all();

        return [
            'tasks' => $items,
            'meta' => [
                'page' => $paginator->currentPage(),
                'limit' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ];
    }

    public function resolveTask(User $user, string|int $idOrKey): Task
    {
        $raw = trim((string) $idOrKey);
        $task = null;

        if (preg_match('/^([A-Za-z0-9_]+)-(\d+)$/', $raw, $m)) {
            $queueId = TaskQueue::query()->whereRaw('UPPER(`key`) = ?', [strtoupper($m[1])])->value('id');
            if ($queueId) {
                $task = Task::query()
                    ->where('queue_id', $queueId)
                    ->where('queue_number', (int) $m[2])
                    ->first();
            }
        } elseif (ctype_digit(ltrim($raw, '#'))) {
            $task = Task::query()->find((int) ltrim($raw, '#'));
        }

        if (! $task) {
            abort(404, "Задача «{$raw}» не найдена");
        }

        if (! $task->canView((int) $user->id)) {
            abort(403, 'Нет доступа к этой задаче');
        }

        return $task;
    }

    public function getTaskDetail(User $user, Task $task, array $options = []): array
    {
        $task->loadMissing([
            'project:id,name',
            'category:id,name',
            'executor:id,name,position',
            'creator:id,name,position',
            'queue:id,key,name',
            'sprint:id,name,status',
            'board:id,name',
        ]);

        $includeComments = (bool) ($options['include_comments'] ?? true);
        $includeHistory = (bool) ($options['include_history'] ?? false);
        $includeTime = (bool) ($options['include_time'] ?? false);
        $includeLinks = (bool) ($options['include_links'] ?? true);
        $includeAttachments = (bool) ($options['include_attachments'] ?? false);

        $rawDesc = $task->description;
        if (is_array($rawDesc)) {
            $html = $this->htmlRenderer->render($rawDesc, null);
            $description = trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        } else {
            $description = trim(html_entity_decode(strip_tags((string) ($rawDesc ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        $isManager = $this->isTaskManager($user);
        $canChangeWorkflow = $isManager || ((int) $task->executor_id === (int) $user->id && $task->canChangeWorkflow((int) $user->id));

        $observerIds = $task->observerIds();
        $observers = $observerIds !== []
            ? User::query()->whereIn('id', $observerIds)->get(['id', 'name', 'position'])
                ->map(fn (User $u) => ['id' => (int) $u->id, 'name' => $u->displayName()])
                ->values()
                ->all()
            : [];

        $detail = [
            'id' => (int) $task->id,
            'key' => $task->displayKey(),
            'name' => (string) $task->name,
            'description' => $description,
            'status' => (string) $task->status,
            'status_label' => $task->statusLabel(),
            'priority' => $task->priority,
            'priority_code' => TaskPriorityEnum::tryFrom((string) $task->priority)?->code(),
            'type_task' => $task->type_task,
            'project' => $task->project ? ['id' => (int) $task->project->id, 'name' => $task->project->name] : null,
            'category' => $task->category ? ['id' => (int) $task->category->id, 'name' => $task->category->name] : null,
            'queue' => $task->queue ? ['id' => (int) $task->queue->id, 'key' => $task->queue->key, 'name' => $task->queue->name] : null,
            'sprint' => $task->sprint ? ['id' => (int) $task->sprint->id, 'name' => $task->sprint->name, 'status' => $task->sprint->status] : null,
            'board' => $task->board ? ['id' => (int) $task->board->id, 'name' => $task->board->name] : null,
            'executor' => $task->executor ? ['id' => (int) $task->executor->id, 'name' => $task->executor->displayName()] : null,
            'creator' => $task->creator ? ['id' => (int) $task->creator->id, 'name' => $task->creator->displayName()] : null,
            'observers' => $observers,
            'estimation_hours' => $task->estimation_hours !== null ? (float) $task->estimation_hours : null,
            'hours_spent' => (float) ($task->hours_spent ?? 0),
            'is_overdue' => $task->isOverdue(),
            'end_datetime' => $task->end_datetime?->toIso8601String(),
            'created_at' => $task->created_at?->toIso8601String(),
            'updated_at' => $task->updated_at?->toIso8601String(),
            'url' => url($isManager ? "/admin/tasks/{$task->id}/edit" : "/admin/my_tasks/{$task->id}/view"),
            'permissions' => [
                'can_update' => $canChangeWorkflow,
                'can_comment' => $task->canDiscuss((int) $user->id),
                'can_track_time' => $task->canTrackTime((int) $user->id),
                'allowed_transitions' => $canChangeWorkflow ? $this->allowedStatusSlugs($user, $task) : [],
            ],
        ];

        if ($includeComments || $includeHistory) {
            $allComments = $task->comments()
                ->with(['user:id,name,position'])
                ->orderBy('id')
                ->get();

            if ($includeComments) {
                $detail['comments'] = $allComments
                    ->where('is_system', false)
                    ->take(-50)
                    ->values()
                    ->map(fn (Comment $c) => $this->formatComment($c))
                    ->all();
            }

            if ($includeHistory) {
                $detail['history'] = $allComments
                    ->where('is_system', true)
                    ->take(-50)
                    ->values()
                    ->map(fn (Comment $c) => [
                        'id' => (int) $c->id,
                        'text' => (string) ($c->plain_text ?? ''),
                        'author' => $c->user?->displayName() ?? 'Система',
                        'created_at' => $c->created_at?->toIso8601String(),
                    ])
                    ->all();
            }
        }

        if ($includeLinks) {
            $detail['links'] = $task->links()
                ->with(['relatedTask.queue:id,key'])
                ->get()
                ->map(fn (TaskLink $l) => [
                    'id' => (int) $l->id,
                    'relation' => (string) $l->relation,
                    'relation_label' => $l->label(),
                    'related_task_id' => (int) $l->related_task_id,
                    'related_key' => $l->relatedTask?->displayKey(),
                    'related_name' => $l->relatedTask?->name,
                    'related_status' => $l->relatedTask?->status,
                ])
                ->values()
                ->all();
        }

        if ($includeTime && ($isManager || (int) $task->executor_id === (int) $user->id)) {
            $detail['time_entries'] = $this->listTimeEntries($user, $task);
        }

        if ($includeAttachments) {
            $task->loadMissing('attachment');
            $detail['attachments'] = collect($task->attachment ?? [])
                ->map(fn ($file) => [
                    'id' => (int) $file->id,
                    'name' => (string) $file->original_name,
                    'mime' => (string) ($file->mime ?? ''),
                    'url' => url('/storage/'.ltrim($file->path.$file->name.'.'.$file->extension, '/')),
                ])
                ->values()
                ->all();
        }

        return $detail;
    }

    public function createTask(User $user, array $data): Task
    {
        $isManager = $this->isTaskManager($user);
        if (! $isManager && ! $user->hasAccess('platform.systems.my_tasks')) {
            abort(403, 'Нет права создавать задачи');
        }

        $name = trim((string) ($data['name'] ?? ''));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 255) {
            throw ValidationException::withMessages(['name' => 'Название задачи должно быть от 2 до 255 символов.']);
        }

        $projectId = (int) ($data['project_id'] ?? 0);
        if ($projectId <= 0 || ! Project::query()->whereKey($projectId)->exists()) {
            throw ValidationException::withMessages(['project_id' => 'Укажите корректный project_id (см. get_context).']);
        }

        if (! $isManager) {
            $accessibleIds = $this->projectContext->projectsForUser($user)->pluck('id')->all();
            if (! in_array($projectId, $accessibleIds, true)) {
                abort(403, 'Нет доступа к выбранному проекту.');
            }
        }

        $executorId = $isManager
            ? (array_key_exists('executor_id', $data) && $data['executor_id'] !== null ? (int) $data['executor_id'] : (int) $user->id)
            : (int) $user->id;

        if (! $isManager && ! empty($data['executor_id']) && (int) $data['executor_id'] !== (int) $user->id) {
            abort(403, 'Сотрудник без прав менеджера может создавать задачи только на себя.');
        }

        if ($executorId > 0 && ! User::query()->whereKey($executorId)->exists()) {
            throw ValidationException::withMessages(['executor_id' => 'Указанный исполнитель не найден.']);
        }

        $categoryId = $data['category_id'] ?? $data['task_category_id'] ?? null;
        if ($categoryId !== null && $categoryId !== '') {
            $categoryId = (int) $categoryId;
            if (! TaskCategory::query()->whereKey($categoryId)->exists()) {
                throw ValidationException::withMessages(['category_id' => 'Указанная категория не найдена.']);
            }
        } else {
            $categoryId = TaskCategory::query()->orderBy('id')->value('id');
        }

        $queue = $this->resolveQueue($data['queue_id'] ?? null, $data['queue_key'] ?? null);

        $validPriorities = array_map(fn (TaskPriorityEnum $p) => $p->value, TaskPriorityEnum::cases());
        $priority = (string) ($data['priority'] ?? TaskPriorityEnum::MEDIUM->value);
        if ($priority === 'normal') {
            $priority = TaskPriorityEnum::MEDIUM->value;
        }
        if (! in_array($priority, $validPriorities, true)) {
            throw ValidationException::withMessages([
                'priority' => 'Недопустимый приоритет. Доступны: '.implode(', ', $validPriorities),
            ]);
        }

        $validTypes = array_map(fn (TaskTypeEnum $t) => $t->value, TaskTypeEnum::cases());
        $typeTask = (string) ($data['type_task'] ?? TaskTypeEnum::DEFAULT->value);
        if (! in_array($typeTask, $validTypes, true)) {
            throw ValidationException::withMessages([
                'type_task' => 'Недопустимый тип. Доступны: '.implode(', ', $validTypes),
            ]);
        }

        $defaultStatus = $isManager ? TaskStatusEnum::NEW->value : TaskStatusEnum::DRAFT->value;
        $requestedStatus = (string) ($data['status'] ?? $defaultStatus);
        $allowedInitial = $isManager
            ? array_map(fn (TaskStatusEnum $s) => $s->value, TaskStatusEnum::cases())
            : [TaskStatusEnum::DRAFT->value, TaskStatusEnum::NEW->value, TaskStatusEnum::IN_PROGRESS->value, TaskStatusEnum::ESTIMATION->value];

        if (! in_array($requestedStatus, $allowedInitial, true)) {
            throw ValidationException::withMessages([
                'status' => 'Недопустимый начальный статус. Доступны: '.implode(', ', $allowedInitial),
            ]);
        }

        $statusId = WorkflowStatus::query()->where('slug', $requestedStatus)->value('id');

        $observerIds = [];
        if (! empty($data['observers_ids']) && is_array($data['observers_ids'])) {
            $observerIds = User::query()
                ->whereIn('id', array_map('intval', $data['observers_ids']))
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();
        }

        $sprintId = ! empty($data['sprint_id']) ? (int) $data['sprint_id'] : null;
        if ($sprintId && ! Sprint::query()->whereKey($sprintId)->exists()) {
            throw ValidationException::withMessages(['sprint_id' => 'Указанный спринт не найден.']);
        }

        $boardId = ! empty($data['board_id']) ? (int) $data['board_id'] : null;
        if ($boardId && ! Board::query()->whereKey($boardId)->exists()) {
            throw ValidationException::withMessages(['board_id' => 'Указанная доска не найдена.']);
        }

        $estimationHours = isset($data['estimation_hours']) && $data['estimation_hours'] !== '' && $data['estimation_hours'] !== null
            ? max(0, (float) $data['estimation_hours'])
            : null;

        $task = DB::transaction(function () use (
            $user,
            $name,
            $data,
            $projectId,
            $categoryId,
            $executorId,
            $queue,
            $priority,
            $typeTask,
            $requestedStatus,
            $statusId,
            $observerIds,
            $sprintId,
            $boardId,
            $estimationHours,
        ): Task {
            $task = Task::query()->create([
                'name' => $name,
                'description' => (string) ($data['description'] ?? ''),
                'project_id' => $projectId,
                'task_category_id' => $categoryId,
                'queue_id' => $queue?->id,
                'queue_number' => $queue?->allocateNextNumber(),
                'creator_id' => (int) $user->id,
                'executor_id' => $executorId > 0 ? $executorId : null,
                'status' => $requestedStatus,
                'status_id' => $statusId,
                'priority' => $priority,
                'type_task' => $typeTask,
                'estimation_hours' => $estimationHours,
                'end_datetime' => ! empty($data['end_datetime']) ? Carbon::parse((string) $data['end_datetime']) : null,
                'observers_ids' => $observerIds,
                'sprint_id' => $sprintId,
                'board_id' => $boardId,
            ]);

            return $task;
        });

        $this->projectContext->forgetUserCache((int) $user->id);
        if ($executorId > 0 && $executorId !== (int) $user->id) {
            $this->projectContext->forgetUserCache($executorId);
        }

        return $task->fresh(['project:id,name', 'category:id,name', 'executor:id,name,position', 'creator:id,name,position', 'queue:id,key,name', 'sprint:id,name,status', 'board:id,name']);
    }

    public function updateTask(User $user, Task $task, array $data): Task
    {
        $isManager = $this->isTaskManager($user);
        $isExecutor = (int) $task->executor_id === (int) $user->id;
        $isCreator = (int) $task->creator_id === (int) $user->id;

        if (! $isManager && ! $isExecutor && ! $isCreator) {
            abort(403, 'Нет прав на изменение этой задачи.');
        }

        $changes = [];
        $estimationChanged = false;
        $observersChanged = false;
        $newObserverNames = [];

        if (array_key_exists('name', $data) && $data['name'] !== null) {
            if (! $isManager && ! $isCreator) {
                abort(403, 'Менять название может только автор задачи или менеджер.');
            }
            $name = trim((string) $data['name']);
            if (mb_strlen($name) < 2 || mb_strlen($name) > 255) {
                throw ValidationException::withMessages(['name' => 'Название задачи должно быть от 2 до 255 символов.']);
            }
            $changes['name'] = $name;
        }

        if (array_key_exists('description', $data) && $data['description'] !== null) {
            $changes['description'] = (string) $data['description'];
        }

        if (array_key_exists('estimation_hours', $data)) {
            $est = ($data['estimation_hours'] === null || $data['estimation_hours'] === '')
                ? null
                : max(0, (float) $data['estimation_hours']);
            $changes['estimation_hours'] = $est;
            $estimationChanged = $est !== null && (float) $task->estimation_hours !== (float) $est;
        }

        if (array_key_exists('priority', $data) && $data['priority'] !== null) {
            if (! $isManager && ! $isCreator) {
                abort(403, 'Менять приоритет может только автор задачи или менеджер.');
            }
            $priority = (string) $data['priority'];
            if ($priority === 'normal') {
                $priority = TaskPriorityEnum::MEDIUM->value;
            }
            $validPriorities = array_map(fn (TaskPriorityEnum $p) => $p->value, TaskPriorityEnum::cases());
            if (! in_array($priority, $validPriorities, true)) {
                throw ValidationException::withMessages(['priority' => 'Доступные приоритеты: '.implode(', ', $validPriorities)]);
            }
            $changes['priority'] = $priority;
        }

        if (array_key_exists('end_datetime', $data)) {
            if (! $isManager && ! $isCreator) {
                abort(403, 'Менять дедлайн может только автор задачи или менеджер.');
            }
            $changes['end_datetime'] = ($data['end_datetime'] === null || $data['end_datetime'] === '')
                ? null
                : Carbon::parse((string) $data['end_datetime']);
        }

        if ($isManager) {
            if (array_key_exists('project_id', $data) && $data['project_id']) {
                $projectId = (int) $data['project_id'];
                if (! Project::query()->whereKey($projectId)->exists()) {
                    throw ValidationException::withMessages(['project_id' => 'Проект не найден.']);
                }
                $changes['project_id'] = $projectId;
            }

            if (array_key_exists('category_id', $data) || array_key_exists('task_category_id', $data)) {
                $catId = $data['category_id'] ?? $data['task_category_id'];
                if ($catId !== null && $catId !== '') {
                    if (! TaskCategory::query()->whereKey((int) $catId)->exists()) {
                        throw ValidationException::withMessages(['category_id' => 'Категория не найдена.']);
                    }
                    $changes['task_category_id'] = (int) $catId;
                }
            }

            if (array_key_exists('executor_id', $data)) {
                $execId = ($data['executor_id'] === null || $data['executor_id'] === '') ? null : (int) $data['executor_id'];
                if ($execId && ! User::query()->whereKey($execId)->exists()) {
                    throw ValidationException::withMessages(['executor_id' => 'Исполнитель не найден.']);
                }
                $changes['executor_id'] = $execId;
            }

            if (array_key_exists('type_task', $data) && $data['type_task']) {
                $validTypes = array_map(fn (TaskTypeEnum $t) => $t->value, TaskTypeEnum::cases());
                if (! in_array((string) $data['type_task'], $validTypes, true)) {
                    throw ValidationException::withMessages(['type_task' => 'Доступные типы: '.implode(', ', $validTypes)]);
                }
                $changes['type_task'] = (string) $data['type_task'];
            }

            if (array_key_exists('observers_ids', $data) && is_array($data['observers_ids'])) {
                $obsUsers = User::query()
                    ->whereIn('id', array_map('intval', $data['observers_ids']))
                    ->get(['id', 'name', 'position']);
                $changes['observers_ids'] = $obsUsers->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
                $newObserverNames = $obsUsers->map(fn (User $u) => $u->displayName())->all();
                $observersChanged = true;
            }
        }

        if (array_key_exists('sprint_id', $data)) {
            $sprintId = ($data['sprint_id'] === null || $data['sprint_id'] === '' || $data['sprint_id'] === 0)
                ? null
                : (int) $data['sprint_id'];
            if ($sprintId && ! Sprint::query()->whereKey($sprintId)->exists()) {
                throw ValidationException::withMessages(['sprint_id' => 'Спринт не найден.']);
            }
            $changes['sprint_id'] = $sprintId;
        }

        if (array_key_exists('board_id', $data)) {
            $boardId = ($data['board_id'] === null || $data['board_id'] === '' || $data['board_id'] === 0)
                ? null
                : (int) $data['board_id'];
            if ($boardId && ! Board::query()->whereKey($boardId)->exists()) {
                throw ValidationException::withMessages(['board_id' => 'Доска не найдена.']);
            }
            $changes['board_id'] = $boardId;
        }

        if ($changes !== []) {
            $task->fill($changes)->save();

            if ($estimationChanged && $task->estimation_hours !== null) {
                try {
                    $this->logger->logEstimationSubmitted($task, $user, (float) $task->estimation_hours);
                } catch (\Throwable) {
                }
            }

            if ($observersChanged) {
                try {
                    $this->logger->logObserversChanged($task, $user, $newObserverNames);
                } catch (\Throwable) {
                }
            }
        }

        if (! empty($data['status']) && (string) $data['status'] !== (string) $task->status) {
            $task = $this->changeStatus($user, $task, (string) $data['status'], $data['note'] ?? null);
        }

        return $task->fresh(['project:id,name', 'category:id,name', 'executor:id,name,position', 'creator:id,name,position', 'queue:id,key,name', 'sprint:id,name,status', 'board:id,name']);
    }

    public function changeStatus(User $user, Task $task, string $toStatus, ?string $note = null): Task
    {
        $isManager = $this->isTaskManager($user);
        if (! $isManager && (! $task->canChangeWorkflow((int) $user->id) || (int) $task->executor_id !== (int) $user->id)) {
            abort(403, 'Менять статус этой задачи может только исполнитель или менеджер.');
        }

        $targetSlug = trim($toStatus);
        if ($targetSlug === TaskStatusEnum::UNPAID->value && $task->type_task === TaskTypeEnum::BUG->value) {
            $targetSlug = TaskStatusEnum::COMPLETED->value;
        }

        $allowed = $this->allowedStatusSlugs($user, $task);
        if (! in_array($targetSlug, $allowed, true)) {
            throw ValidationException::withMessages([
                'status' => "Переход из «{$task->status}» в «{$targetSlug}» недопустим. Доступные статусы: ".implode(', ', $allowed),
            ]);
        }

        $fromStatus = (string) $task->status;
        $statusId = WorkflowStatus::query()->where('slug', $targetSlug)->value('id');

        $task->forceFill([
            'status' => $targetSlug,
            'status_id' => $statusId,
        ])->save();

        try {
            $this->logger->logStatusChange($task, $user, $targetSlug, $note, $fromStatus);
        } catch (\Throwable) {
        }

        return $task;
    }

    public function batchUpdateStatus(User $user, array $taskIdsOrKeys, string $status, ?string $note = null): array
    {
        $updated = [];
        $errors = [];

        foreach ($taskIdsOrKeys as $idOrKey) {
            try {
                $task = $this->resolveTask($user, $idOrKey);
                $task = $this->changeStatus($user, $task, $status, $note);
                $updated[] = [
                    'id' => (int) $task->id,
                    'key' => $task->displayKey(),
                    'status' => (string) $task->status,
                    'status_label' => $task->statusLabel(),
                ];
            } catch (\Throwable $e) {
                $errors[] = [
                    'task' => (string) $idOrKey,
                    'error' => $e->getMessage(),
                ];
            }
        }

        return [
            'updated_count' => count($updated),
            'error_count' => count($errors),
            'updated' => $updated,
            'errors' => $errors,
        ];
    }

    public function addComment(User $user, Task $task, string $text, ?int $parentId = null, array $notifyUserIds = []): Comment
    {
        if (! $task->canDiscuss((int) $user->id)) {
            abort(403, 'Нет права комментировать эту задачу.');
        }

        $trimmed = trim($text);
        if ($trimmed === '') {
            throw ValidationException::withMessages(['text' => 'Текст комментария не может быть пустым.']);
        }

        $synthetic = Request::create('/api/v1/comment', 'POST', [
            'comment' => [
                'text' => $trimmed,
                'parent_id' => $parentId,
                'notify_user_ids' => $notifyUserIds,
            ],
        ]);

        $comment = $this->comments->addFromRequest($task, $user, $synthetic);
        $comment->loadMissing(['user:id,name,position']);

        return $comment;
    }

    public function linkTasks(User $user, Task $task, string|int $relatedIdOrKey, string $relation): TaskLink
    {
        if (! $this->isTaskManager($user) && (int) $task->executor_id !== (int) $user->id && (int) $task->creator_id !== (int) $user->id) {
            abort(403, 'Нет права связывать эту задачу.');
        }

        $validRelations = array_keys(TaskLink::relationLabels());
        if (! in_array($relation, $validRelations, true)) {
            throw ValidationException::withMessages([
                'relation' => 'Допустимые связи: '.implode(', ', $validRelations),
            ]);
        }

        $related = $this->resolveTask($user, $relatedIdOrKey);
        if ((int) $related->id === (int) $task->id) {
            throw ValidationException::withMessages(['related_task' => 'Нельзя связать задачу саму с собой.']);
        }

        $link = TaskLink::query()->firstOrCreate(
            [
                'task_id' => $task->id,
                'related_task_id' => $related->id,
                'relation' => $relation,
            ],
            [
                'created_by' => $user->id,
            ]
        );

        if ($link->wasRecentlyCreated) {
            try {
                $this->logger->logLinkCreated($task, $user, $related, $relation);
            } catch (\Throwable) {
            }
        }

        return $link->loadMissing(['relatedTask.queue:id,key']);
    }

    public function listTimeEntries(User $user, Task $task): array
    {
        if (! $this->isTaskManager($user) && (int) $task->executor_id !== (int) $user->id) {
            abort(403, 'Учёт времени доступен только исполнителю или менеджеру.');
        }

        return $task->timeEntries()
            ->with('user:id,name,position')
            ->orderByDesc('work_date')
            ->orderByDesc('created_at')
            ->limit(50)
            ->get()
            ->map(fn (TrackingTime $e) => [
                'id' => (string) $e->id,
                'work_date' => $e->work_date?->format('Y-m-d'),
                'hours_spent' => (float) $e->hours_spent,
                'work_description' => (string) $e->work_description,
                'user' => $e->user?->displayName(),
            ])
            ->values()
            ->all();
    }

    public function logTime(User $user, Task $task, array $data): TrackingTime
    {
        if (! $task->canTrackTime((int) $user->id) && ! $this->isTaskManager($user)) {
            abort(403, 'Нельзя списывать время на эту задачу.');
        }

        if ($task->status === TaskStatusEnum::CANCELED->value) {
            throw ValidationException::withMessages(['task' => 'Нельзя списывать время на отменённую задачу.']);
        }

        $hours = (float) ($data['hours_spent'] ?? 0);
        if ($hours < 0.25 || $hours > 24) {
            throw ValidationException::withMessages(['hours_spent' => 'Укажите часы от 0.25 до 24.']);
        }

        $description = trim((string) ($data['work_description'] ?? ''));
        if ($description === '') {
            throw ValidationException::withMessages(['work_description' => 'Опишите выполненную работу.']);
        }

        $workDate = ! empty($data['work_date'])
            ? Carbon::parse((string) $data['work_date'])->toDateString()
            : now()->toDateString();

        $entry = DB::transaction(function () use ($user, $task, $hours, $description, $workDate): TrackingTime {
            $tracking = new TrackingTime;
            $tracking->id = (string) Str::ulid();
            $tracking->task_id = $task->id;
            $tracking->user_id = $user->id;
            $tracking->hours_spent = $hours;
            $tracking->work_description = $description;
            $tracking->work_date = $workDate;
            $tracking->save();

            $task->increment('hours_spent', $hours);

            return $tracking;
        });

        try {
            $this->logger->logTimeLogged($task, $user, $hours, $workDate);
        } catch (\Throwable) {
        }

        return $entry->fresh('user:id,name,position');
    }

    public function getBoard(User $user, ?int $boardId = null, ?int $projectId = null): array
    {
        $isManager = $this->isTaskManager($user);
        $boards = Board::query()->with('project:id,name')->orderByDesc('is_default')->orderBy('name')->get();
        $selectedBoard = $boardId ? $boards->firstWhere('id', $boardId) : $boards->first();

        $columns = $this->activeStatuses();

        $query = $this->baseVisibleQuery($user)
            ->with(['project:id,name', 'executor:id,name,position', 'queue:id,key', 'sprint:id,name'])
            ->orderByRaw("FIELD(priority, 'emergency', 'blocker', 'high', 'medium', 'low', 'trivial')")
            ->orderByDesc('id')
            ->limit(150);

        if ($projectId) {
            $query->where('project_id', $projectId);
        } elseif ($selectedBoard && $selectedBoard->project_id) {
            $query->where('project_id', $selectedBoard->project_id);
        }

        if (! $isManager) {
            $query->where('executor_id', (int) $user->id);
        }

        $tasks = $query->get();
        $grouped = $tasks->groupBy('status');

        return [
            'board' => $selectedBoard ? [
                'id' => (int) $selectedBoard->id,
                'name' => (string) $selectedBoard->name,
                'type' => (string) ($selectedBoard->type ?? 'kanban'),
                'project_id' => $selectedBoard->project_id ? (int) $selectedBoard->project_id : null,
                'project_name' => $selectedBoard->project?->name,
            ] : null,
            'boards' => $boards->map(fn (Board $b) => [
                'id' => (int) $b->id,
                'name' => (string) $b->name,
                'project_id' => $b->project_id ? (int) $b->project_id : null,
            ])->values()->all(),
            'columns' => array_map(function (array $col) use ($grouped) {
                $colTasks = ($grouped->get($col['slug']) ?? collect());

                return [
                    'slug' => $col['slug'],
                    'name' => $col['name'],
                    'count' => $colTasks->count(),
                    'tasks' => $colTasks->map(fn (Task $t) => $this->compactTask($t))->values()->all(),
                ];
            }, $columns),
        ];
    }

    public function moveTaskOnBoard(User $user, string|int $idOrKey, string $status, ?int $boardId = null): Task
    {
        $task = $this->resolveTask($user, $idOrKey);

        if ($boardId !== null) {
            if (! Board::query()->whereKey($boardId)->exists()) {
                throw ValidationException::withMessages(['board_id' => 'Доска не найдена.']);
            }
            $task->forceFill(['board_id' => $boardId])->save();
        }

        return $this->changeStatus($user, $task, $status);
    }

    public function listSprints(User $user, ?int $projectId = null, ?string $status = null): array
    {
        $isManager = $this->isTaskManager($user);
        $projectIds = $isManager ? [] : $this->projectContext->projectsForUser($user)->pluck('id')->all();

        $sprints = Sprint::query()
            ->with(['project:id,name', 'board:id,name'])
            ->withCount('tasks')
            ->when($projectId, fn ($q) => $q->where('project_id', $projectId))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when(! $isManager && $projectIds !== [], fn ($q) => $q->whereIn('project_id', $projectIds)->orWhereNull('project_id'))
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        return $sprints->map(fn (Sprint $s) => [
            'id' => (int) $s->id,
            'name' => (string) $s->name,
            'goal' => (string) ($s->goal ?? ''),
            'status' => (string) ($s->status ?? 'planned'),
            'project' => $s->project?->name,
            'board' => $s->board?->name,
            'tasks_count' => (int) ($s->tasks_count ?? 0),
            'start_date' => $s->start_date?->format('Y-m-d'),
            'end_date' => $s->end_date?->format('Y-m-d'),
        ])->values()->all();
    }

    public function assignSprint(User $user, string|int $idOrKey, ?int $sprintId): Task
    {
        $task = $this->resolveTask($user, $idOrKey);
        if (! $this->isTaskManager($user) && (int) $task->executor_id !== (int) $user->id) {
            abort(403, 'Нет права менять спринт для этой задачи.');
        }

        if ($sprintId !== null && $sprintId > 0 && ! Sprint::query()->whereKey($sprintId)->exists()) {
            throw ValidationException::withMessages(['sprint_id' => 'Спринт не найден.']);
        }

        $task->forceFill(['sprint_id' => ($sprintId && $sprintId > 0) ? $sprintId : null])->save();

        return $task->fresh(['project:id,name', 'queue:id,key', 'executor:id,name,position', 'sprint:id,name,status']);
    }

    public function compactTask(Task $task): array
    {
        $priorityEnum = TaskPriorityEnum::tryFrom((string) $task->priority);

        return [
            'id' => (int) $task->id,
            'key' => $task->displayKey(),
            'name' => (string) $task->name,
            'status' => (string) $task->status,
            'status_label' => $task->statusLabel(),
            'priority' => $task->priority,
            'priority_code' => $priorityEnum?->code(),
            'type_task' => $task->type_task,
            'project_id' => $task->project_id ? (int) $task->project_id : null,
            'project' => $task->relationLoaded('project') ? $task->project?->name : null,
            'category' => $task->relationLoaded('category') ? $task->category?->name : null,
            'executor_id' => $task->executor_id ? (int) $task->executor_id : null,
            'executor' => $task->relationLoaded('executor') ? $task->executor?->name : null,
            'sprint' => $task->relationLoaded('sprint') ? $task->sprint?->name : null,
            'estimation_hours' => $task->estimation_hours !== null ? (float) $task->estimation_hours : null,
            'hours_spent' => (float) ($task->hours_spent ?? 0),
            'is_overdue' => $task->isOverdue(),
            'end_datetime' => $task->end_datetime?->format('Y-m-d H:i'),
        ];
    }

    public function formatComment(Comment $c): array
    {
        return [
            'id' => (int) $c->id,
            'parent_id' => $c->parent_id ? (int) $c->parent_id : null,
            'author_id' => (int) $c->user_id,
            'author' => $c->user?->displayName() ?? 'Участник',
            'text' => (string) ($c->plain_text ?? ''),
            'created_at' => $c->created_at?->toIso8601String(),
        ];
    }

    public function isTaskManager(User $user): bool
    {
        return $user->hasAccess('platform.systems.tasks');
    }

    private function baseVisibleQuery(User $user)
    {
        $query = Task::query();

        if ($this->isTaskManager($user)) {
            return $query;
        }

        $userId = (int) $user->id;

        if ($user->isClientContact()) {
            $projectIds = $user->projects()->pluck('projects.id')->all();

            return $query
                ->whereIn('project_id', $projectIds !== [] ? $projectIds : [0])
                ->whereRaw('JSON_CONTAINS(COALESCE(observers_ids, "[]"), ?)', [json_encode($userId)]);
        }

        if ($user->isClientWithTaskAccess()) {
            $projectIds = $user->projects()->pluck('projects.id')->all();

            return $query->whereIn('project_id', $projectIds !== [] ? $projectIds : [0]);
        }

        // Обычный сотрудник: исполнитель, автор или наблюдатель
        return $query->where(function ($q) use ($userId) {
            $q->where('executor_id', $userId)
                ->orWhere('creator_id', $userId)
                ->orWhereRaw('JSON_CONTAINS(COALESCE(observers_ids, "[]"), ?)', [json_encode($userId)]);
        });
    }

    /**
     * @return list<string>
     */
    private function allowedStatusSlugs(User $user, Task $task): array
    {
        if ($this->isTaskManager($user)) {
            return collect($this->activeStatuses())->pluck('slug')->values()->all();
        }

        $current = (string) $task->status;
        $slugs = collect(TaskStatusEnum::executorTransitions($current))
            ->pluck('to')
            ->all();

        if (in_array($current, [TaskStatusEnum::DRAFT->value, TaskStatusEnum::NEW->value, TaskStatusEnum::ESTIMATION->value, TaskStatusEnum::APPROVED->value], true)) {
            $slugs[] = TaskStatusEnum::IN_PROGRESS->value;
            $slugs[] = TaskStatusEnum::ESTIMATION->value;
        }

        // Также учтём настроенные workflow transitions в БД
        $fromId = WorkflowStatus::query()->where('slug', $current)->value('id');
        if ($fromId) {
            $wfSlugs = \App\Models\WorkflowTransition::query()
                ->with('toStatus:id,slug,is_active')
                ->where('from_status_id', $fromId)
                ->get()
                ->filter(fn ($t) => $t->toStatus && $t->toStatus->is_active)
                ->pluck('toStatus.slug')
                ->all();
            $slugs = array_merge($slugs, $wfSlugs);
        }

        return array_values(array_unique(array_filter($slugs, fn ($s) => $s !== $current)));
    }

    /**
     * @return list<array{slug: string, name: string, color: string}>
     */
    private function activeStatuses(): array
    {
        $wf = WorkflowStatus::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get(['slug', 'name', 'color']);

        if ($wf->isNotEmpty()) {
            return $wf->map(fn (WorkflowStatus $s) => [
                'slug' => (string) $s->slug,
                'name' => (string) $s->name,
                'color' => (string) ($s->color ?: '#64748b'),
            ])->values()->all();
        }

        return array_map(fn (TaskStatusEnum $s) => [
            'slug' => $s->value,
            'name' => $s->label(),
            'color' => $s->color(),
        ], TaskStatusEnum::cases());
    }

    private function resolveQueue(mixed $queueId, mixed $queueKey): ?TaskQueue
    {
        if (! empty($queueKey)) {
            $queue = TaskQueue::query()
                ->whereRaw('UPPER(`key`) = ?', [strtoupper(trim((string) $queueKey))])
                ->where('is_active', true)
                ->first();
            if (! $queue) {
                throw ValidationException::withMessages(['queue_key' => "Очередь «{$queueKey}» не найдена."]);
            }

            return $queue;
        }

        if (! empty($queueId)) {
            $queue = TaskQueue::query()->whereKey((int) $queueId)->where('is_active', true)->first();
            if (! $queue) {
                throw ValidationException::withMessages(['queue_id' => 'Очередь не найдена.']);
            }

            return $queue;
        }

        return TaskQueue::query()->where('is_active', true)->orderBy('id')->first();
    }

    /**
     * @return list<string>
     */
    private function normalizeListParam(mixed $value): array
    {
        if (is_string($value)) {
            $value = array_filter(array_map('trim', explode(',', $value)));
        }

        if (! is_array($value)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map('strval', $value), fn ($v) => $v !== '')));
    }
}
