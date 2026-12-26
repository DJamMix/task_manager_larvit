<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

final class AgentTokenAbilities
{
    public const TASKS_READ = 'tasks:read';

    public const TASKS_CREATE = 'tasks:create';

    public const TASKS_UPDATE = 'tasks:update';

    public const COMMENTS_WRITE = 'comments:write';

    public const TIME_WRITE = 'time:write';

    public const BOARDS_WRITE = 'boards:write';

    public const CHATS_READ = 'chats:read';

    public const CHATS_WRITE = 'chats:write';

    /**
     * Все поддерживаемые scopes для AI-агентов / MCP.
     *
     * @return array<string, array{label: string, description: string, default: bool, group: string}>
     */
    public static function definitions(): array
    {
        return [
            self::TASKS_READ => [
                'label' => 'Чтение задач и контекста',
                'description' => 'Просмотр доступных задач, проектов, категорий, очередей, комментариев, истории, досок, спринтов и сводки дня.',
                'default' => true,
                'group' => 'Задачи',
            ],
            self::TASKS_CREATE => [
                'label' => 'Создание задач',
                'description' => 'Админ/PM — в любых проектах и на любого исполнителя; сотрудник — в своих проектах и на себя.',
                'default' => true,
                'group' => 'Задачи',
            ],
            self::TASKS_UPDATE => [
                'label' => 'Обновление задач и статусов',
                'description' => 'Смена статуса («взять в работу», stage, prod и т.д.), связей и полей задач в рамках прав пользователя.',
                'default' => true,
                'group' => 'Задачи',
            ],
            self::COMMENTS_WRITE => [
                'label' => 'Комментарии',
                'description' => 'Добавление комментариев и ответов в доступные задачи.',
                'default' => true,
                'group' => 'Задачи',
            ],
            self::TIME_WRITE => [
                'label' => 'Учёт времени',
                'description' => 'Списание часов на задачах, где разрешён трекинг времени.',
                'default' => true,
                'group' => 'Задачи',
            ],
            self::BOARDS_WRITE => [
                'label' => 'Доски и спринты',
                'description' => 'Перемещение задач по колонкам Kanban-доски и назначение задач в спринты.',
                'default' => true,
                'group' => 'Трекер',
            ],
            self::CHATS_READ => [
                'label' => 'Чтение чатов',
                'description' => 'Список чатов пользователя и чтение сообщений. По умолчанию выключено.',
                'default' => false,
                'group' => 'Мессенджер',
            ],
            self::CHATS_WRITE => [
                'label' => 'Отправка сообщений в чаты',
                'description' => 'Отправка сообщений от имени пользователя в чаты, где он состоит. По умолчанию выключено.',
                'default' => false,
                'group' => 'Мессенджер',
            ],
        ];
    }

    /**
     * Scopes, которые пользователь вообще имеет право выдать себе по своим Orchid-правам.
     *
     * @return array<string, array{label: string, description: string, default: bool, group: string}>
     */
    public static function availableFor(User $user): array
    {
        $available = [];

        foreach (self::definitions() as $ability => $meta) {
            if (self::userCanUse($user, $ability)) {
                $available[$ability] = $meta;
            }
        }

        return $available;
    }

    /**
     * Проверяет, позволяют ли текущие Orchid-права пользователя выполнять операции для этого scope.
     */
    public static function userCanUse(User $user, string $ability): bool
    {
        if ($user->isBot() || $user->isGuestChat()) {
            return in_array($ability, [self::CHATS_READ, self::CHATS_WRITE], true)
                && $user->hasAccess('platform.systems.chats');
        }

        $hasAnyTaskRead = $user->hasAccess('platform.systems.tasks')
            || $user->hasAccess('platform.systems.my_tasks')
            || $user->hasAccess('platform.systems.contact.tasks')
            || $user->hasAccess('platform.systems.client.project.tasks.view')
            || $user->hasAccess('platform.systems.client.project.tasks');

        $hasTaskManageOrSelf = $user->hasAccess('platform.systems.tasks')
            || $user->hasAccess('platform.systems.my_tasks');

        return match ($ability) {
            self::TASKS_READ => $hasAnyTaskRead,
            self::TASKS_CREATE => $hasTaskManageOrSelf,
            self::TASKS_UPDATE => $hasTaskManageOrSelf,
            self::COMMENTS_WRITE => $hasAnyTaskRead,
            self::TIME_WRITE => $hasTaskManageOrSelf,
            self::BOARDS_WRITE => $hasTaskManageOrSelf,
            self::CHATS_READ, self::CHATS_WRITE => $user->hasAccess('platform.systems.chats'),
            default => false,
        };
    }

    /**
     * Пересечение: abilities токена ∩ текущие права пользователя.
     * Токены с wildcard ["*"] (мобильное приложение) НЕ считаются агентскими токенами и получают пустой набор.
     *
     * @return list<string>
     */
    public static function effectiveFor(User $user): array
    {
        $token = $user->currentAccessToken();

        if (! $token instanceof PersonalAccessToken) {
            return [];
        }

        $rawAbilities = is_array($token->abilities) ? $token->abilities : [];
        if ($rawAbilities === [] || in_array('*', $rawAbilities, true)) {
            return [];
        }

        $known = array_keys(self::definitions());
        $result = [];

        foreach ($rawAbilities as $ability) {
            if (! is_string($ability) || ! in_array($ability, $known, true)) {
                continue;
            }
            if (self::userCanUse($user, $ability)) {
                $result[] = $ability;
            }
        }

        return array_values(array_unique($result));
    }

    public static function allows(User $user, string $ability): bool
    {
        return in_array($ability, self::effectiveFor($user), true);
    }

    /**
     * Отфильтровать запрошенные пользователем scopes (оставить только разрешённые ему).
     *
     * @param  list<string>  $requested
     * @return list<string>
     */
    public static function sanitizeFor(User $user, array $requested): array
    {
        $allowed = array_keys(self::availableFor($user));
        $filtered = [];

        foreach ($requested as $ability) {
            if (is_string($ability) && in_array($ability, $allowed, true)) {
                $filtered[] = $ability;
            }
        }

        return array_values(array_unique($filtered));
    }

    public static function isAgentToken(PersonalAccessToken $token): bool
    {
        $abilities = is_array($token->abilities) ? $token->abilities : [];
        if ($abilities === [] || in_array('*', $abilities, true)) {
            return false;
        }

        $known = array_keys(self::definitions());

        return array_intersect($abilities, $known) !== [];
    }

    public static function labelFor(string $ability): string
    {
        return self::definitions()[$ability]['label'] ?? $ability;
    }
}
