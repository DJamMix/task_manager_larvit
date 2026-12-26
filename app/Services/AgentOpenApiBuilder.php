<?php

declare(strict_types=1);

namespace App\Services;

class AgentOpenApiBuilder
{
    public function build(): array
    {
        $baseUrl = rtrim(url('/api/v1'), '/');

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => config('app.name').' Agent API',
                'version' => '1.0.0',
                'description' => 'Персональный API для AI-агентов (права = права пользователя в Orchid ∩ abilities токена). Выпуск токена: /admin/ai-agents. MCP-эндпоинт: '.url('/api/mcp'),
            ],
            'servers' => [
                ['url' => $baseUrl],
            ],
            'security' => [
                ['bearerAuth' => []],
            ],
            'components' => [
                'securitySchemes' => [
                    'bearerAuth' => [
                        'type' => 'http',
                        'scheme' => 'bearer',
                        'bearerFormat' => 'Sanctum Personal Access Token',
                    ],
                ],
            ],
            'paths' => [
                '/context' => [
                    'get' => [
                        'summary' => 'Контекст пользователя: права, проекты, категории, очереди, статусы, приоритеты, доски и спринты',
                        'tags' => ['Context'],
                        'responses' => ['200' => ['description' => 'OK']],
                    ],
                ],
                '/summary' => [
                    'get' => [
                        'summary' => 'Сводка дня: входящие, в работе, просроченные, часы за сегодня/неделю/месяц',
                        'tags' => ['Context'],
                        'responses' => ['200' => ['description' => 'OK']],
                    ],
                ],
                '/tasks' => [
                    'get' => [
                        'summary' => 'Список задач с фильтрами и компактной проекцией',
                        'tags' => ['Tasks'],
                        'parameters' => [
                            ['name' => 'scope', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => ['my', 'inbox', 'created', 'watching', 'active', 'completed', 'overdue', 'all']]],
                            ['name' => 'project_id', 'in' => 'query', 'schema' => ['type' => 'integer']],
                            ['name' => 'status', 'in' => 'query', 'schema' => ['type' => 'string']],
                            ['name' => 'priority', 'in' => 'query', 'schema' => ['type' => 'string']],
                            ['name' => 'executor_id', 'in' => 'query', 'schema' => ['type' => 'integer']],
                            ['name' => 'category_id', 'in' => 'query', 'schema' => ['type' => 'integer']],
                            ['name' => 'queue_id', 'in' => 'query', 'schema' => ['type' => 'integer']],
                            ['name' => 'sprint_id', 'in' => 'query', 'schema' => ['type' => 'string']],
                            ['name' => 'board_id', 'in' => 'query', 'schema' => ['type' => 'integer']],
                            ['name' => 'overdue', 'in' => 'query', 'schema' => ['type' => 'boolean']],
                            ['name' => 'q', 'in' => 'query', 'schema' => ['type' => 'string']],
                            ['name' => 'sort', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => ['priority', 'deadline', 'newest', 'oldest', 'updated']]],
                            ['name' => 'fields', 'in' => 'query', 'schema' => ['type' => 'string']],
                            ['name' => 'limit', 'in' => 'query', 'schema' => ['type' => 'integer']],
                            ['name' => 'page', 'in' => 'query', 'schema' => ['type' => 'integer']],
                        ],
                        'responses' => ['200' => ['description' => 'OK']],
                    ],
                    'post' => [
                        'summary' => 'Создать задачу (требуется tasks:create)',
                        'tags' => ['Tasks'],
                        'responses' => ['201' => ['description' => 'Created']],
                    ],
                ],
                '/tasks/batch-status' => [
                    'post' => [
                        'summary' => 'Массовая смена статуса нескольких задач (требуется tasks:update)',
                        'tags' => ['Tasks'],
                        'responses' => ['200' => ['description' => 'OK']],
                    ],
                ],
                '/tasks/{idOrKey}' => [
                    'get' => [
                        'summary' => 'Детальная карточка задачи по ID или ключу (PHP-42)',
                        'tags' => ['Tasks'],
                        'parameters' => [
                            ['name' => 'idOrKey', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']],
                            ['name' => 'include_comments', 'in' => 'query', 'schema' => ['type' => 'boolean']],
                            ['name' => 'include_history', 'in' => 'query', 'schema' => ['type' => 'boolean']],
                            ['name' => 'include_time', 'in' => 'query', 'schema' => ['type' => 'boolean']],
                            ['name' => 'include_links', 'in' => 'query', 'schema' => ['type' => 'boolean']],
                            ['name' => 'include_attachments', 'in' => 'query', 'schema' => ['type' => 'boolean']],
                        ],
                        'responses' => ['200' => ['description' => 'OK']],
                    ],
                    'patch' => [
                        'summary' => 'Обновить поля и/или статус задачи (требуется tasks:update)',
                        'tags' => ['Tasks'],
                        'responses' => ['200' => ['description' => 'OK']],
                    ],
                ],
                '/tasks/{idOrKey}/status' => [
                    'post' => [
                        'summary' => 'Перевести задачу в статус (требуется tasks:update)',
                        'tags' => ['Tasks'],
                        'responses' => ['200' => ['description' => 'OK']],
                    ],
                ],
                '/tasks/{idOrKey}/comments' => [
                    'post' => [
                        'summary' => 'Добавить комментарий к задаче (требуется comments:write)',
                        'tags' => ['Tasks'],
                        'responses' => ['201' => ['description' => 'Created']],
                    ],
                ],
                '/tasks/{idOrKey}/links' => [
                    'post' => [
                        'summary' => 'Связать задачу с другой задачей (требуется tasks:update)',
                        'tags' => ['Tasks'],
                        'responses' => ['201' => ['description' => 'Created']],
                    ],
                ],
                '/tasks/{idOrKey}/time' => [
                    'get' => [
                        'summary' => 'Записи времени по задаче (требуется tasks:read)',
                        'tags' => ['Time'],
                        'responses' => ['200' => ['description' => 'OK']],
                    ],
                    'post' => [
                        'summary' => 'Списать время на задачу (требуется time:write)',
                        'tags' => ['Time'],
                        'responses' => ['201' => ['description' => 'Created']],
                    ],
                ],
                '/boards' => [
                    'get' => [
                        'summary' => 'Получить Kanban-доску с колонками и задачами',
                        'tags' => ['Tracker'],
                        'responses' => ['200' => ['description' => 'OK']],
                    ],
                ],
                '/boards/move-task' => [
                    'post' => [
                        'summary' => 'Переместить задачу по доске (требуется boards:write)',
                        'tags' => ['Tracker'],
                        'responses' => ['200' => ['description' => 'OK']],
                    ],
                ],
                '/sprints' => [
                    'get' => [
                        'summary' => 'Список спринтов',
                        'tags' => ['Tracker'],
                        'responses' => ['200' => ['description' => 'OK']],
                    ],
                ],
                '/sprints/assign' => [
                    'post' => [
                        'summary' => 'Назначить задачу в спринт (требуется boards:write)',
                        'tags' => ['Tracker'],
                        'responses' => ['200' => ['description' => 'OK']],
                    ],
                ],
                '/chats' => [
                    'get' => [
                        'summary' => 'Список чатов пользователя (требуется chats:read)',
                        'tags' => ['Chats'],
                        'responses' => ['200' => ['description' => 'OK']],
                    ],
                ],
                '/chats/{chatId}/messages' => [
                    'get' => [
                        'summary' => 'Сообщения чата (требуется chats:read)',
                        'tags' => ['Chats'],
                        'responses' => ['200' => ['description' => 'OK']],
                    ],
                    'post' => [
                        'summary' => 'Отправить сообщение в чат (требуется chats:write)',
                        'tags' => ['Chats'],
                        'responses' => ['201' => ['description' => 'Created']],
                    ],
                ],
            ],
        ];
    }
}
