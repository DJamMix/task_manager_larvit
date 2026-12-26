<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\UserInvite;
use App\Support\RoleCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;
use Orchid\Platform\Models\Role;

class InviteController extends Controller
{
    public function show(string $token): View
    {
        $invite = UserInvite::query()->where('token', $token)->first();

        if (!$invite || !$invite->isValid()) {
            return view('invites.register', [
                'valid' => false,
                'reason' => !$invite
                    ? 'Пригласительная ссылка не найдена.'
                    : ($invite->isUsed()
                        ? 'Эта ссылка уже была использована.'
                        : 'Срок действия пригласительной ссылки (30 минут) истёк.'),
                'token' => $token,
                'expiresAt' => null,
                'done' => false,
            ]);
        }

        return view('invites.register', [
            'valid' => true,
            'reason' => null,
            'token' => $token,
            'expiresAt' => $invite->expires_at,
            'done' => false,
        ]);
    }

    public function register(Request $request, string $token): View
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ], [
            'name.required' => 'Укажите ваше имя',
            'email.required' => 'Укажите email',
            'email.unique' => 'Пользователь с таким email уже зарегистрирован',
            'password.min' => 'Пароль должен быть не короче 6 символов',
            'password.confirmed' => 'Пароли не совпадают',
        ]);

        $user = DB::transaction(function () use ($token, $data) {
            /** @var UserInvite|null $invite */
            $invite = UserInvite::query()
                ->where('token', $token)
                ->lockForUpdate()
                ->first();

            if (!$invite || !$invite->isValid()) {
                return null;
            }

            $def = RoleCatalog::definitions()[RoleCatalog::GUEST_CHAT_SLUG];
            $permissions = [];
            foreach ($def['permissions'] as $perm) {
                $permissions[$perm] = true;
            }

            /** @var Role $role */
            $role = Role::query()->firstOrCreate(
                ['slug' => RoleCatalog::GUEST_CHAT_SLUG],
                ['name' => $def['name'], 'permissions' => $permissions]
            );

            if (empty($role->permissions['platform.index'])) {
                $role->permissions = array_merge((array) ($role->permissions ?? []), $permissions);
                $role->save();
            }

            $user = User::query()->create([
                'name' => trim($data['name']),
                'email' => mb_strtolower(trim($data['email'])),
                'password' => Hash::make($data['password']),
            ]);

            $user->roles()->syncWithoutDetaching([$role->id]);

            $invite->update([
                'used_at' => now(),
                'used_by' => $user->id,
            ]);

            return $user;
        });

        if (!$user) {
            return view('invites.register', [
                'valid' => false,
                'reason' => 'Ссылка недействительна, уже использована или истекла.',
                'token' => $token,
                'expiresAt' => null,
                'done' => false,
            ]);
        }

        Auth::login($user);

        return view('invites.register', [
            'valid' => true,
            'reason' => null,
            'token' => $token,
            'expiresAt' => null,
            'done' => true,
            'user' => $user,
        ]);
    }
}
