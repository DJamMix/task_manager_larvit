<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Support\AgentTokenAbilities;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class McpServerService
{
    public const SUPPORTED_PROTOCOL_VERSIONS = ['2025-03-26', '2024-11-05'];

    public function __construct(
        private readonly AgentTaskService $tasks,
        private readonly AgentChatService $chats,
        private readonly AgentOpenApiBuilder $openApi,
    ) {}

    /**
     * @param  array<string, mixed>  $message
     * @return array<string, mixed>|null null для notification (HTTP 202 без тела)
     */
    public function handleMessage(User $user, array $message): ?array
    {
        $id = $message['id'] ?? null;
        $method = (string) ($message['method'] ?? '');
        $params = is_array($message['params'] ?? null) ? $message['params'] : [];

        // Notification без id
        if (! array_key_exists('id', $message) || str_starts_with($method, 'notifications/')) {
            return null;
        }

        try {
            $result = match ($method) {
                'initialize' => $this->initialize($params),
                'ping' => new \stdClass,
                'tools/list' => ['tools' => $this->listTools($user)],
                'tools/call' => $this->callTool($user, $params),
                'resources/list' => ['resources' => $this->listResources()],
                'resources/read' => $this->readResource($user, $params),
                'prompts/list' => ['prompts' => $this->listPrompts()],
                'prompts/get' => $this->getPrompt($params),
                default => null,
            };

            if ($result === null) {
                return $this->jsonRpcError($id, -32601, "Method not found: {$method}");
            }

            return [
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => $result,
            ];
        } catch (\Throwable $e) {
            return $this->jsonRpcError($id, -32603, $e->getMessage());
        }
    }

    private function initialize(array $params): array
    {
        $requested = (string) ($params['protocolVersion'] ?? '2025-03-26');
        $version = in_array($requested, self::SUPPORTED_PROTOCOL_VERSIONS, true)
            ? $requested
            : self::SUPPORTED_PROTOCOL_VERSIONS[0];

        return [
            'protocolVersion' => $version,
            'capabilities' => [
                'tools' => ['listChanged' => false],
                'resources' => ['subscribe' => false, 'listChanged' => false],
                'prompts' => ['listChanged' => false],
            ],
            'serverInfo' => [
                'name' => strtolower((string) config('app.name', 'crewdev')).'-tasks-mcp',
                'version' => '1.0.0',
            ],
            'instructions' => 'Таск-менеджер. Сначала вызывай get_context (один запрос: права, проекты, категории, очереди, статусы, приоритеты, спринты, доски). Задачи можно искать и передавать по числовому id (42) или ключу (PHP-42). Ответы list_tasks компактные; используй fields для ещё более коротких ответов. Для массовой смены статуса используй batch_update_status. Доступны только действия, разрешённые правами пользователя и токена.',
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listTools(User $user): array
    {
        $granted = AgentTokenAbilities::effectiveFor($user);
        $tools = [];

        foreach ($this->allToolDefinitions() as $tool) {
            if (! in_array($tool['ability'], $granted, true)) {
                continue;
            }
            $tools[] = [
                'name' => $tool['name'],
                'description' => $tool['description'],
                'inputSchema' => $tool['inputSchema'],
            ];
        }

        return $tools;
    }

    private function callTool(User $user, array $params): array
    {
        $name = (string) ($params['name'] ?? '');
        $args = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];

        $definition = null;
        foreach ($this->allToolDefinitions() as $tool) {
            if ($tool['name'] === $name) {
                $definition = $tool;
                break;
            }
        }

        if ($definition === null) {
            return $this->toolError("Неизвестный инструмент: {$name}");
        }

        if (! AgentTokenAbilities::allows($user, $definition['ability'])) {
            return $this->toolError("Нет права «{$definition['ability']}» для вызова {$name}. Проверьте права роли и scopes токена в /admin/ai-agents.");
        }

        try {
            $data = $this->executeTool($user, $name, $args);

            return [
                'content' => [
                    [
                        'type' => 'text',
                        'text' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ],
                ],
                'structuredContent' => is_array($data) ? $data : ['result' => $data],
                'isError' => false,
            ];
        } catch (ValidationException $e) {
            $msg = collect($e->errors())->flatten()->implode(' ');

            return $this->toolError('Ошибка валидации: '.($msg ?: $e->getMessage()));
        } catch (HttpExceptionInterface $e) {
            return $this->toolError($e->getMessage() ?: ('HTTP '.$e->getStatusCode()));
        } catch (\Throwable $e) {
            return $this->toolError('Ошибка: '.$e->getMessage());
        }
    }

    private function executeTool(User $user, string $name, array $args): mixed
    {
        $granted = AgentTokenAbilities::effectiveFor($user);

        return match ($name) {
            'get_context' => $this->tasks->context($user, $granted),
            'get_my_summary' => $this->tasks->summary($user, $granted),
            'list_tasks' => $this->tasks->listTasks($user, $args),
            'get_task' => $this->tasks->getTaskDetail(
                $user,
                $this->tasks->resolveTask($user, $args['task'] ?? $args['id'] ?? ''),
                [
                    'include_comments' => $args['include_comments'] ?? true,
                    'include_history' => $args['include_history'] ?? false,
                    'include_time' => $args['include_time'] ?? false,
                    'include_links' => $args['include_links'] ?? true,
                    'include_attachments' => $args['include_attachments'] ?? false,
                ]
            ),
            'create_task' => $this->tasks->getTaskDetail(
                $user,
                $this->tasks->createTask($user, $args),
                ['include_comments' => false, 'include_history' => false, 'include_links' => false]
            ),
            'update_task' => $this->tasks->getTaskDetail(
                $user,
                $this->tasks->updateTask(
                    $user,
                    $this->tasks->resolveTask($user, $args['task'] ?? $args['id'] ?? ''),
                    $args
                ),
                ['include_comments' => false, 'include_history' => false, 'include_links' => false]
            ),
            'batch_update_status' => $this->tasks->batchUpdateStatus(
                $user,
                is_array($args['tasks'] ?? null) ? $args['tasks'] : [],
                (string) ($args['status'] ?? ''),
                isset($args['note']) ? (string) $args['note'] : null
            ),
            'add_comment' => $this->tasks->formatComment(
                $this->tasks->addComment(
                    $user,
                    $this->tasks->resolveTask($user, $args['task'] ?? $args['id'] ?? ''),
                    (string) ($args['text'] ?? ''),
                    isset($args['parent_id']) ? (int) $args['parent_id'] : null,
                    is_array($args['notify_user_ids'] ?? null) ? $args['notify_user_ids'] : []
                )
            ),
            'link_tasks' => (function () use ($user, $args) {
                $link = $this->tasks->linkTasks(
                    $user,
                    $this->tasks->resolveTask($user, $args['task'] ?? ''),
                    $args['related_task'] ?? '',
                    (string) ($args['relation'] ?? 'relates')
                );

                return [
                    'id' => (int) $link->id,
                    'relation' => (string) $link->relation,
                    'related_task_id' => (int) $link->related_task_id,
                    'related_key' => $link->relatedTask?->displayKey(),
                ];
            })(),
            'log_time' => (function () use ($user, $args) {
                $task = $this->tasks->resolveTask($user, $args['task'] ?? '');
                $entry = $this->tasks->logTime($user, $task, $args);
                $task->refresh();

                return [
                    'entry_id' => (string) $entry->id,
                    'task_key' => $task->displayKey(),
                    'hours_logged' => (float) $entry->hours_spent,
                    'work_date' => $entry->work_date?->format('Y-m-d'),
                    'task_hours_spent_total' => (float) ($task->hours_spent ?? 0),
                    'task_estimation_hours' => $task->estimation_hours !== null ? (float) $task->estimation_hours : null,
                ];
            })(),
            'get_board' => $this->tasks->getBoard(
                $user,
                isset($args['board_id']) ? (int) $args['board_id'] : null,
                isset($args['project_id']) ? (int) $args['project_id'] : null
            ),
            'move_task_on_board' => (function () use ($user, $args) {
                $task = $this->tasks->moveTaskOnBoard(
                    $user,
                    $args['task'] ?? '',
                    (string) ($args['status'] ?? ''),
                    isset($args['board_id']) ? (int) $args['board_id'] : null
                );

                return $this->tasks->compactTask($task);
            })(),
            'list_sprints' => [
                'sprints' => $this->tasks->listSprints(
                    $user,
                    isset($args['project_id']) ? (int) $args['project_id'] : null,
                    isset($args['status']) ? (string) $args['status'] : null
                ),
            ],
            'assign_task_to_sprint' => $this->tasks->compactTask(
                $this->tasks->assignSprint(
                    $user,
                    $args['task'] ?? '',
                    array_key_exists('sprint_id', $args) && $args['sprint_id'] !== null ? (int) $args['sprint_id'] : null
                )
            ),
            'list_chats' => [
                'chats' => $this->chats->listChats($user, (int) ($args['limit'] ?? 30)),
            ],
            'get_chat_messages' => $this->chats->getMessages(
                $user,
                (int) ($args['chat_id'] ?? 0),
                (int) ($args['limit'] ?? 30),
                isset($args['before_id']) ? (int) $args['before_id'] : null
            ),
            'send_chat_message' => $this->chats->sendMessage(
                $user,
                (int) ($args['chat_id'] ?? 0),
                (string) ($args['text'] ?? ''),
                isset($args['parent_id']) ? (int) $args['parent_id'] : null,
                isset($args['task_id']) ? (int) $args['task_id'] : null
            ),
            default => throw new \RuntimeException("Unhandled tool: {$name}"),
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function listResources(): array
    {
        return [
            [
                'uri' => 'taskmanager://context',
                'name' => 'Контекст рабочего пространства',
                'description' => 'Текущий пользователь, права токена, проекты, категории, очереди, статусы, приоритеты, доски и спринты.',
                'mimeType' => 'application/json',
            ],
            [
                'uri' => 'taskmanager://openapi.json',
                'name' => 'REST API OpenAPI 3.1',
                'description' => 'Спецификация REST API /api/v1/*',
                'mimeType' => 'application/json',
            ],
        ];
    }

    private function readResource(User $user, array $params): array
    {
        $uri = (string) ($params['uri'] ?? '');
        $payload = match ($uri) {
            'taskmanager://context' => $this->tasks->context($user, AgentTokenAbilities::effectiveFor($user)),
            'taskmanager://openapi.json' => $this->openApi->build(),
            default => throw new \RuntimeException("Resource not found: {$uri}"),
        };

        return [
            'contents' => [
                [
                    'uri' => $uri,
                    'mimeType' => 'application/json',
                    'text' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ],
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function listPrompts(): array
    {
        return [
            [
                'name' => 'daily_standup',
                'description' => 'Краткий отчёт: что в работе, что горит/просрочено, что во входящих и сколько часов списано.',
            ],
            [
                'name' => 'triage_inbox',
                'description' => 'Разобрать входящие задачи и предложить порядок выполнения по приоритетам и дедлайнам.',
            ],
            [
                'name' => 'create_structured_task',
                'description' => 'Подготовить и создать аккуратную задачу с очередью, проектом, приоритетом и оценкой.',
                'arguments' => [
                    ['name' => 'idea', 'description' => 'Краткое описание задачи от пользователя', 'required' => true],
                ],
            ],
        ];
    }

    private function getPrompt(array $params): array
    {
        $name = (string) ($params['name'] ?? '');
        $args = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];

        $text = match ($name) {
            'daily_standup' => 'Вызови get_my_summary и коротко собери стендап: 1) в работе, 2) просроченные/критичные, 3) входящие, 4) списанные часы (сегодня/неделя/месяц). Без воды.',
            'triage_inbox' => 'Вызови list_tasks с scope="inbox" и предложи план разбора: приоритет, с чего начать, какие задачи стоит уточнить или оценить.',
            'create_structured_task' => 'Сначала вызови get_context, подбери подходящие project_id, category_id, queue_key и priority для задачи «'.((string) ($args['idea'] ?? '')).'». Затем покажи черновик или создай задачу через create_task с понятным названием и описанием.',
            default => throw new \RuntimeException("Prompt not found: {$name}"),
        };

        return [
            'description' => $name,
            'messages' => [
                [
                    'role' => 'user',
                    'content' => ['type' => 'text', 'text' => $text],
                ],
            ],
        ];
    }

    /**
     * Компактные, хорошо документированные схемы инструментов.
     *
     * @return list<array{name: string, ability: string, description: string, inputSchema: array<string, mixed>}>
     */
    private function allToolDefinitions(): array
    {
        return [
            [
                'name' => 'get_context',
                'ability' => AgentTokenAbilities::TASKS_READ,
                'description' => 'Один вызов: текущий пользователь, права, проекты, категории, очереди, статусы, приоритеты, типы, исполнители, доски и активные спринты.',
                'inputSchema' => ['type' => 'object', 'properties' => new \stdClass],
            ],
            [
                'name' => 'get_my_summary',
                'ability' => AgentTokenAbilities::TASKS_READ,
                'description' => 'Сводка дня: счётчики (входящие, в работе, тест, просрочено), часы (сегодня/неделя/месяц), топ срочных и просроченных задач.',
                'inputSchema' => ['type' => 'object', 'properties' => new \stdClass],
            ],
            [
                'name' => 'list_tasks',
                'ability' => AgentTokenAbilities::TASKS_READ,
                'description' => 'Поиск и фильтрация задач (компактные карточки). Поддерживает проекцию fields.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'scope' => ['type' => 'string', 'enum' => ['my', 'inbox', 'created', 'watching', 'active', 'completed', 'overdue', 'all']],
                        'project_id' => ['type' => 'integer'],
                        'status' => ['type' => 'string', 'description' => 'Один slug или через запятую'],
                        'priority' => ['type' => 'string', 'description' => 'emergency|blocker|high|medium|low|trivial (или csv)'],
                        'executor_id' => ['type' => 'integer'],
                        'creator_id' => ['type' => 'integer'],
                        'category_id' => ['type' => 'integer'],
                        'queue_id' => ['type' => 'integer'],
                        'sprint_id' => ['type' => 'string', 'description' => 'id спринта или "none"'],
                        'board_id' => ['type' => 'integer'],
                        'type_task' => ['type' => 'string', 'enum' => ['default', 'bug']],
                        'overdue' => ['type' => 'boolean'],
                        'q' => ['type' => 'string', 'description' => 'Текст, id или ключ задачи (PHP-42)'],
                        'sort' => ['type' => 'string', 'enum' => ['priority', 'deadline', 'newest', 'oldest', 'updated']],
                        'fields' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                        'page' => ['type' => 'integer', 'minimum' => 1],
                    ],
                ],
            ],
            [
                'name' => 'get_task',
                'ability' => AgentTokenAbilities::TASKS_READ,
                'description' => 'Подробная карточка задачи по id (42) или ключу (PHP-42), включая допустимые переходы статуса.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['task'],
                    'properties' => [
                        'task' => ['type' => 'string', 'description' => 'ID или ключ (например PHP-42)'],
                        'include_comments' => ['type' => 'boolean'],
                        'include_history' => ['type' => 'boolean'],
                        'include_time' => ['type' => 'boolean'],
                        'include_links' => ['type' => 'boolean'],
                        'include_attachments' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                'name' => 'create_task',
                'ability' => AgentTokenAbilities::TASKS_CREATE,
                'description' => 'Создать задачу. Сотрудник без прав менеджера может создавать только на себя и в доступных проектах.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['name', 'project_id'],
                    'properties' => [
                        'name' => ['type' => 'string'],
                        'description' => ['type' => 'string'],
                        'project_id' => ['type' => 'integer'],
                        'category_id' => ['type' => 'integer'],
                        'queue_id' => ['type' => 'integer'],
                        'queue_key' => ['type' => 'string', 'description' => 'Например PHP, FRONTEND, DEVOPS'],
                        'executor_id' => ['type' => 'integer'],
                        'priority' => ['type' => 'string', 'enum' => ['emergency', 'blocker', 'high', 'medium', 'low', 'trivial']],
                        'type_task' => ['type' => 'string', 'enum' => ['default', 'bug']],
                        'status' => ['type' => 'string'],
                        'estimation_hours' => ['type' => 'number'],
                        'end_datetime' => ['type' => 'string', 'description' => 'ISO-дата или YYYY-MM-DD HH:MM'],
                        'observers_ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
                        'sprint_id' => ['type' => 'integer'],
                        'board_id' => ['type' => 'integer'],
                    ],
                ],
            ],
            [
                'name' => 'update_task',
                'ability' => AgentTokenAbilities::TASKS_UPDATE,
                'description' => 'Обновить поля и/или статус задачи (оценка, описание, приоритет, исполнитель, спринт, статус).',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['task'],
                    'properties' => [
                        'task' => ['type' => 'string', 'description' => 'ID или ключ (PHP-42)'],
                        'name' => ['type' => 'string'],
                        'description' => ['type' => 'string'],
                        'status' => ['type' => 'string'],
                        'note' => ['type' => 'string', 'description' => 'Примечание к смене статуса'],
                        'priority' => ['type' => 'string', 'enum' => ['emergency', 'blocker', 'high', 'medium', 'low', 'trivial']],
                        'type_task' => ['type' => 'string', 'enum' => ['default', 'bug']],
                        'project_id' => ['type' => 'integer'],
                        'category_id' => ['type' => 'integer'],
                        'executor_id' => ['type' => 'integer'],
                        'estimation_hours' => ['type' => 'number'],
                        'end_datetime' => ['type' => 'string'],
                        'observers_ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
                        'sprint_id' => ['type' => 'integer'],
                        'board_id' => ['type' => 'integer'],
                    ],
                ],
            ],
            [
                'name' => 'batch_update_status',
                'ability' => AgentTokenAbilities::TASKS_UPDATE,
                'description' => 'Массово перевести несколько задач в один статус за один вызов.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['tasks', 'status'],
                    'properties' => [
                        'tasks' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Список ID или ключей'],
                        'status' => ['type' => 'string'],
                        'note' => ['type' => 'string'],
                    ],
                ],
            ],
            [
                'name' => 'add_comment',
                'ability' => AgentTokenAbilities::COMMENTS_WRITE,
                'description' => 'Добавить комментарий или ответ к задаче.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['task', 'text'],
                    'properties' => [
                        'task' => ['type' => 'string'],
                        'text' => ['type' => 'string'],
                        'parent_id' => ['type' => 'integer'],
                        'notify_user_ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
                    ],
                ],
            ],
            [
                'name' => 'link_tasks',
                'ability' => AgentTokenAbilities::TASKS_UPDATE,
                'description' => 'Связать две задачи (relates, blocks, blocked_by, parent, subtask).',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['task', 'related_task', 'relation'],
                    'properties' => [
                        'task' => ['type' => 'string'],
                        'related_task' => ['type' => 'string'],
                        'relation' => ['type' => 'string', 'enum' => ['relates', 'blocks', 'blocked_by', 'parent', 'subtask']],
                    ],
                ],
            ],
            [
                'name' => 'log_time',
                'ability' => AgentTokenAbilities::TIME_WRITE,
                'description' => 'Списать отработанное время на задачу (0.25..24 ч).',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['task', 'hours_spent', 'work_description'],
                    'properties' => [
                        'task' => ['type' => 'string'],
                        'hours_spent' => ['type' => 'number', 'minimum' => 0.25, 'maximum' => 24],
                        'work_description' => ['type' => 'string'],
                        'work_date' => ['type' => 'string', 'description' => 'YYYY-MM-DD (по умолчанию сегодня)'],
                    ],
                ],
            ],
            [
                'name' => 'get_board',
                'ability' => AgentTokenAbilities::TASKS_READ,
                'description' => 'Получить Kanban-доску с задачами, сгруппированными по колонкам/статусам.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'board_id' => ['type' => 'integer'],
                        'project_id' => ['type' => 'integer'],
                    ],
                ],
            ],
            [
                'name' => 'move_task_on_board',
                'ability' => AgentTokenAbilities::BOARDS_WRITE,
                'description' => 'Переместить задачу в другую колонку (статус) и/или на другую доску.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['task', 'status'],
                    'properties' => [
                        'task' => ['type' => 'string'],
                        'status' => ['type' => 'string'],
                        'board_id' => ['type' => 'integer'],
                    ],
                ],
            ],
            [
                'name' => 'list_sprints',
                'ability' => AgentTokenAbilities::TASKS_READ,
                'description' => 'Список спринтов с количеством задач.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'project_id' => ['type' => 'integer'],
                        'status' => ['type' => 'string', 'enum' => ['planned', 'active', 'closed']],
                    ],
                ],
            ],
            [
                'name' => 'assign_task_to_sprint',
                'ability' => AgentTokenAbilities::BOARDS_WRITE,
                'description' => 'Добавить задачу в спринт (или убрать, передав sprint_id=null).',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['task', 'sprint_id'],
                    'properties' => [
                        'task' => ['type' => 'string'],
                        'sprint_id' => ['type' => ['integer', 'null']],
                    ],
                ],
            ],
            [
                'name' => 'list_chats',
                'ability' => AgentTokenAbilities::CHATS_READ,
                'description' => 'Список чатов пользователя и количество непрочитанных.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                    ],
                ],
            ],
            [
                'name' => 'get_chat_messages',
                'ability' => AgentTokenAbilities::CHATS_READ,
                'description' => 'Последние сообщения из чата пользователя.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['chat_id'],
                    'properties' => [
                        'chat_id' => ['type' => 'integer'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                        'before_id' => ['type' => 'integer'],
                    ],
                ],
            ],
            [
                'name' => 'send_chat_message',
                'ability' => AgentTokenAbilities::CHATS_WRITE,
                'description' => 'Отправить сообщение от имени пользователя в его чат.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['chat_id', 'text'],
                    'properties' => [
                        'chat_id' => ['type' => 'integer'],
                        'text' => ['type' => 'string'],
                        'parent_id' => ['type' => 'integer'],
                        'task_id' => ['type' => 'integer'],
                    ],
                ],
            ],
        ];
    }

    private function toolError(string $message): array
    {
        return [
            'content' => [
                ['type' => 'text', 'text' => $message],
            ],
            'isError' => true,
        ];
    }

    private function jsonRpcError(mixed $id, int $code, string $message): array
    {
        return [
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
        ];
    }
}
