<?php

namespace App\Orchid\Screens\Client;

use App\CoreLayer\Enums\TaskStatusEnum;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskLink;
use App\Orchid\Layouts\Client\ClientTaskCreateModalLayout;
use App\Services\CommentService;
use App\Services\InlineImageExtractor;
use App\Services\TaskLogger;
use Illuminate\Http\Request;
use Orchid\Screen\Actions\Button;
use Orchid\Screen\Actions\Link;
use Orchid\Screen\Actions\ModalToggle;
use Orchid\Screen\Layouts\Modal;
use Orchid\Screen\Screen;
use Orchid\Support\Facades\Layout;
use Orchid\Support\Facades\Toast;

class ClientViewTaskScreen extends Screen
{
    /**
     * @var Task
     */
    public $task;

    /**
     * Fetch data to be displayed on the screen.
     *
     * @return array
     */
    public function query(Project $project, Task $task): iterable
    {
        $user = auth()->user();
        $this->authorizeTask($project, $task, $user);

        $task->load(['project', 'executor', 'creator', 'category', 'attachment', 'queue', 'links.relatedTask.queue']);

        $comments = $task->comments()
            ->with(['user', 'parent.user', 'attachment'])
            ->orderBy('created_at')
            ->get();

        return [
            'user' => $user,
            'project' => $project,
            'task' => $task,
            'task_status_label' => TaskStatusEnum::tryFrom($task->status)?->label(),
            'discussion_comments' => $comments,
            'history_comments' => $comments->where('is_system', true)->values(),
            'notify_options' => $task->participantsForNotify(),
            'can_discuss' => true,
            'can_manage_links' => true,
            'related_links' => $task->links,
            'link_task_options' => Task::query()
                ->where('project_id', $project->id)
                ->where('id', '!=', $task->id)
                ->with('queue')
                ->orderByDesc('id')
                ->limit(80)
                ->get()
                ->mapWithKeys(fn (Task $t) => [$t->id => $t->displayKey() . ' · ' . \Illuminate\Support\Str::limit($t->name, 40)])
                ->all(),
            'is_observer_only' => false,
            'viewer_role' => 'client',
            'show_time_link' => false,
            'time_route' => null,
            'status_pipeline' => TaskStatusEnum::pipelineWithState((string) $task->status),
            'status_actions' => [],
            'status_hint' => $task->status === TaskStatusEnum::DEMO->value
                ? 'Задача на демо — примите или верните на доработку кнопками сверху.'
                : null,
        ];
    }

    /**
     * The name of the screen displayed in the header.
     *
     * @return string|null
     */
    public function name(): ?string
    {
        return $this->task->name ?? 'Просмотр задачи';
    }

    public function description(): ?string
    {
        return 'Описание задачи и обсуждение с исполнителем';
    }

    /**
     * The screen's action buttons.
     *
     * @return \Orchid\Screen\Action[]
     */
    public function commandBar(): iterable
    {
        $task = $this->task;

        $buttons = [];

        if ($task->status === TaskStatusEnum::DRAFT->value) {
            $buttons[] = Button::make('Согласовано')
                ->method('approveTask')
                ->novalidate()
                ->icon('check')
                ->class('btn btn-success')
                ->confirm('Вы уверены, что хотите согласовать эту задачу?');

            $buttons[] = ModalToggle::make('Редактировать')
                ->modal('editTaskModal')
                ->method('updateTask')
                ->icon('pencil')
                ->class('btn btn-primary');
        }

        if ($task->status === TaskStatusEnum::ESTIMATION_REVIEW->value) {
            $buttons[] = Button::make('Принять')
                ->method('applyTask')
                ->novalidate()
                ->icon('check')
                ->class('btn btn-success')
                ->confirm('При нажатии "принять", вы соглашаетесь с оценкой и задача переходит исполнителю.');

            $buttons[] = ModalToggle::make('Отклонить оценку')
                ->modal('returnTaskModal')
                ->method('returnTask')
                ->icon('arrow-return-right')
                ->class('btn cd-btn-warning')
                ->confirm('При нажатии вы не принимаете оценку, задача возвращается на оценивание, после чего исполнитель либо переоценивает её, либо даёт пояснение почему задача займёт столько времени.');

            $buttons[] = ModalToggle::make('Отменить задачу')
                ->modal('cancelTaskModal')
                ->method('cancelTask')
                ->icon('x')
                ->class('btn cd-btn-danger-ghost')
                ->confirm('При нажатии задача будет переведена в статус "Не оплачена" в связи с тем, что исполнитель затратил время на оценивание реализации.');
        }

        if ($task->status === TaskStatusEnum::DEMO->value) {
            $buttons[] = Button::make('Принять демо')
                ->method('applyDemoTask')
                ->novalidate()
                ->icon('check')
                ->class('btn btn-success')
                ->confirm('При нажатии "принять", вы соглашаетесь с выполненой работой и задача считается выполненной.');

            $buttons[] = Button::make('Вернуть на доработку')
                ->method('returnDemoModal')
                ->novalidate()
                ->icon('arrow-return-right')
                ->class('btn cd-btn-warning')
                ->confirm('При нажатии вы не принимаете задачу, задача возвращается на доработку!');
        }

        $buttons[] = Link::make('К проекту')
            ->icon('bs.arrow-left')
            ->class('btn btn-default')
            ->route('platform.systems.client.project.tasks', $task->project_id);

        return $buttons;
    }

