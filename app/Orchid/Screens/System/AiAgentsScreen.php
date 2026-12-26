<?php

declare(strict_types=1);

namespace App\Orchid\Screens\System;

use App\Models\User;
use App\Support\AgentTokenAbilities;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Orchid\Screen\Action;
use Orchid\Screen\Actions\ModalToggle;
use Orchid\Screen\Fields\CheckBox;
use Orchid\Screen\Fields\Input;
use Orchid\Screen\Fields\Select;
use Orchid\Screen\Layouts\Modal;
use Orchid\Screen\Screen;
use Orchid\Support\Color;
use Orchid\Support\Facades\Layout;
use Orchid\Support\Facades\Toast;

class AiAgentsScreen extends Screen
{
    public function query(Request $request): iterable
    {
        /** @var User $user */
        $user = $request->user();
        $user->loadMissing('roles');

        $tokens = $user->tokens()
            ->orderByDesc('id')
            ->get()
            ->filter(fn (PersonalAccessToken $t) => AgentTokenAbilities::isAgentToken($t))
            ->map(fn (PersonalAccessToken $t) => [
                'id' => (int) $t->id,
                'name' => (string) $t->name,
                'abilities' => is_array($t->abilities) ? $t->abilities : [],
                'last_used_at' => $t->last_used_at ? $t->last_used_at->format('d.m.Y H:i') : 'Ещё не использовался',
                'expires_at' => $t->expires_at ? $t->expires_at->format('d.m.Y') : 'Бессрочно',
                'expired' => (bool) ($t->expires_at && $t->expires_at->isPast()),
                'created_at' => $t->created_at?->format('d.m.Y H:i') ?? '',
            ])
            ->values()
            ->all();

        $availableAbilities = AgentTokenAbilities::availableFor($user);

        return [
            'user' => $user,
            'agentTokens' => $tokens,
            'availableAbilities' => $availableAbilities,
            'newAgentToken' => $request->session()->get('new_agent_token'),
            'mcpUrl' => url('/api/mcp'),
            'apiUrl' => url('/api/v1'),
            'openApiUrl' => url('/api/v1/openapi.json'),
            'toolGroups' => $this->toolGroupsFor(array_keys($availableAbilities)),
        ];
    }

    public function name(): ?string
    {
        return 'AI-агенты и MCP';
    }

    public function description(): ?string
    {
        return 'Персональные токены для подключения Claude Code, Cursor, Antigravity и других агентов к вашим задачам.';
    }

    public function commandBar(): iterable
    {
        $user = auth()->user();
        $canIssue = $user instanceof User && AgentTokenAbilities::availableFor($user) !== [];

        return [
            ModalToggle::make('Выпустить токен')
                ->modal('createAgentTokenModal')
                ->modalTitle('Новый API-токен для AI-агента / MCP')
                ->method('createAgentToken')
                ->icon('bs.key')
                ->type(Color::PRIMARY())
                ->canSee($canIssue),
        ];
    }

    /**
     * @return \Orchid\Screen\Layout[]
     */
    public function layout(): iterable
    {
        return [
            Layout::view('orchid.ai-agents.index'),

            Layout::modal('createAgentTokenModal', $this->agentTokenModalLayouts())
                ->title('Новый API-токен для AI-агента / MCP')
                ->size(Modal::SIZE_LG)
                ->method('createAgentToken')
                ->applyButton('Выпустить токен')
                ->closeButton('Отмена'),
        ];
    }

    /**
     * @return list<\Orchid\Screen\Layout>
     */
    private function agentTokenModalLayouts(): array
    {
        $layouts = [
            Layout::columns([
                Layout::rows([
                    Input::make('agent_token.name')
                        ->title('Название токена')
                        ->placeholder('Например: Claude Code, Cursor, Antigravity'),
                ]),
                Layout::rows([
                    Select::make('agent_token.expires_days')
                        ->title('Срок действия')
                        ->options([
                            '30' => '30 дней',
                            '90' => '90 дней (рекомендуется)',
                            '365' => '1 год',
                            '0' => 'Бессрочно',
                        ])
                        ->value('90'),
                ]),
            ]),
        ];

        $user = auth()->user();
        if ($user instanceof User) {
            $checkBoxes = [];
            foreach (AgentTokenAbilities::availableFor($user) as $ability => $meta) {
                $checkBoxes[] = CheckBox::make('agent_token.abilities.'.$ability)
                    ->placeholder($meta['label']." ({$ability})")
                    ->help($meta['description'])
                    ->value($meta['default'])
                    ->sendTrueOrFalse();
            }

            if (count($checkBoxes) === 1) {
                $layouts[] = Layout::rows($checkBoxes);
            } elseif ($checkBoxes !== []) {
                $left = [];
                $right = [];
                foreach ($checkBoxes as $i => $field) {
                    if ($i % 2 === 0) {
                        $left[] = $field;
                    } else {
                        $right[] = $field;
                    }
                }
                $layouts[] = Layout::columns([
                    Layout::rows($left),
                    Layout::rows($right),
                ]);
            }
        }

        return $layouts;
    }

