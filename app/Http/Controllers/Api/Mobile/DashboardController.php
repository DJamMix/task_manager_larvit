<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile;

use App\CoreLayer\Enums\TaskStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\ChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function summary(Request $request, ChatService $chats): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->loadMissing('roles');
        $uid = (int) $user->id;
        $isAdminOrPm = $user->hasAccess('platform.systems.tasks');
        $isGuest = $user->isGuestChat();

        $unreadChats = 0;
        if ($chats->canAccessMessenger($user)) {
            $unreadChats = (int) $chats->chatsFor($user)->sum('unread_count');
        }

        if ($isGuest) {
            return response()->json([
                'stats' => [
                    'my_active' => 0,
                    'my_inbox' => 0,
                    'overdue' => 0,
                    'all_active' => 0,
                    'unread_chats' => $unreadChats,
                    'projects' => 0,
                ],
                'by_status' => [],
                'recent_tasks' => [],
            ]);
        }

        $closed = [
            TaskStatusEnum::COMPLETED->value,
            TaskStatusEnum::CANCELED->value,
        ];

        $myActive = Task::query()
            ->where('executor_id', $uid)
            ->whereNotIn('status', $closed)
            ->count();

        $myInbox = Task::query()
            ->where('executor_id', $uid)
            ->whereIn('status', [TaskStatusEnum::NEW->value, TaskStatusEnum::ESTIMATION->value])
            ->count();

        $baseQuery = Task::query();
        if (!$isAdminOrPm) {
            if ($user->isClientAccount()) {
                $pIds = $user->projects()->pluck('projects.id');
                $baseQuery->whereIn('project_id', $pIds);
            } else {
                $baseQuery->where('executor_id', $uid);
            }
        }

        $overdue = (clone $baseQuery)
            ->whereNotIn('status', $closed)
            ->whereNotNull('end_datetime')
            ->where('end_datetime', '<', now())
            ->count();

        $allActive = (clone $baseQuery)
            ->whereNotIn('status', $closed)
            ->count();

        $statusCounts = (clone $baseQuery)
            ->select('status', DB::raw('count(*) as cnt'))
            ->groupBy('status')
            ->pluck('cnt', 'status');

        $byStatus = [];
        foreach (TaskStatusEnum::cases() as $st) {
            $cnt = (int) ($statusCounts[$st->value] ?? 0);
            if ($cnt > 0) {
                $byStatus[] = [
                    'status' => $st->value,
                    'label' => $st->label(),
                    'color' => $st->color(),
                    'count' => $cnt,
                ];
            }
        }

        $recent = (clone $baseQuery)
            ->with(['project', 'executor'])
            ->orderByDesc('id')
            ->limit(8)
            ->get()
            ->map(function (Task $t) {
                $st = TaskStatusEnum::tryFrom((string) $t->status);
                return [
                    'id' => (int) $t->id,
                    'key' => $t->displayKey(),
                    'name' => (string) $t->name,
                    'status_label' => $st?->label() ?? (string) $t->status,
                    'status_color' => $st?->color() ?? '#64748b',
                    'project' => $t->project?->name,
                    'executor' => $t->executor?->name,
                    'end_label' => $t->end_datetime?->format('d.m H:i'),
                ];
            })
            ->values();

        $projectsCount = $isAdminOrPm
            ? Project::query()->count()
            : ($user->isClientAccount() ? $user->projects()->count() : 0);

        return response()->json([
            'stats' => [
                'my_active' => $myActive,
                'my_inbox' => $myInbox,
                'overdue' => $overdue,
                'all_active' => $allActive,
                'unread_chats' => $unreadChats,
                'projects' => $projectsCount,
            ],
            'by_status' => $byStatus,
            'recent_tasks' => $recent,
        ]);
    }
}