    public function approveTask(Project $project, Task $task, Request $request)
    {
        $this->authorizeTask($project, $task, $request->user());
        abort_unless($task->status === TaskStatusEnum::DRAFT->value, 422, 'Согласование доступно только для черновика');

        $task->status = TaskStatusEnum::ESTIMATION->value;
        $task->save();

        app(TaskLogger::class)->logCustomAction(
            $task, 
            auth()->user(),
            'Согласовал задачу'
        );

        Toast::success('Задача успешно согласована и переведена в статус "Оценки исполнителем"');

        return redirect()->back();
    }

    public function applyTask(Project $project, Task $task, Request $request)
    {
        $this->authorizeTask($project, $task, $request->user());
        abort_unless($task->status === TaskStatusEnum::ESTIMATION_REVIEW->value, 422, 'Принятие оценки доступно только в статусе «Согласование оценки»');

        $task->status = TaskStatusEnum::NEW->value;
        $task->save();

        app(TaskLogger::class)->logCustomAction(
            $task, 
            auth()->user(),
            'Согласовал оценку исполнителя'
        );

        Toast::success('Оценка успешно согласована и переведена в статус "Новая"');

        return redirect()->back();
    }

    public function applyDemoTask(Project $project, Task $task, Request $request)
    {
        $this->authorizeTask($project, $task, $request->user());
        abort_unless($task->status === TaskStatusEnum::DEMO->value, 422, 'Принятие демо доступно только в статусе «Демонстрация заказчику»');

        $from = (string) $task->status;
        $task->status = TaskStatusEnum::UNPAID->value;
        $task->save();

        app(TaskLogger::class)->logStatusChange(
            $task,
            auth()->user(),
            $task->status,
            null,
            $from
        );

        Toast::success('Вы приняли задачу и она считается выполненной!');

        return redirect()->back();
    }

    public function cancelTask(Project $project, Task $task, Request $request)
    {
        $this->authorizeTask($project, $task, $request->user());
        abort_unless(
            in_array($task->status, [TaskStatusEnum::DRAFT->value, TaskStatusEnum::ESTIMATION_REVIEW->value], true),
            422,
            'Отмена задачи недоступна в текущем статусе'
        );

        $request->validate([
            'cancel_reason' => 'required|string|min:10|max:1000',
        ]);

        $task->status = TaskStatusEnum::UNPAID->value;
        $task->save();

        app(TaskLogger::class)->logTaskCancellation(
            $task, 
            auth()->user(), 
            $request->input('cancel_reason')
        );

        Toast::success('Задача отменена. Причина: ' . $request->input('cancel_reason'));

        return redirect()->back();
    }

    public function returnTask(Project $project, Task $task, Request $request)
    {
        $this->authorizeTask($project, $task, $request->user());
        abort_unless($task->status === TaskStatusEnum::ESTIMATION_REVIEW->value, 422, 'Отклонение оценки доступно только в статусе «Согласование оценки»');

        $request->validate([
            'return_reason' => 'required|string|min:10|max:1000',
        ]);

        $task->status = TaskStatusEnum::ESTIMATION->value;
        $task->save();

        app(TaskLogger::class)->logTaskReturnEstimation(
            $task, 
            auth()->user(), 
            $request->input('return_reason')
        );

        Toast::success('Задача возвращена на оценку. Причина: ' . $request->input('return_reason'));

        return redirect()->back();
    }

    public function returnDemoModal(Project $project, Task $task, Request $request)
    {
        $this->authorizeTask($project, $task, $request->user());
        abort_unless($task->status === TaskStatusEnum::DEMO->value, 422, 'Возврат с демо доступен только в статусе «Демонстрация заказчику»');

        $task->status = TaskStatusEnum::IN_PROGRESS->value;
        $task->save();

        app(TaskLogger::class)->logTaskReturnDemoEstimation(
            $task, 
            auth()->user()
        );

        Toast::success('Задача возвращена исполнителю после результатов ДЕМО!');

        return redirect()->back();
    }

