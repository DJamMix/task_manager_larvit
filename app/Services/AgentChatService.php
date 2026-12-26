<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AgentChatService
{
    public function __construct(
        private readonly ChatService $chats,
    ) {}

    public function listChats(User $user, int $limit = 30): array
    {
        if (! $this->chats->canAccessMessenger($user)) {
            abort(403, 'Нет доступа к чатам.');
        }

        return $this->chats->chatsFor($user)
            ->take(max(1, min(100, $limit)))
            ->map(function (Chat $chat) use ($user) {
                $latest = $chat->latestMessage;

                return [
                    'id' => (int) $chat->id,
                    'type' => (string) ($chat->type ?? 'group'),
                    'title' => (string) $chat->displayTitle((int) $user->id),
                    'unread_count' => (int) ($chat->unread_count ?? 0),
                    'is_muted' => (bool) ($chat->is_muted ?? false),
                    'last_message' => $latest ? [
                        'id' => (int) $latest->id,
                        'author' => $latest->user?->name,
                        'text' => mb_substr((string) ($latest->plain_text ?? ''), 0, 140),
                        'created_at' => $latest->created_at?->toIso8601String(),
                    ] : null,
                ];
            })
            ->values()
            ->all();
    }

    public function getMessages(User $user, int $chatId, int $limit = 30, ?int $beforeId = null): array
    {
        $chat = Chat::query()->find($chatId);
        if (! $chat || ! $chat->isMember($user->id)) {
            abort(404, 'Чат не найден или вы не являетесь участником.');
        }

        $limit = max(1, min(100, $limit));

        $query = ChatMessage::query()
            ->where('chat_id', $chat->id)
            ->visibleTo($user)
            ->with(['user:id,name,position', 'task:id,name,queue_id,queue_number'])
            ->orderByDesc('id')
            ->limit($limit);

        if ($beforeId && $beforeId > 0) {
            $query->where('id', '<', $beforeId);
        }

        $messages = $query->get()->sortBy('id')->values();

        return [
            'chat_id' => (int) $chat->id,
            'title' => (string) $chat->displayTitle((int) $user->id),
            'messages' => $messages->map(fn (ChatMessage $m) => [
                'id' => (int) $m->id,
                'author_id' => (int) $m->user_id,
                'author' => $m->user?->name ?? 'Участник',
                'text' => (string) ($m->plain_text ?? ''),
                'parent_id' => $m->parent_id ? (int) $m->parent_id : null,
                'task_id' => $m->task_id ? (int) $m->task_id : null,
                'is_system' => (bool) $m->is_system,
                'created_at' => $m->created_at?->toIso8601String(),
            ])->all(),
            'oldest_id' => $messages->first()?->id ? (int) $messages->first()->id : null,
        ];
    }

    public function sendMessage(User $user, int $chatId, string $text, ?int $parentId = null, ?int $taskId = null): array
    {
        $chat = Chat::query()->find($chatId);
        if (! $chat || ! $chat->isMember($user->id)) {
            abort(404, 'Чат не найден или вы не являетесь участником.');
        }

        $trimmed = trim($text);
        if ($trimmed === '') {
            throw ValidationException::withMessages(['text' => 'Текст сообщения не может быть пустым.']);
        }

        $synthetic = Request::create('/api/v1/chat-message', 'POST', [
            'message' => [
                'text' => $trimmed,
                'parent_id' => $parentId,
                'task_id' => $taskId,
            ],
        ]);

        $message = $this->chats->addMessage($chat, $user, $synthetic);
        $message->loadMissing('user:id,name,position');

        return [
            'id' => (int) $message->id,
            'chat_id' => (int) $chat->id,
            'author' => $message->user?->name ?? $user->name,
            'text' => (string) ($message->plain_text ?? ''),
            'created_at' => $message->created_at?->toIso8601String(),
        ];
    }
}
