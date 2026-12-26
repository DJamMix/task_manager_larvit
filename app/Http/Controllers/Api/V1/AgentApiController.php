<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AgentChatService;
use App\Services\AgentOpenApiBuilder;
use App\Services\AgentTaskService;
use App\Support\AgentTokenAbilities;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AgentApiController extends Controller
{
    public function __construct(
        private readonly AgentTaskService $tasks,
        private readonly AgentChatService $chats,
        private readonly AgentOpenApiBuilder $openApi,
    ) {}

    public function openapi(): JsonResponse
    {
        return response()->json($this->openApi->build());
    }

    public function context(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json($this->tasks->context($user, AgentTokenAbilities::effectiveFor($user)));
    }

    public function summary(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json($this->tasks->summary($user, AgentTokenAbilities::effectiveFor($user)));
    }

    public function listTasks(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json($this->tasks->listTasks($user, $request->query()));
    }

    public function createTask(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $task = $this->tasks->createTask($user, $request->all());

        return response()->json([
            'task' => $this->tasks->getTaskDetail($user, $task, [
                'include_comments' => false,
                'include_history' => false,
                'include_links' => false,
            ]),
        ], 201);
    }

    public function showTask(Request $request, string $idOrKey): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $task = $this->tasks->resolveTask($user, $idOrKey);

        return response()->json([
            'task' => $this->tasks->getTaskDetail($user, $task, [
                'include_comments' => $request->boolean('include_comments', true),
                'include_history' => $request->boolean('include_history', false),
                'include_time' => $request->boolean('include_time', false),
                'include_links' => $request->boolean('include_links', true),
                'include_attachments' => $request->boolean('include_attachments', false),
            ]),
        ]);
    }

    public function updateTask(Request $request, string $idOrKey): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $task = $this->tasks->resolveTask($user, $idOrKey);
        $updated = $this->tasks->updateTask($user, $task, $request->all());

        return response()->json([
            'task' => $this->tasks->getTaskDetail($user, $updated, [
                'include_comments' => false,
                'include_history' => false,
                'include_links' => false,
            ]),
        ]);
    }

    public function changeStatus(Request $request, string $idOrKey): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $task = $this->tasks->resolveTask($user, $idOrKey);
        $updated = $this->tasks->changeStatus(
            $user,
            $task,
            (string) $request->input('status', ''),
            $request->filled('note') ? (string) $request->input('note') : null
        );

        return response()->json([
            'task' => $this->tasks->compactTask($updated->fresh(['project:id,name', 'category:id,name', 'executor:id,name,position', 'queue:id,key', 'sprint:id,name'])),
        ]);
    }

    public function batchStatus(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validate([
            'tasks' => ['required', 'array', 'min:1', 'max:50'],
            'status' => ['required', 'string', 'max:64'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        return response()->json($this->tasks->batchUpdateStatus(
            $user,
            $data['tasks'],
            $data['status'],
            $data['note'] ?? null
        ));
    }

    public function addComment(Request $request, string $idOrKey): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $task = $this->tasks->resolveTask($user, $idOrKey);
        $comment = $this->tasks->addComment(
            $user,
            $task,
            (string) $request->input('text', ''),
            $request->filled('parent_id') ? (int) $request->input('parent_id') : null,
            is_array($request->input('notify_user_ids')) ? $request->input('notify_user_ids') : []
        );

        return response()->json(['comment' => $this->tasks->formatComment($comment)], 201);
    }

    public function linkTasks(Request $request, string $idOrKey): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $task = $this->tasks->resolveTask($user, $idOrKey);
        $link = $this->tasks->linkTasks(
            $user,
            $task,
            $request->input('related_task', ''),
            (string) $request->input('relation', 'relates')
        );

        return response()->json([
            'link' => [
                'id' => (int) $link->id,
                'relation' => (string) $link->relation,
                'related_task_id' => (int) $link->related_task_id,
                'related_key' => $link->relatedTask?->displayKey(),
            ],
        ], 201);
    }

    public function listTime(Request $request, string $idOrKey): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $task = $this->tasks->resolveTask($user, $idOrKey);

        return response()->json([
            'task_key' => $task->displayKey(),
            'estimation_hours' => $task->estimation_hours !== null ? (float) $task->estimation_hours : null,
            'hours_spent_total' => (float) ($task->hours_spent ?? 0),
            'entries' => $this->tasks->listTimeEntries($user, $task),
        ]);
    }

    public function logTime(Request $request, string $idOrKey): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $task = $this->tasks->resolveTask($user, $idOrKey);
        $entry = $this->tasks->logTime($user, $task, $request->all());
        $task->refresh();

        return response()->json([
            'entry' => [
                'id' => (string) $entry->id,
                'work_date' => $entry->work_date?->format('Y-m-d'),
                'hours_spent' => (float) $entry->hours_spent,
                'work_description' => (string) $entry->work_description,
                'user' => $entry->user?->displayName(),
            ],
            'task_hours_spent_total' => (float) ($task->hours_spent ?? 0),
        ], 201);
    }

    public function boards(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json($this->tasks->getBoard(
            $user,
            $request->filled('board_id') ? (int) $request->query('board_id') : null,
            $request->filled('project_id') ? (int) $request->query('project_id') : null
        ));
    }

    public function moveBoardTask(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $task = $this->tasks->moveTaskOnBoard(
            $user,
            $request->input('task', ''),
            (string) $request->input('status', ''),
            $request->filled('board_id') ? (int) $request->input('board_id') : null
        );

        return response()->json([
            'task' => $this->tasks->compactTask($task->fresh(['project:id,name', 'category:id,name', 'executor:id,name,position', 'queue:id,key', 'sprint:id,name'])),
        ]);
    }

    public function sprints(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'sprints' => $this->tasks->listSprints(
                $user,
                $request->filled('project_id') ? (int) $request->query('project_id') : null,
                $request->filled('status') ? (string) $request->query('status') : null
            ),
        ]);
    }

    public function assignSprint(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $sprintId = $request->has('sprint_id') && $request->input('sprint_id') !== null
            ? (int) $request->input('sprint_id')
            : null;
        $task = $this->tasks->assignSprint($user, $request->input('task', ''), $sprintId);

        return response()->json(['task' => $this->tasks->compactTask($task)]);
    }

    public function listChats(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'chats' => $this->chats->listChats($user, (int) $request->integer('limit', 30)),
        ]);
    }

    public function chatMessages(Request $request, int $chatId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json($this->chats->getMessages(
            $user,
            $chatId,
            (int) $request->integer('limit', 30),
            $request->filled('before_id') ? (int) $request->query('before_id') : null
        ));
    }

    public function sendChatMessage(Request $request, int $chatId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $msg = $this->chats->sendMessage(
            $user,
            $chatId,
            (string) $request->input('text', ''),
            $request->filled('parent_id') ? (int) $request->input('parent_id') : null,
            $request->filled('task_id') ? (int) $request->input('task_id') : null
        );

        return response()->json(['message' => $msg], 201);
    }
}
