<?php

declare(strict_types=1);

namespace App\Orchid\Screens\User;

use App\Orchid\Layouts\Role\RolePermissionLayout;
use App\Orchid\Layouts\User\UserEditLayout;
use App\Orchid\Layouts\User\UserPasswordLayout;
use App\Orchid\Layouts\User\UserRoleLayout;
use App\Services\UserAccessGuard;
use App\Support\AgentTokenAbilities;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Laravel\Sanctum\PersonalAccessToken;
use Orchid\Access\Impersonation;
use App\Models\User;
use Orchid\Platform\Models\Role;
use Orchid\Screen\Action;
use Orchid\Screen\Actions\Button;
use Orchid\Screen\Screen;
use Orchid\Screen\TD;
use Orchid\Support\Color;
use Orchid\Support\Facades\Layout;
use Orchid\Support\Facades\Toast;

class UserEditScreen extends Screen
{
    /**
     * @var User
     */
    public $user;

    /**
     * Fetch data to be displayed on the screen.
     *
     * @return array
     */
    public function query(User $user, Request $request, UserAccessGuard $guard): iterable
    {
        if ($user->exists) {
            $user->load(['roles', 'projects']);
            abort_unless($guard->canManageUser($request->user(), $user), 403, 'Недостаточно прав для редактирования этого пользователя');
        }

        $agentTokens = $user->exists
            ? $user->tokens()->orderByDesc('id')->get()->filter(fn (PersonalAccessToken $t) => AgentTokenAbilities::isAgentToken($t))->values()
            : collect();

        return [
            'user'        => $user,
            'permission'  => $user->getStatusPermission(),
            'agentTokens' => $agentTokens,
        ];
    }

    /**
     * The name of the screen displayed in the header.
     */
    public function name(): ?string
    {
        return $this->user->exists ? 'Редактирование пользователя' : 'Новый пользователь';
    }

    public function description(): ?string
    {
        return 'Имя, должность, роли доступа и проекты клиента. Должность не пишите в имени.';
    }

    public function permission(): ?iterable
    {
        return [
            'platform.systems.users',
        ];
    }

    /**
     * The screen's action buttons.
     *
     * @return Action[]
     */
    public function commandBar(): iterable
    {
        $guard = app(UserAccessGuard::class);
        $actor = \request()->user();

        return [
            Button::make(__('Impersonate user'))
                ->icon('bg.box-arrow-in-right')
                ->confirm(__('You can revert to your original state by logging out.'))
                ->method('loginAs')
                ->canSee($this->user->exists && $guard->canImpersonate($actor, $this->user)),

            Button::make(__('project.remove.title'))
                ->icon('bs.trash3')
                ->confirm(__('project.remove.warning'))
                ->method('remove')
                ->canSee($this->user->exists && $guard->canDeleteUser($actor, $this->user)),

            Button::make(__('Save'))
                ->icon('bs.check-circle')
                ->method('save'),
        ];
    }

    /**
     * @return \Orchid\Screen\Layout[]
     */
    public function layout(): iterable
    {
        $layouts = [

            Layout::block(UserEditLayout::class)
                ->title('Профиль')
                ->description('Имя отдельно, должность отдельно — так в списках и комментариях сразу видно, кто это.')
                ->commands(
                    Button::make(__('Save'))
                        ->type(Color::BASIC)
                        ->icon('bs.check-circle')
                        ->canSee($this->user->exists)
                        ->method('save')
                ),

            Layout::block(UserPasswordLayout::class)
                ->title('Пароль')
                ->description('Оставьте пустым, если не нужно менять.')
                ->commands(
                    Button::make(__('Save'))
                        ->type(Color::BASIC)
                        ->icon('bs.check-circle')
                        ->canSee($this->user->exists)
                        ->method('save')
                ),

            Layout::block(UserRoleLayout::class)
                ->title('Роли и проекты')
                ->description('Роль = набор прав. Для клиента / заказчика / контакта сразу укажите проекты в этом блоке.')
                ->commands(
                    Button::make(__('Save'))
                        ->type(Color::BASIC)
                        ->icon('bs.check-circle')
                        ->canSee($this->user->exists)
                        ->method('save')
                ),
        ];

        if (app(UserAccessGuard::class)->canEditDirectPermissions(\request()->user())) {
            $layouts[] = Layout::block(RolePermissionLayout::class)
                ->title('Доп. права')
                ->description('Точечные права поверх ролей — только если нужно исключение.')
                ->commands(
                    Button::make(__('Save'))
                        ->type(Color::BASIC)
                        ->icon('bs.check-circle')
                        ->canSee($this->user->exists)
                        ->method('save')
                );
        }

        if ($this->user->exists) {
            $layouts[] = Layout::block(Layout::table('agentTokens', [
                TD::make('name', 'Название')
                    ->width('180px')
                    ->render(fn (PersonalAccessToken $t) => '<span class="text-nowrap">'.e((string) $t->name).'</span>'),
                TD::make('abilities', 'Scopes')
                    ->render(fn (PersonalAccessToken $t) => collect($t->abilities ?? [])->map(fn ($a) => '<span class="badge bg-light text-dark border me-1">'.e((string) $a).'</span>')->implode(' ')),
                TD::make('last_used_at', 'Использован')
                    ->render(fn (PersonalAccessToken $t) => $t->last_used_at?->format('d.m.Y H:i') ?? '—'),
                TD::make('expires_at', 'Истекает')
                    ->render(fn (PersonalAccessToken $t) => $t->expires_at?->format('d.m.Y') ?? 'Бессрочно'),
                TD::make('actions', '')
                    ->alignRight()
                    ->render(fn (PersonalAccessToken $t) => Button::make('Отозвать')
                        ->novalidate()
                        ->type(Color::DANGER())
                        ->confirm('Отозвать токен «'.$t->name.'»?')
                        ->method('revokeAgentToken', ['token_id' => $t->id])),
            ]))
                ->title('API-токены AI-агентов')
                ->description('Персональные токены пользователя для REST API / MCP. Выпуск доступен самому пользователю в разделе «AI-агенты / MCP».');
        }

        return $layouts;
    }

