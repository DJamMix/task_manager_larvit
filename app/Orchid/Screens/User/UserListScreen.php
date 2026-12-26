<?php

declare(strict_types=1);

namespace App\Orchid\Screens\User;

use App\Orchid\Layouts\User\UserEditLayout;
use App\Orchid\Layouts\User\UserFiltersLayout;
use App\Orchid\Layouts\User\UserListLayout;
use App\Services\UserAccessGuard;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Models\User;
use Orchid\Screen\Actions\Link;
use Orchid\Screen\Screen;
use Orchid\Support\Facades\Layout;
use Orchid\Support\Facades\Toast;

class UserListScreen extends Screen
{
    /**
     * Fetch data to be displayed on the screen.
     *
     * @return array
     */
    public function query(): iterable
    {
        return [
            'users' => User::with('roles')
                ->filters(UserFiltersLayout::class)
                ->defaultSort('id', 'desc')
                ->paginate(),
        ];
    }

    /**
     * The name of the screen displayed in the header.
     */
    public function name(): ?string
    {
        return 'Управление пользователями';
    }

    /**
     * Display header description.
     */
    public function description(): ?string
    {
        return 'Имя и должность отдельно. Роль = доступ (admin/pm/employee/client).';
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
     * @return \Orchid\Screen\Action[]
     */
    public function commandBar(): iterable
    {
        return [
            Link::make(__('project.add'))
                ->icon('bs.plus-circle')
                ->route('platform.systems.users.create'),
        ];
    }

    /**
     * The screen's layout elements.
     *
     * @return string[]|\Orchid\Screen\Layout[]
     */
    public function layout(): iterable
    {
        return [
            UserFiltersLayout::class,
            UserListLayout::class,

            Layout::modal('editUserModal', UserEditLayout::class)
                ->deferred('loadUserOnOpenModal'),
        ];
    }

    /**
     * Loads user data when opening the modal window.
     *
     * @return array
     */
    public function loadUserOnOpenModal(User $user): iterable
    {
        return [
            'user' => $user,
        ];
    }

    public function saveUser(Request $request, User $user, UserAccessGuard $guard): void
    {
        abort_unless($guard->canManageUser($request->user(), $user), 403, 'Недостаточно прав для редактирования этого пользователя');

        $request->validate([
            'user.name' => 'required|string|max:255',
            'user.position' => 'nullable|string|max:100',
            'user.email' => [
                'required',
                Rule::unique(User::class, 'email')->ignore($user),
            ],
        ]);

        $user->fill($request->collect('user')->only(['name', 'position', 'email', 'avatar_path'])->toArray())->save();

        Toast::info('Пользователь сохранён');
    }

    public function remove(Request $request, UserAccessGuard $guard): void
    {
        $target = User::findOrFail($request->get('id'));
        abort_unless($guard->canDeleteUser($request->user(), $target), 403, 'Недостаточно прав для удаления этого пользователя');

        $target->delete();

        Toast::info(__('User was removed'));
    }
}
