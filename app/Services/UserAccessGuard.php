<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Orchid\Platform\Models\Role;

class UserAccessGuard
{
    private const PRIVILEGED_PERMISSIONS = [
        'platform.systems.roles',
        'platform.systems.bots',
    ];

    public function isSuperAdmin(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        if ($user->hasAccess('platform.systems.roles')) {
            return true;
        }

        return $user->relationLoaded('roles')
            ? $user->roles->contains('slug', 'admin')
            : $user->roles()->where('slug', 'admin')->exists();
    }

    public function isPrivilegedUser(User $user): bool
    {
        if ($this->isSuperAdmin($user)) {
            return true;
        }

        foreach (self::PRIVILEGED_PERMISSIONS as $perm) {
            if ($user->hasAccess($perm)) {
                return true;
            }
        }

        return false;
    }

    public function isPrivilegedRole(Role $role): bool
    {
        if ($role->slug === 'admin') {
            return true;
        }

        $perms = (array) ($role->permissions ?? []);
        foreach (self::PRIVILEGED_PERMISSIONS as $perm) {
            if (!empty($perms[$perm])) {
                return true;
            }
        }

        return false;
    }

    public function canManageUser(?User $actor, User $target): bool
    {
        if (!$actor || !$actor->hasAccess('platform.systems.users')) {
            return false;
        }

        if ($target->is_bot) {
            return false;
        }

        if ($this->isPrivilegedUser($target) && !$this->isSuperAdmin($actor)) {
            return false;
        }

        return true;
    }

    public function canEditDirectPermissions(?User $actor): bool
    {
        return $this->isSuperAdmin($actor);
    }

    public function canAssignRole(?User $actor, Role $role): bool
    {
        if (!$actor || !$actor->hasAccess('platform.systems.users')) {
            return false;
        }

        if ($this->isSuperAdmin($actor)) {
            return true;
        }

        return !$this->isPrivilegedRole($role);
    }

    public function canAssignRoleSlug(?User $actor, string $slug): bool
    {
        if (!$actor || !$actor->hasAccess('platform.systems.users')) {
            return false;
        }

        if ($this->isSuperAdmin($actor)) {
            return true;
        }

        if ($slug === 'admin') {
            return false;
        }

        $role = Role::query()->where('slug', $slug)->first();

        return !$role || !$this->isPrivilegedRole($role);
    }

    public function canImpersonate(?User $actor, User $target): bool
    {
        if (!$actor || !$target->exists) {
            return false;
        }

        if ((int) $actor->id === (int) $target->id) {
            return false;
        }

        return $this->canManageUser($actor, $target);
    }

    public function canDeleteUser(?User $actor, User $target): bool
    {
        if (!$actor || !$target->exists) {
            return false;
        }

        if ((int) $actor->id === (int) $target->id) {
            return false;
        }

        return $this->canManageUser($actor, $target);
    }
}