    /**
     * @return \Illuminate\Http\RedirectResponse
     */
    public function save(User $user, Request $request, UserAccessGuard $guard)
    {
        $actor = $request->user();
        if ($user->exists) {
            abort_unless($guard->canManageUser($actor, $user), 403, 'Недостаточно прав для редактирования этого пользователя');
        }

        $request->validate([
            'user.name' => 'required|string|max:255',
            'user.position' => 'nullable|string|max:100',
            'user.email' => [
                'required',
                Rule::unique(User::class, 'email')->ignore($user),
            ],
        ]);

        $requestedRoles = collect($request->input('user.roles', []))->filter()->values();
        $roleSlugs = \App\Support\RoleCatalog::resolveSlugs($requestedRoles);

        foreach ($roleSlugs as $slug) {
            abort_unless($guard->canAssignRoleSlug($actor, $slug), 403, 'Нет прав назначать выбранную роль');
        }

        $isClientLike = collect($roleSlugs)->contains(fn ($slug) => \App\Support\RoleCatalog::isClientRole($slug));

        if ($isClientLike) {
            $request->validate([
                'user.projects' => 'required|array|min:1',
            ], [
                'user.projects.required' => 'Для клиента / заказчика / контакта выберите хотя бы один проект',
                'user.projects.min' => 'Для клиента / заказчика / контакта выберите хотя бы один проект',
            ]);
        }

        $user->when($request->filled('user.password'), function (Builder $builder) use ($request) {
            $builder->getModel()->password = Hash::make($request->input('user.password'));
        });

        $user->fill($request->collect('user')->except(['password', 'permissions', 'roles', 'projects'])->toArray());

        if ($guard->canEditDirectPermissions($actor)) {
            $permissions = collect($request->get('permissions'))
                ->map(fn ($value, $key) => [base64_decode($key) => $value])
                ->collapse()
                ->toArray();

            $user->forceFill(['permissions' => $permissions]);
        }

        $user->save();

        $user->replaceRoles($request->input('user.roles'));

        if ($isClientLike) {
            $user->projects()->sync($request->input('user.projects', []));
        } else {
            $user->projects()->detach();
        }

        Toast::info('Пользователь сохранён');

        return redirect()->route('platform.systems.users');
    }

    /**
     * @throws \Exception
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function remove(User $user, Request $request, UserAccessGuard $guard)
    {
        abort_unless($guard->canDeleteUser($request->user(), $user), 403, 'Недостаточно прав для удаления этого пользователя');

        $user->delete();

        Toast::info(__('User was removed'));

        return redirect()->route('platform.systems.users');
    }

    /**
     * @return \Illuminate\Http\RedirectResponse
     */
    public function loginAs(User $user, Request $request, UserAccessGuard $guard)
    {
        abort_unless($guard->canImpersonate($request->user(), $user), 403, 'Недостаточно прав для входа под этим пользователем');

        Impersonation::loginAs($user);

        Toast::info(__('You are now impersonating this user'));

        return redirect()->route(config('platform.index'));
    }

    public function revokeAgentToken(User $user, Request $request, UserAccessGuard $guard)
    {
        abort_unless($guard->canManageUser($request->user(), $user), 403, 'Недостаточно прав');

        $tokenId = (int) $request->input('token_id', 0);
        $token = $user->tokens()->whereKey($tokenId)->first();
        if ($token instanceof PersonalAccessToken && AgentTokenAbilities::isAgentToken($token)) {
            $name = (string) $token->name;
            $token->delete();
            Toast::info("Токен «{$name}» отозван.");
        } else {
            Toast::warning('Токен не найден.');
        }

        return back();
    }
}