    public function updateTask(Request $request, Project $project, Task $task)
    {
        $this->authorizeTask($project, $task, $request->user());
        abort_unless($task->status === TaskStatusEnum::DRAFT->value, 422, 'Редактирование доступно только для черновика');

        $validated = $request->validate([
            'task.name' => 'required|string|max:255',
            'task.description' => 'required|string',
            'task.task_category_id' => 'required|exists:task_categories,id',
            'task.type_task' => 'required|string',
            'task.priority' => 'required|string',
        ]);

        $validated['task']['description'] = app(InlineImageExtractor::class)->extract(
            (string) ($validated['task']['description'] ?? '')
        );

        $task->attachments()->syncWithoutDetaching(
            $request->input('task.attachments', [])
        );

        $task->fill($validated['task']);
        $task->save();

        Toast::success('Задача успешно обновлена');

        return redirect()->back();
    }

    public function back()
    {
        return redirect()->route('platform.systems.client.projects');
    }

    public function permission(): ?iterable
    {
        return [
            'platform.systems.client.project.tasks.view',
        ];
    }

    /**
     * The screen's layout elements.
     *
     * @return \Orchid\Screen\Layout[]|string[]
     */
    public function layout(): iterable
    {
        return [
            Layout::view('orchid.layouts.task-workspace'),

            Layout::modal('editTaskModal', [
                Layout::wrapper('orchid.layouts.task-create-shell', [
                    'fields' => ClientTaskCreateModalLayout::class,
                ]),
            ])
                ->title('Редактирование')
                ->size(Modal::SIZE_XL)
                ->applyButton('Сохранить')
                ->closeButton('Отмена'),

            Layout::modal('cancelTaskModal', [
                Layout::rows([
                    \Orchid\Screen\Fields\TextArea::make('cancel_reason')
                        ->title('Причина отмены')
                        ->required()
                        ->help('Пожалуйста, укажите подробную причину отмены задачи'),
                ]),
            ])
                ->title('Отмена задачи')
                ->applyButton('Подтвердить отмену')
                ->closeButton('Отмена'),

            Layout::modal('returnTaskModal', [
                Layout::rows([
                    \Orchid\Screen\Fields\TextArea::make('return_reason')
                        ->title('Причина возврата на оценку?')
                        ->required()
                        ->help('Пожалуйста, укажите подробную причину возврата на оценку задачи'),
                ]),
            ])
                ->title('Отклонение оценки')
                ->applyButton('Подтвердить отклонение оценки')
                ->closeButton('Отмена'),
        ];
    }

    public function addComment(Request $request, Project $project, Task $task, CommentService $comments)
    {
        $this->authorizeTask($project, $task, $request->user());

        $comments->addFromRequest($task, $request->user(), $request);
        Toast::success('Сообщение отправлено. Участники получат уведомление.');

        return back();
    }

    public function addLink(Request $request, Project $project, Task $task)
    {
        $this->authorizeTask($project, $task, $request->user());

        $data = $request->validate([
            'related_task_id' => 'required|integer|exists:tasks,id',
            'relation' => 'required|string|in:' . implode(',', array_keys(TaskLink::relationLabels())),
        ]);

        if ((int) $data['related_task_id'] === (int) $task->id) {
            Toast::error('Нельзя связать задачу саму с собой');
            return back();
        }

        $related = Task::query()->findOrFail((int) $data['related_task_id']);
        abort_unless($related->canView((int) $request->user()->id), 403, 'Нет доступа к связываемой задаче');

        $link = TaskLink::query()->firstOrCreate([
            'task_id' => $task->id,
            'related_task_id' => (int) $data['related_task_id'],
            'relation' => $data['relation'],
        ], [
            'created_by' => $request->user()->id,
        ]);

        if ($link->wasRecentlyCreated) {
            app(TaskLogger::class)->logLinkCreated($task, $request->user(), $related, $data['relation']);
        }

        Toast::success('Связь добавлена');

        return back();
    }

    public function removeLink(Request $request, Project $project, Task $task)
    {
        $this->authorizeTask($project, $task, $request->user());

        $link = TaskLink::query()
            ->where('task_id', $task->id)
            ->whereKey((int) $request->input('link_id'))
            ->first();

        if ($link) {
            $related = $link->relatedTask;
            $relation = (string) $link->relation;
            $link->delete();
            app(TaskLogger::class)->logLinkRemoved($task, $request->user(), $related, $relation);
        }

        Toast::info('Связь удалена');

        return back();
    }

    private function authorizeTask(Project $project, Task $task, ?\App\Models\User $user): void
    {
        abort_unless($user, 403);

        if ($user->isClientContact() && !$user->hasAccess('platform.systems.tasks')) {
            abort(403, 'Нет доступа к этой задаче');
        }

        if ((int) $task->project_id !== (int) $project->id) {
            abort(403, 'Задача не принадлежит указанному проекту');
        }

        if (
            !$user->hasAccess('platform.systems.tasks')
            && (
                !$user->projects()->where('projects.id', $project->id)->exists()
                || !$task->canView((int) $user->id)
            )
        ) {
            abort(403, 'Нет доступа к этой задаче');
        }
    }
}
