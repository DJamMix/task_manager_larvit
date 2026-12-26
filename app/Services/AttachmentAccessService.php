<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ChatMessage;
use App\Models\Comment;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Orchid\Attachment\Models\Attachment;

class AttachmentAccessService
{
    public function canAccess(User $user, Attachment $attachment): bool
    {
        $uid = (int) $user->id;

        $links = DB::table('attachmentable')
            ->where('attachment_id', $attachment->id)
            ->get(['attachmentable_type', 'attachmentable_id']);

        if ($links->isEmpty()) {
            return (int) ($attachment->user_id ?? 0) === $uid
                || $user->hasAccess('platform.systems.roles');
        }

        foreach ($links as $link) {
            $id = (int) $link->attachmentable_id;

            if ($link->attachmentable_type === Task::class) {
                $task = Task::query()->find($id);
                if ($task && $task->canView($uid)) {
                    return true;
                }
            } elseif ($link->attachmentable_type === Comment::class) {
                $comment = Comment::query()->with('task')->find($id);
                if ($comment?->task && $comment->task->canView($uid)) {
                    return true;
                }
            } elseif ($link->attachmentable_type === ChatMessage::class) {
                $message = ChatMessage::query()->withTrashed()->with('chat')->find($id);
                if ($message?->chat && $message->chat->isMember($uid)) {
                    return true;
                }
            }
        }

        return false;
    }
}
