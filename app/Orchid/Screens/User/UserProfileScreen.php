<?php

declare(strict_types=1);

namespace App\Orchid\Screens\User;

use App\Orchid\Layouts\User\ProfilePasswordLayout;
use App\Orchid\Layouts\User\UserEditLayout;
use App\Support\AgentTokenAbilities;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Laravel\Sanctum\PersonalAccessToken;
use Orchid\Access\Impersonation;
use App\Models\User;
use Orchid\Screen\Action;
use Orchid\Screen\Actions\Button;
use Orchid\Screen\Actions\ModalToggle;
use Orchid\Screen\Fields\CheckBox;
use Orchid\Screen\Fields\Input;
use Orchid\Screen\Fields\Select;
use Orchid\Screen\Fields\TextArea;
use Orchid\Screen\Layouts\Modal;
use Orchid\Screen\Screen;
use Orchid\Support\Color;
use Orchid\Support\Facades\Layout;
use Orchid\Support\Facades\Toast;

class UserProfileScreen extends Screen
{
    /**
     * Fetch data to be displayed on the screen.
     *
     *
     * @return array
     */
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

        return [
            'user' => $user,
            'agentTokens' => $tokens,
            'availableAbilities' => AgentTokenAbilities::availableFor($user),
            'newAgentToken' => $request->session()->get('new_agent_token'),
            'mcpUrl' => url('/api/mcp'),
            'apiUrl' => url('/api/v1'),
            'openApiUrl' => url('/api/v1/openapi.json'),
        ];
    }

    /**
     * The name of the screen displayed in the header.
     */
    public function name(): ?string
    {
        return __('project.account.my_account');
    }

    /**
     * Display header description.
     */
    public function description(): ?string
    {
        return 'Обновите имя, аватар, email и пароль';
    }

    /**
     * The screen's action buttons.
     *
     * @return Action[]
     */
    public function commandBar(): iterable
    {
        $user = auth()->user();
        $canIssueAgentToken = $user instanceof User && AgentTokenAbilities::availableFor($user) !== [];

        return [
            ModalToggle::make('Выпустить AI-токен')
                ->modal('createAgentTokenModal')
                ->modalTitle('Новый API-токен для AI-агента / MCP')
                ->method('createAgentToken')
                ->icon('bs.key')
                ->type(Color::PRIMARY())
                ->canSee($canIssueAgentToken),

            Button::make('Вернуться в свой аккаунт')
                ->novalidate()
                ->canSee(Impersonation::isSwitch())
                ->icon('bs.people')
                ->route('platform.switch.logout'),

            Button::make('Выход')
                ->novalidate()
                ->icon('bs.box-arrow-left')
                ->route('platform.logout'),
        ];
    }

    /**
     * @return \Orchid\Screen\Layout[]
     */
    public function layout(): iterable
    {
        return [
            Layout::block(UserEditLayout::class)
                ->title(__('Profile Information'))
                ->description(__("Update your account's profile information and email address."))
                ->commands(
                    Button::make(__('Save'))
                        ->type(Color::BASIC())
                        ->icon('bs.check-circle')
                        ->method('save')
                ),

            Layout::block(ProfilePasswordLayout::class)
                ->title(__('Update Password'))
                ->description(__('Ensure your account is using a long, random password to stay secure.'))
                ->commands(
                    Button::make(__('Update password'))
                        ->type(Color::BASIC())
                        ->icon('bs.check-circle')
                        ->method('changePassword')
                ),

            Layout::block(Layout::rows([
                TextArea::make('telegram_status')
                    ->title('Статус привязки')
                    ->value(function () {
                        $user = auth()->user();
                        return $user->telegram_id 
                            ? "✅ Аккаунт Telegram привязан (ID: {$user->telegram_id})"
                            : "❌ Аккаунт Telegram не привязан";
                    })
                    ->readonly()
                    ->style('color: ' . (auth()->user()->telegram_id ? 'green' : 'red')),
            ]))
                ->title('Привязка Telegram')
                ->description('Привяжите свой аккаунт Telegram для получения уведомлений')
                ->commands(
                    Button::make(__('Привязать Telegram'))
                        ->type(Color::SUCCESS())
                        ->icon('bs.paperclip')
                        ->method('bindTelegram')
                        ->canSee(!auth()->user()->telegram_id)
                ),

            Layout::view('orchid.profile.api-tokens'),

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
        $baseFields = [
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

            if ($checkBoxes !== []) {
                $left = [];
                $right = [];
                foreach ($checkBoxes as $i => $field) {
                    if ($i % 2 === 0) {
                        $left[] = $field;
                    } else {
                        $right[] = $field;
                    }
                }

                $baseFields[] = Layout::columns([
                    Layout::rows($left),
                    Layout::rows($right),
                ]);
            }
        }

        return $baseFields;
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

        return redirect()->route('platform.profile');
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

        return redirect()->route('platform.profile');
    }

    public function bindTelegram(Request $request)
    {
        $user = $request->user();
        
        if ($user->telegram_id === null) {
            $user->telegram_verification_code = bin2hex(random_bytes(6));
            $user->save();

            $botRedirectUrl = "https://t.me/crewdev_task_manage_bot?start={$user->telegram_verification_code}";

            $request->session()->flash('telegram_redirect_url', $botRedirectUrl);

            return redirect()->route('platform.telegram.connect');
        }

        return back();
    }

    public function save(Request $request): void
    {
        $request->validate([
            'user.name' => 'required|string|max:255',
            'user.avatar_path' => 'nullable|string|max:500',
            'user.email' => [
                'required',
                Rule::unique(User::class, 'email')->ignore($request->user()),
            ],
        ]);

        $data = $request->input('user', []);
        unset($data['position']);

        $request->user()
            ->fill($data)
            ->save();

        Toast::info('Профиль обновлён');
    }

    public function changePassword(Request $request): void
    {
        $guard = config('platform.guard', 'web');
        $request->validate([
            'old_password' => 'required|current_password:'.$guard,
            'password'     => 'required|confirmed|different:old_password',
        ]);

        tap($request->user(), function ($user) use ($request) {
            $user->password = Hash::make($request->get('password'));
        })->save();

        Toast::info(__('Password changed.'));
    }
}
