<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\CoreLayer\Enums\TaskPriorityEnum;
use App\CoreLayer\Enums\TaskStatusEnum;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskCategory;
use App\Models\TaskQueue;
use App\Models\User;
use App\Services\ProjectContext;
use App\Services\WebPushService;
use App\Support\AgentTokenAbilities;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Orchid\Platform\Models\Role;
use Tests\TestCase;

class AgentApiAndMcpTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mock(WebPushService::class, function ($mock) {
            $mock->shouldReceive('send')->andReturnNull();
            $mock->shouldReceive('isConfigured')->andReturnFalse();
        });
    }

    private function createUserWithRole(string $roleSlug): User
    {
        $role = Role::query()->where('slug', $roleSlug)->firstOrFail();

        $user = User::query()->create([
            'name' => 'Test '.ucfirst($roleSlug),
            'email' => 'test_'.uniqid().'@example.test',
            'password' => bcrypt('secret123'),
        ]);
        $user->roles()->attach($role->id);

        return $user->fresh('roles');
    }

    private function createAgentToken(User $user, array $abilities, string $name = 'Test Agent'): string
    {
        return $user->createToken($name, $abilities, now()->addDays(30))->plainTextToken;
    }

    public function test_public_openapi_and_mcp_info_endpoints_work(): void
    {
        $this->getJson('/api/v1/openapi.json')
            ->assertOk()
            ->assertJsonPath('openapi', '3.1.0')
            ->assertJsonStructure(['paths' => ['/context', '/tasks', '/tasks/{idOrKey}', '/tasks/batch-status']]);

        $this->getJson('/api/mcp')
            ->assertOk()
            ->assertJsonPath('transport', 'streamable-http');
    }

    public function test_unauthenticated_and_wildcard_tokens_are_rejected(): void
    {
        $this->getJson('/api/v1/context')->assertStatus(401);
        $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize'])->assertStatus(401);

        $admin = $this->createUserWithRole('admin');
        $mobileToken = $admin->createToken('android', ['*'])->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$mobileToken)
            ->getJson('/api/v1/context')
            ->assertStatus(403);

        $this->withHeader('Authorization', 'Bearer '.$mobileToken)
            ->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertStatus(403);
    }

    public function test_admin_full_rest_workflow_including_key_lookup_time_and_links(): void
    {
        $admin = $this->createUserWithRole('admin');
        $token = $this->createAgentToken($admin, [
            AgentTokenAbilities::TASKS_READ,
            AgentTokenAbilities::TASKS_CREATE,
            AgentTokenAbilities::TASKS_UPDATE,
            AgentTokenAbilities::COMMENTS_WRITE,
            AgentTokenAbilities::TIME_WRITE,
            AgentTokenAbilities::BOARDS_WRITE,
        ]);

        $headers = ['Authorization' => 'Bearer '.$token];

        // Context
        $ctxRes = $this->withHeaders($headers)->getJson('/api/v1/context')->assertOk();
        $ctxRes->assertJsonPath('user.is_task_manager', true);
        $ctxRes->assertJsonPath('user.can_assign_others', true);

        $project = Project::query()->where('is_active', true)->firstOrFail();
        $category = TaskCategory::query()->firstOrFail();
        $queue = TaskQueue::query()->where('is_active', true)->firstOrFail();

        // Create task 1 (verifying task_category_id is actually saved!)
        $create1 = $this->withHeaders($headers)->postJson('/api/v1/tasks', [
            'name' => 'Тест агентской задачи 1',
            'description' => 'Описание задачи',
            'project_id' => $project->id,
            'category_id' => $category->id,
            'queue_key' => $queue->key,
            'priority' => TaskPriorityEnum::HIGH->value,
            'estimation_hours' => 3.5,
        ])->assertCreated();

        $task1Key = $create1->json('task.key');
        $task1Id = (int) $create1->json('task.id');
        $this->assertSame($category->id, (int) Task::query()->findOrFail($task1Id)->task_category_id);
        $this->assertStringStartsWith(strtoupper($queue->key).'-', $task1Key);

        // Create task 2
        $create2 = $this->withHeaders($headers)->postJson('/api/v1/tasks', [
            'name' => 'Тест агентской задачи 2',
            'project_id' => $project->id,
            'queue_key' => $queue->key,
        ])->assertCreated();
        $task2Key = $create2->json('task.key');

        // Resolve by queue key
        $this->withHeaders($headers)
            ->getJson("/api/v1/tasks/{$task1Key}?include_comments=1&include_history=1&include_links=1")
            ->assertOk()
            ->assertJsonPath('task.id', $task1Id);

        // Compact projection
        $this->withHeaders($headers)
            ->getJson('/api/v1/tasks?scope=active&q='.urlencode('Тест агентской задачи 1').'&fields=name,status')
            ->assertOk()
            ->assertJsonPath('tasks.0.id', $task1Id);

        // Comment
        $this->withHeaders($headers)
            ->postJson("/api/v1/tasks/{$task1Key}/comments", ['text' => 'Комментарий от AI-агента'])
            ->assertCreated()
            ->assertJsonPath('comment.text', 'Комментарий от AI-агента');

        // Link tasks
        $this->withHeaders($headers)
            ->postJson("/api/v1/tasks/{$task1Key}/links", [
                'related_task' => $task2Key,
                'relation' => 'blocks',
            ])
            ->assertCreated()
            ->assertJsonPath('link.related_key', $task2Key);

        // Log time (ULID)
        $this->withHeaders($headers)
            ->postJson("/api/v1/tasks/{$task1Key}/time", [
                'hours_spent' => 1.25,
                'work_description' => 'Реализация и тесты',
            ])
            ->assertCreated()
            ->assertJsonPath('task_hours_spent_total', 1.25);

        $this->withHeaders($headers)
            ->getJson("/api/v1/tasks/{$task1Key}/time")
            ->assertOk()
            ->assertJsonPath('hours_spent_total', 1.25);

        // Batch status update
        $this->withHeaders($headers)
            ->postJson('/api/v1/tasks/batch-status', [
                'tasks' => [$task1Key, $task2Key],
                'status' => TaskStatusEnum::IN_PROGRESS->value,
                'note' => 'Взято агентом',
            ])
            ->assertOk()
            ->assertJsonPath('updated_count', 2)
            ->assertJsonPath('error_count', 0);

        // Summary + boards + sprints
        $this->withHeaders($headers)->getJson('/api/v1/summary')->assertOk()->assertJsonStructure(['counts', 'hours']);
        $this->withHeaders($headers)->getJson('/api/v1/boards')->assertOk()->assertJsonStructure(['columns']);
        $this->withHeaders($headers)->getJson('/api/v1/sprints')->assertOk()->assertJsonStructure(['sprints']);

        // chats:read NOT granted -> 403
        $this->withHeaders($headers)->getJson('/api/v1/chats')->assertStatus(403);
    }

    public function test_employee_is_scoped_to_own_projects_and_self_assignment(): void
    {
        $employee = $this->createUserWithRole('employee');
        $otherUser = $this->createUserWithRole('employee');

        $projects = Project::query()->where('is_active', true)->orderBy('id')->take(2)->get();
        $allowedProject = $projects[0];
        $forbiddenProject = $projects[1];

        DB::table('project_members')->insert([
            'project_id' => $allowedProject->id,
            'user_id' => $employee->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(ProjectContext::class)->forgetUserCache($employee->id);

        $token = $this->createAgentToken($employee, [
            AgentTokenAbilities::TASKS_READ,
            AgentTokenAbilities::TASKS_CREATE,
            AgentTokenAbilities::TASKS_UPDATE,
            AgentTokenAbilities::COMMENTS_WRITE,
        ]);
        $headers = ['Authorization' => 'Bearer '.$token];

        // Context shows employee restrictions
        $this->withHeaders($headers)
            ->getJson('/api/v1/context')
            ->assertOk()
            ->assertJsonPath('user.is_task_manager', false)
            ->assertJsonPath('user.can_assign_others', false);

        // Cannot create in forbidden project
        $this->withHeaders($headers)
            ->postJson('/api/v1/tasks', [
                'name' => 'Недоступный проект',
                'project_id' => $forbiddenProject->id,
            ])
            ->assertStatus(403);

        // Cannot assign another user
        $this->withHeaders($headers)
            ->postJson('/api/v1/tasks', [
                'name' => 'Задача коллеге',
                'project_id' => $allowedProject->id,
                'executor_id' => $otherUser->id,
            ])
            ->assertStatus(403);

        // Can create for self in allowed project
        $created = $this->withHeaders($headers)
            ->postJson('/api/v1/tasks', [
                'name' => 'Моя задача через агента',
                'project_id' => $allowedProject->id,
            ])
            ->assertCreated();

        $taskKey = $created->json('task.key');
        $this->assertSame($employee->id, (int) $created->json('task.executor.id'));

        // Can take into work
        $this->withHeaders($headers)
            ->postJson("/api/v1/tasks/{$taskKey}/status", ['status' => TaskStatusEnum::IN_PROGRESS->value])
            ->assertOk()
            ->assertJsonPath('task.status', TaskStatusEnum::IN_PROGRESS->value);

        // Scope intersection: read-only token cannot create
        Auth::forgetGuards();
        $readOnlyToken = $this->createAgentToken($employee, [AgentTokenAbilities::TASKS_READ], 'RO Agent');
        $this->withHeader('Authorization', 'Bearer '.$readOnlyToken)
            ->postJson('/api/v1/tasks', [
                'name' => 'Запрещено scope',
                'project_id' => $allowedProject->id,
            ])
            ->assertStatus(403);

        Auth::forgetGuards();
        // Cannot view another user's private task
        $otherTask = Task::query()->create([
            'name' => 'Чужая задача',
            'description' => 'Секрет',
            'project_id' => $forbiddenProject->id,
            'creator_id' => $otherUser->id,
            'executor_id' => $otherUser->id,
            'status' => TaskStatusEnum::NEW->value,
            'priority' => TaskPriorityEnum::MEDIUM->value,
        ]);

        $this->withHeaders($headers)
            ->getJson("/api/v1/tasks/{$otherTask->id}")
            ->assertStatus(403);
    }

    public function test_mcp_protocol_tools_filtering_and_execution(): void
    {
        $employee = $this->createUserWithRole('employee');
        $project = Project::query()->where('is_active', true)->firstOrFail();
        DB::table('project_members')->insert([
            'project_id' => $project->id,
            'user_id' => $employee->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(ProjectContext::class)->forgetUserCache($employee->id);

        $readOnlyToken = $this->createAgentToken($employee, [AgentTokenAbilities::TASKS_READ], 'MCP RO');
        $headers = ['Authorization' => 'Bearer '.$readOnlyToken];

        // initialize
        $this->withHeaders($headers)
            ->postJson('/api/mcp', [
                'jsonrpc' => '2.0',
                'id' => 1,
                'method' => 'initialize',
                'params' => ['protocolVersion' => '2025-03-26'],
            ])
            ->assertOk()
            ->assertJsonPath('result.protocolVersion', '2025-03-26')
            ->assertJsonStructure(['result' => ['capabilities', 'serverInfo', 'instructions']]);

        // notification -> 202
        $this->withHeaders($headers)
            ->postJson('/api/mcp', [
                'jsonrpc' => '2.0',
                'method' => 'notifications/initialized',
            ])
            ->assertStatus(202);

        // tools/list only contains tasks:read tools (no create_task, no list_chats!)
        $toolsRes = $this->withHeaders($headers)
            ->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'])
            ->assertOk();

        $toolNames = collect($toolsRes->json('result.tools'))->pluck('name')->all();
        $this->assertContains('get_context', $toolNames);
        $this->assertContains('list_tasks', $toolNames);
        $this->assertNotContains('create_task', $toolNames);
        $this->assertNotContains('list_chats', $toolNames);
        $this->assertNotContains('send_chat_message', $toolNames);

        // Calling forbidden tool returns isError=true
        $this->withHeaders($headers)
            ->postJson('/api/mcp', [
                'jsonrpc' => '2.0',
                'id' => 3,
                'method' => 'tools/call',
                'params' => ['name' => 'create_task', 'arguments' => ['name' => 'X', 'project_id' => $project->id]],
            ])
            ->assertOk()
            ->assertJsonPath('result.isError', true);

        // Full token can create task via MCP
        Auth::forgetGuards();
        $rwToken = $this->createAgentToken($employee, [
            AgentTokenAbilities::TASKS_READ,
            AgentTokenAbilities::TASKS_CREATE,
            AgentTokenAbilities::TASKS_UPDATE,
        ], 'MCP RW');

        $callCreate = $this->withHeader('Authorization', 'Bearer '.$rwToken)
            ->postJson('/api/mcp', [
                'jsonrpc' => '2.0',
                'id' => 4,
                'method' => 'tools/call',
                'params' => [
                    'name' => 'create_task',
                    'arguments' => [
                        'name' => 'Создано через MCP',
                        'project_id' => $project->id,
                        'priority' => 'high',
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('result.isError', false)
            ->assertJsonPath('result.structuredContent.name', 'Создано через MCP');

        $this->assertNotEmpty($callCreate->json('result.structuredContent.key'));

        // resources/list & prompts/list
        $this->withHeader('Authorization', 'Bearer '.$rwToken)
            ->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 5, 'method' => 'resources/list'])
            ->assertOk()
            ->assertJsonCount(2, 'result.resources');

        $this->withHeader('Authorization', 'Bearer '.$rwToken)
            ->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 6, 'method' => 'prompts/list'])
            ->assertOk()
            ->assertJsonCount(3, 'result.prompts');
    }

    public function test_ai_agents_and_admin_user_edit_screens_render_with_token_section(): void
    {
        $admin = $this->createUserWithRole('admin');
        $this->createAgentToken($admin, [AgentTokenAbilities::TASKS_READ], 'UI Check Token');

        $this->actingAs($admin)
            ->get('/admin/ai-agents')
            ->assertOk()
            ->assertSee('AI-агенты и MCP')
            ->assertSee('UI Check Token')
            ->assertSee('Выпустить токен')
            ->assertSee('Доступные инструменты MCP');

        // Profile stays clean without embedded MCP token card
        $this->actingAs($admin)
            ->get('/admin/profile')
            ->assertOk()
            ->assertDontSee('UI Check Token');

        $this->actingAs($admin)
            ->get("/admin/users/{$admin->id}/edit")
            ->assertOk()
            ->assertSee('API-токены AI-агентов')
            ->assertSee('UI Check Token');
    }

    public function test_user_can_create_and_revoke_token_via_ai_agents_screen(): void
    {
        $employee = $this->createUserWithRole('employee');

        $res = $this->actingAs($employee)->post('/admin/ai-agents/createAgentToken', [
            'agent_token' => [
                'name' => 'Claude Code Test',
                'expires_days' => '90',
                'abilities' => [
                    'tasks:read' => '1',
                    'tasks:create' => '1',
                    'chats:write' => '0',
                ],
            ],
        ]);

        $res->assertRedirect('/admin/ai-agents');
        $res->assertSessionHas('new_agent_token');

        $token = $employee->tokens()->where('name', 'Claude Code Test')->first();
        $this->assertNotNull($token);
        $this->assertEqualsCanonicalizing(['tasks:read', 'tasks:create'], $token->abilities);

        // Revoke via AI agents screen
        $this->actingAs($employee)
            ->post('/admin/ai-agents/revokeAgentToken?token_id='.$token->id)
            ->assertRedirect('/admin/ai-agents');

        $this->assertNull($employee->tokens()->whereKey($token->id)->first());
    }

    public function test_expired_token_is_rejected(): void
    {
        $admin = $this->createUserWithRole('admin');
        $expired = $admin->createToken('Expired Agent', [AgentTokenAbilities::TASKS_READ], now()->subDay())->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$expired)
            ->getJson('/api/v1/context')
            ->assertStatus(401);
    }

    public function test_client_and_contact_cannot_escalate_scopes_or_read_other_projects(): void
    {
        $projects = Project::query()->where('is_active', true)->orderBy('id')->take(2)->get();
        $ownProject = $projects[0];
        $otherProject = $projects[1];

        $client = $this->createUserWithRole('client');
        $client->projects()->attach($ownProject->id);

        $sanitized = AgentTokenAbilities::sanitizeFor($client, [
            AgentTokenAbilities::TASKS_READ,
            AgentTokenAbilities::TASKS_CREATE,
            AgentTokenAbilities::TASKS_UPDATE,
            AgentTokenAbilities::TIME_WRITE,
            AgentTokenAbilities::BOARDS_WRITE,
            AgentTokenAbilities::COMMENTS_WRITE,
        ]);
        $this->assertEqualsCanonicalizing(
            [AgentTokenAbilities::TASKS_READ, AgentTokenAbilities::COMMENTS_WRITE],
            $sanitized
        );

        $token = $this->createAgentToken($client, [
            AgentTokenAbilities::TASKS_READ,
            AgentTokenAbilities::TASKS_CREATE, // даже если кто-то руками записал в БД!
            AgentTokenAbilities::COMMENTS_WRITE,
        ], 'Client Token');

        // Пересечение прав должно заблокировать создание задачи клиенту
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/tasks', [
                'name' => 'Попытка клиента',
                'project_id' => $ownProject->id,
            ])
            ->assertStatus(403);

        Auth::forgetGuards();

        $otherTask = Task::query()->create([
            'name' => 'Чужой проект',
            'description' => 'Скрыто',
            'project_id' => $otherProject->id,
            'creator_id' => $this->createUserWithRole('admin')->id,
            'status' => TaskStatusEnum::NEW->value,
            'priority' => TaskPriorityEnum::MEDIUM->value,
        ]);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson("/api/v1/tasks/{$otherTask->id}")
            ->assertStatus(403);

        // Contact sees only observed tasks in assigned project
        Auth::forgetGuards();
        $contact = $this->createUserWithRole('client_contact');
        $contact->projects()->attach($ownProject->id);
        $admin = $this->createUserWithRole('admin');

        $hiddenTask = Task::query()->create([
            'name' => 'Не наблюдаю',
            'description' => '',
            'project_id' => $ownProject->id,
            'creator_id' => $admin->id,
            'status' => TaskStatusEnum::NEW->value,
            'priority' => TaskPriorityEnum::MEDIUM->value,
        ]);
        $observedTask = Task::query()->create([
            'name' => 'Наблюдаю',
            'description' => '',
            'project_id' => $ownProject->id,
            'creator_id' => $admin->id,
            'observers_ids' => [$contact->id],
            'status' => TaskStatusEnum::NEW->value,
            'priority' => TaskPriorityEnum::MEDIUM->value,
        ]);

        $contactToken = $this->createAgentToken($contact, [AgentTokenAbilities::TASKS_READ], 'Contact Token');
        $this->withHeader('Authorization', 'Bearer '.$contactToken)
            ->getJson("/api/v1/tasks/{$hiddenTask->id}")
            ->assertStatus(403);

        Auth::forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$contactToken)
            ->getJson("/api/v1/tasks/{$observedTask->id}")
            ->assertOk()
            ->assertJsonPath('task.id', $observedTask->id);
    }

    public function test_chats_boards_sprints_validation_and_edge_cases(): void
    {
        $admin = $this->createUserWithRole('admin');
        $project = Project::query()->where('is_active', true)->firstOrFail();
        $queue = TaskQueue::query()->where('is_active', true)->firstOrFail();

        $token = $this->createAgentToken($admin, [
            AgentTokenAbilities::TASKS_READ,
            AgentTokenAbilities::TASKS_CREATE,
            AgentTokenAbilities::TASKS_UPDATE,
            AgentTokenAbilities::TIME_WRITE,
            AgentTokenAbilities::BOARDS_WRITE,
            AgentTokenAbilities::CHATS_READ,
            AgentTokenAbilities::CHATS_WRITE,
        ], 'Full Agent');
        $headers = ['Authorization' => 'Bearer '.$token];

        // Nonexistent task -> 404
        $this->withHeaders($headers)->getJson('/api/v1/tasks/NONEXISTENT-999999')->assertStatus(404);

        // Create task
        $t1 = $this->withHeaders($headers)->postJson('/api/v1/tasks', [
            'name' => 'Тест edge cases',
            'project_id' => $project->id,
            'queue_key' => $queue->key,
            'type_task' => 'bug',
            'priority' => 'emergency',
        ])->assertCreated();
        $key = $t1->json('task.key');
        $tid = (int) $t1->json('task.id');

        // Self-link validation -> 422
        $this->withHeaders($headers)->postJson("/api/v1/tasks/{$key}/links", [
            'related_task' => $key,
            'relation' => 'relates',
        ])->assertStatus(422);

        // Time bounds validation -> 422
        $this->withHeaders($headers)->postJson("/api/v1/tasks/{$key}/time", [
            'hours_spent' => 0.1,
            'work_description' => 'Слишком мало',
        ])->assertStatus(422);

        $this->withHeaders($headers)->postJson("/api/v1/tasks/{$key}/time", [
            'hours_spent' => 30,
            'work_description' => 'Слишком много',
        ])->assertStatus(422);

        // Partial batch status (1 ok, 1 missing)
        $this->withHeaders($headers)->postJson('/api/v1/tasks/batch-status', [
            'tasks' => [$key, 'PHP-999999'],
            'status' => TaskStatusEnum::IN_PROGRESS->value,
        ])->assertOk()
            ->assertJsonPath('updated_count', 1)
            ->assertJsonPath('error_count', 1);

        // Move task on board & assign sprint (create temp sprint in tx)
        $sprint = \App\Models\Sprint::query()->create([
            'name' => 'Test Sprint',
            'project_id' => $project->id,
            'status' => 'active',
            'created_by' => $admin->id,
        ]);

        $this->withHeaders($headers)->postJson('/api/v1/boards/move-task', [
            'task' => $key,
            'status' => TaskStatusEnum::TESTING_STAGE->value,
        ])->assertOk()->assertJsonPath('task.status', TaskStatusEnum::TESTING_STAGE->value);

        $this->withHeaders($headers)->postJson('/api/v1/sprints/assign', [
            'task' => $key,
            'sprint_id' => $sprint->id,
        ])->assertOk();

        $this->assertSame($sprint->id, (int) Task::query()->findOrFail($tid)->sprint_id);

        // Remove from sprint
        $this->withHeaders($headers)->postJson('/api/v1/sprints/assign', [
            'task' => $key,
            'sprint_id' => null,
        ])->assertOk();
        $this->assertNull(Task::query()->findOrFail($tid)->sprint_id);

        // Chats opt-in via MCP & REST
        $realAdmin = User::query()->find(2);
        if ($realAdmin) {
            Auth::forgetGuards();
            $chatToken = $this->createAgentToken($realAdmin, [
                AgentTokenAbilities::TASKS_READ,
                AgentTokenAbilities::CHATS_READ,
            ], 'Admin Chat RO');

            $chatRes = $this->withHeader('Authorization', 'Bearer '.$chatToken)
                ->getJson('/api/v1/chats')
                ->assertOk();

            $firstChatId = $chatRes->json('chats.0.id');
            if ($firstChatId) {
                $this->withHeader('Authorization', 'Bearer '.$chatToken)
                    ->getJson("/api/v1/chats/{$firstChatId}/messages?limit=5")
                    ->assertOk()
                    ->assertJsonPath('chat_id', $firstChatId);

                // chats:write NOT granted -> 403
                $this->withHeader('Authorization', 'Bearer '.$chatToken)
                    ->postJson("/api/v1/chats/{$firstChatId}/messages", ['text' => 'blocked'])
                    ->assertStatus(403);

                // chats:write explicitly granted -> 201
                Auth::forgetGuards();
                $chatRwToken = $this->createAgentToken($realAdmin, [
                    AgentTokenAbilities::CHATS_READ,
                    AgentTokenAbilities::CHATS_WRITE,
                ], 'Admin Chat RW');

                $this->withHeader('Authorization', 'Bearer '.$chatRwToken)
                    ->postJson("/api/v1/chats/{$firstChatId}/messages", ['text' => 'Тест отправки от агента'])
                    ->assertCreated()
                    ->assertJsonPath('message.text', 'Тест отправки от агента');

                Auth::forgetGuards();
            }

            $mcpTools = $this->withHeader('Authorization', 'Bearer '.$chatToken)
                ->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 10, 'method' => 'tools/list'])
                ->assertOk();
            $names = collect($mcpTools->json('result.tools'))->pluck('name')->all();
            $this->assertContains('list_chats', $names);
            $this->assertContains('get_chat_messages', $names);
            $this->assertNotContains('send_chat_message', $names);
        }
    }

    public function test_mcp_jsonrpc_batch_errors_resources_and_prompts(): void
    {
        $admin = $this->createUserWithRole('admin');
        $token = $this->createAgentToken($admin, [AgentTokenAbilities::TASKS_READ], 'MCP Spec');
        $headers = ['Authorization' => 'Bearer '.$token];

        // Malformed JSON -> -32700
        $this->call('POST', '/api/mcp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
        ], '{bad-json')
            ->assertStatus(400)
            ->assertJsonPath('error.code', -32700);

        // Unknown method -> -32601
        $this->withHeaders($headers)
            ->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'nope/method'])
            ->assertOk()
            ->assertJsonPath('error.code', -32601);

        // JSON-RPC batch (ping + notification + resources/read + prompts/get)
        $batch = $this->withHeaders($headers)
            ->postJson('/api/mcp', [
                ['jsonrpc' => '2.0', 'id' => 'a', 'method' => 'ping'],
                ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'],
                ['jsonrpc' => '2.0', 'id' => 'b', 'method' => 'resources/read', 'params' => ['uri' => 'taskmanager://openapi.json']],
                ['jsonrpc' => '2.0', 'id' => 'c', 'method' => 'prompts/get', 'params' => ['name' => 'daily_standup']],
            ])
            ->assertOk();

        $this->assertCount(3, $batch->json());
        $this->assertSame('a', $batch->json('0.id'));
        $this->assertSame('b', $batch->json('1.id'));
        $this->assertStringContainsString('3.1.0', (string) $batch->json('1.result.contents.0.text'));
        $this->assertSame('c', $batch->json('2.id'));

        // DELETE /api/mcp -> 204
        $this->withHeaders($headers)->delete('/api/mcp')->assertStatus(204);
    }

    public function test_admin_can_revoke_users_agent_token_from_user_edit_screen(): void
    {
        $admin = $this->createUserWithRole('admin');
        $employee = $this->createUserWithRole('employee');
        $tok = $employee->createToken('Compromised Agent', [AgentTokenAbilities::TASKS_READ]);

        $this->actingAs($admin)
            ->post("/admin/users/{$employee->id}/edit/revokeAgentToken?token_id={$tok->accessToken->id}")
            ->assertRedirect();

        $this->assertNull($employee->tokens()->whereKey($tok->accessToken->id)->first());
    }

    public function test_profile_token_validation_and_cross_user_revoke_blocked(): void
    {
        $userA = $this->createUserWithRole('employee');
        $userB = $this->createUserWithRole('employee');
        $tokB = $userB->createToken('B Agent', [AgentTokenAbilities::TASKS_READ]);

        // Empty abilities -> does not create token
        $this->actingAs($userA)
            ->post('/admin/ai-agents/createAgentToken', [
                'agent_token' => [
                    'name' => 'Empty Scopes',
                    'expires_days' => '30',
                    'abilities' => ['tasks:read' => '0'],
                ],
            ])
            ->assertRedirect();
        $this->assertNull($userA->tokens()->where('name', 'Empty Scopes')->first());

        // User A cannot revoke User B's token
        $this->actingAs($userA)
            ->post('/admin/ai-agents/revokeAgentToken?token_id='.$tokB->accessToken->id)
            ->assertRedirect();
        $this->assertNotNull($userB->tokens()->whereKey($tokB->accessToken->id)->first());
    }
}
