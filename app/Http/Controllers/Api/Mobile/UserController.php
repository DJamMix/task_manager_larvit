<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\User;
use App\Services\Mobile\MobileChatPresenter;
use App\Services\UserAccessGuard;
use App\Support\RoleCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Orchid\Platform\Models\Role;

class UserController extends Controller
{
    public function index(Request $request, MobileChatPresenter $presenter): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        if (!$actor->hasAccess('platform.systems.users')) {
            abort(403, 'Нет доступа к управлению пользователями');
        }

        $q = trim((string) $request->query('q', ''));
        $users = User::query()
            ->with(['roles', 'projects'])
            ->where(fn ($query) => $query->where('is_bot', false)->orWhereNull('is_bot'))
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('name', 'like', "%{$q}%")
                        ->orWhere('email', 'like', "%{$q}%")
                        ->orWhere('position', 'like', "%{$q}%");
                });
            })
            ->orderBy('name')
            ->limit(150)
            ->get()
            ->map(function (User $u) use ($presenter) {
                $brief = $presenter->userBrief($u);
                $brief['position'] = (string) ($u->position ?? '');
                $brief['role_names'] = $u->roles->pluck('name')->values()->all();
                $brief['projects'] = $u->projects->pluck('name')->values()->all();
                return $brief;
            })
            ->values();

        return response()->json(['users' => $users]);
    }

    public function meta(Request $request, UserAccessGuard $guard): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        if (!$actor->hasAccess('platform.systems.users')) {
            abort(403);
        }

        $roles = collect(RoleCatalog::definitions())
            ->filter(fn ($def, $slug) => $guard->canAssignRoleSlug($actor, $slug))
            ->map(fn ($def, $slug) => [
                'slug' => $slug,
                'name' => $def['name'],
                'description' => $def['description'],
            ])->values();

        $projects = Project::query()->orderBy('name')->get(['id', 'name']);

        return response()->json([
            'roles' => $roles,
            'projects' => $projects,
            'positions' => array_keys(RoleCatalog::positionOptions()),
        ]);
    }

    public function store(Request $request, MobileChatPresenter $presenter, UserAccessGuard $guard): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        if (!$actor->hasAccess('platform.systems.users')) {
            abort(403, 'Нет права создавать пользователей');
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6'],
            'role_slug' => ['required', 'string'],
            'position' => ['nullable', 'string', 'max:100'],
            'project_ids' => ['nullable', 'array'],
            'project_ids.*' => ['integer', 'exists:projects,id'],
        ]);

        $defs = RoleCatalog::definitions();
        $slug = $data['role_slug'];
        if (!isset($defs[$slug])) {
            return response()->json(['message' => 'Неизвестная роль'], 422);
        }
        if (!$guard->canAssignRoleSlug($actor, $slug)) {
            abort(403, 'Нет права назначать эту роль');
        }

        $perms = [];
        foreach ($defs[$slug]['permissions'] as $perm) {
            $perms[$perm] = true;
        }

        /** @var Role $role */
        $role = Role::query()->firstOrCreate(
            ['slug' => $slug],
            ['name' => $defs[$slug]['name'], 'permissions' => $perms]
        );

        $user = User::query()->create([
            'name' => trim($data['name']),
            'email' => mb_strtolower(trim($data['email'])),
            'password' => Hash::make($data['password']),
            'position' => $data['position'] ?? null,
        ]);

        $user->roles()->sync([$role->id]);

        if (!empty($data['project_ids'])) {
            $user->projects()->sync($data['project_ids']);
        }

        return response()->json([
            'user' => $presenter->userBrief($user->load('roles')),
        ], 201);
    }

    public function impersonate(Request $request, User $user, MobileChatPresenter $presenter, UserAccessGuard $guard): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        if (!$guard->canImpersonate($actor, $user)) {
            abort(403, 'Нет права входить под этим пользователем');
        }

        $user->load('roles');
        $token = $user->createToken('impersonated-by-' . $actor->id)->plainTextToken;

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => $presenter->userBrief($user),
        ]);
    }
}