    public function createAgentToken(Request $request)
    {
        /** @var User $user */
        $user = $request->user();
        $user->loadMissing('roles');

        $data = $request->validate([
            'agent_token.name' => ['required', 'string', 'min:2', 'max:100'],
            'agent_token.expires_days' => ['nullable', 'integer', 'in:0,30,90,365'],
            'agent_token.abilities' => ['nullable', 'array'],
        ], [
            'agent_token.name.required' => 'Укажите название токена (например, Claude Code).',
        ]);

        $requested = [];
        foreach ((array) ($data['agent_token']['abilities'] ?? []) as $ability => $enabled) {
            if (filter_var($enabled, FILTER_VALIDATE_BOOL)) {
                $requested[] = (string) $ability;
            }
        }

        $abilities = AgentTokenAbilities::sanitizeFor($user, $requested);
        if ($abilities === []) {
            Toast::warning('Выберите хотя бы одно разрешение (scope).');

            return back();
        }

        $days = (int) ($data['agent_token']['expires_days'] ?? 90);
        $expiresAt = $days > 0 ? now()->addDays($days) : null;
        $name = trim((string) $data['agent_token']['name']);

        $newToken = $user->createToken($name, $abilities, $expiresAt);

        $request->session()->flash('new_agent_token', [
            'name' => $name,
            'plain' => $newToken->plainTextToken,
            'abilities' => $abilities,
            'expires_at' => $expiresAt?->format('d.m.Y'),
        ]);

        Toast::success("Токен «{$name}» создан. Скопируйте его ниже — он показывается один раз.");

        return redirect()->route('platform.systems.ai_agents');
    }

    public function revokeAgentToken(Request $request)
    {
        /** @var User $user */
        $user = $request->user();
        $tokenId = (int) $request->input('token_id', 0);

        $token = $user->tokens()->whereKey($tokenId)->first();
        if (! $token instanceof PersonalAccessToken || ! AgentTokenAbilities::isAgentToken($token)) {
            Toast::warning('Токен не найден.');

            return back();
        }

        $name = (string) $token->name;
        $token->delete();

        Toast::info("Токен «{$name}» отозван.");

        return redirect()->route('platform.systems.ai_agents');
    }

    /**
     * @param  list<string>  $scopes
     * @return list<array{title: string, tools: list<array{name: string, scope: string, desc: string}>}>
     */
    private function toolGroupsFor(array $scopes): array
    {
        $catalog = [
            [
                'title' => 'Контекст и сводка',
                'tools' => [
                    ['name' => 'get_context', 'scope' => AgentTokenAbilities::TASKS_READ, 'desc' => 'Права, проекты, категории, очереди, статусы, приоритеты, доски и спринты за 1 запрос'],
                    ['name' => 'get_my_summary', 'scope' => AgentTokenAbilities::TASKS_READ, 'desc' => 'Входящие, в работе, просроченные, часы за сегодня/неделю/месяц'],
                ],
            ],
            [
                'title' => 'Задачи',
                'tools' => [
                    ['name' => 'list_tasks', 'scope' => AgentTokenAbilities::TASKS_READ, 'desc' => 'Поиск и фильтрация с компактной проекцией fields'],
                    ['name' => 'get_task', 'scope' => AgentTokenAbilities::TASKS_READ, 'desc' => 'Карточка по ID или ключу (PHP-42), комментарии, история, связи, время'],
                    ['name' => 'create_task', 'scope' => AgentTokenAbilities::TASKS_CREATE, 'desc' => 'Создание задачи с автовыдачей номера в очереди'],
                    ['name' => 'update_task', 'scope' => AgentTokenAbilities::TASKS_UPDATE, 'desc' => 'Обновление полей, оценки, исполнителя и статуса'],
                    ['name' => 'batch_update_status', 'scope' => AgentTokenAbilities::TASKS_UPDATE, 'desc' => 'Массовый перевод нескольких задач в один статус'],
                    ['name' => 'add_comment', 'scope' => AgentTokenAbilities::COMMENTS_WRITE, 'desc' => 'Комментарий или ответ в задачу'],
                    ['name' => 'link_tasks', 'scope' => AgentTokenAbilities::TASKS_UPDATE, 'desc' => 'Связи: relates, blocks, blocked_by, parent, subtask'],
                ],
            ],
            [
                'title' => 'Время, доски и спринты',
                'tools' => [
                    ['name' => 'log_time', 'scope' => AgentTokenAbilities::TIME_WRITE, 'desc' => 'Списание часов (0.25–24 ч) с описанием работы'],
                    ['name' => 'get_board', 'scope' => AgentTokenAbilities::TASKS_READ, 'desc' => 'Kanban-доска по колонкам/статусам'],
                    ['name' => 'move_task_on_board', 'scope' => AgentTokenAbilities::BOARDS_WRITE, 'desc' => 'Перемещение задачи в другую колонку или на другую доску'],
                    ['name' => 'list_sprints', 'scope' => AgentTokenAbilities::TASKS_READ, 'desc' => 'Список спринтов с числом задач'],
                    ['name' => 'assign_task_to_sprint', 'scope' => AgentTokenAbilities::BOARDS_WRITE, 'desc' => 'Добавление задачи в спринт или снятие со спринта'],
                ],
            ],
            [
                'title' => 'Мессенджер (по умолчанию выключен)',
                'tools' => [
                    ['name' => 'list_chats', 'scope' => AgentTokenAbilities::CHATS_READ, 'desc' => 'Список чатов и непрочитанных'],
                    ['name' => 'get_chat_messages', 'scope' => AgentTokenAbilities::CHATS_READ, 'desc' => 'Последние сообщения из чата'],
                    ['name' => 'send_chat_message', 'scope' => AgentTokenAbilities::CHATS_WRITE, 'desc' => 'Отправка сообщения от вашего имени'],
                ],
            ],
        ];

        $result = [];
        foreach ($catalog as $group) {
            $tools = array_values(array_filter(
                $group['tools'],
                fn (array $t) => in_array($t['scope'], $scopes, true)
            ));
            if ($tools !== []) {
                $result[] = ['title' => $group['title'], 'tools' => $tools];
            }
        }

        return $result;
    }
}
