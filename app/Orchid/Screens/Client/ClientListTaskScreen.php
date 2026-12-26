<?php

namespace App\Orchid\Screens\Client;

use App\CoreLayer\Enums\TaskStatusEnum;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskAttachment;
use App\Orchid\Filters\TaskCategoryFilter;
use App\Orchid\Filters\TaskPriorityFilter;
use App\Orchid\Filters\TaskSearchFilter;
use App\Orchid\Filters\TaskStatusFilter;
use App\Orchid\Layouts\Client\ClientListTaskLayout;
use App\Orchid\Layouts\Client\ClientTaskCreateModalLayout;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Orchid\Attachment\Models\Attachment;
use Orchid\Screen\Actions\Link;
use Orchid\Screen\Actions\ModalToggle;
use Orchid\Screen\Fields\Input;
use Orchid\Screen\Layouts\Modal;
use Orchid\Screen\Screen;
use Orchid\Support\Facades\Layout;
use Orchid\Support\Facades\Toast;
use App\Services\InlineImageExtractor;
use App\Services\TaskLogger;
use Illuminate\Support\Facades\DB;

class ClientListTaskScreen extends Screen
{
    public ?Project $project = null;

    /**
     * Fetch data to be displayed on the screen.
     *
     * @return array
     */
    public function query(Project $project, Request $request): iterable
    {
        $this->authorizeProject($project, $request->user());
        $this->project = $project;

        // Синхронизируем глобальный контекст с открытым проектом клиента
        app(\App\Services\ProjectContext::class)->set($project->id);

        $tasks = $project->tasks()
            ->filters()
            ->with(['category', 'executor', 'queue'])
            ->paginate(15);

        return [
            'tasks' => $tasks,
            'project' => $project,
            'project_stats' => $project->progressStats(),
        ];
    }

    /**
     * The name of the screen displayed in the header.
     *
     * @return string|null
     */
    public function name(): ?string
    {
        return $this->project ? ('Задачи — ' . $this->project->name) : 'Задачи проекта';
    }

    public function description(): string|null
    {
        return 'Создание задач, контроль сроков, отслеживание прогресса и обсуждение.';
    }

    /**
     * The screen's action buttons.
     *
     * @return \Orchid\Screen\Action[]
     */
    public function commandBar(): iterable
    {
        $buttons = [];

        $buttons[] = ModalToggle::make('Создать задачу')
            ->modalTitle('Создание задачи')
            ->modal('createTaskModal')
            ->method('createTask')
            ->class('btn btn-primary')
            ->icon('plus-circle');

        $buttons[] = Link::make('Назад')
            ->icon('bs.arrow-left')
            ->class('btn btn-default')
            ->route('platform.systems.client.projects');

        return $buttons;
    }

    public function permission(): ?iterable
    {
        return [
            'platform.systems.client.project.tasks',
        ];
    }

    public function createTask(Request $request, Task $task, Project $project)
    {
        $this->authorizeProject($project, $request->user());

        $validated = $request->validate([
            'task.name' => 'required|string|max:255',
            'task.description' => 'required|string',
            'task.queue_id' => 'required|exists:task_queues,id',
            'task.task_category_id' => 'required|exists:task_categories,id',
            'task.type_task' => 'required|string',
            'task.priority' => 'required|string',
        ]);

        $queue = \App\Models\TaskQueue::query()
            ->whereKey($validated['task']['queue_id'])
            ->where('is_active', true)
            ->firstOrFail();

        $validated['task']['description'] = app(InlineImageExtractor::class)->extract(
            (string) ($validated['task']['description'] ?? '')
        );

        DB::transaction(function () use ($task, $validated, $project, $queue, $request): void {
            $task->fill($validated['task']);
            $task->creator_id = auth()->id();
            $task->project_id = $project->id;
            $task->queue_id = $queue->id;
            $task->queue_number = $queue->allocateNextNumber();
            $task->status = TaskStatusEnum::DRAFT->value;
            $task->save();

            $task->attachments()->syncWithoutDetaching(
                $request->input('task.attachments', [])
            );
        });

        app(TaskLogger::class)->createTaskPushNotifPM(
            $task
        );

        Toast::info('Задача ' . $task->displayKey() . ' создана');

        return redirect()->route('platform.systems.client.project.tasks', ['project' => $project->id]);
    }

    private function authorizeProject(Project $project, ?\App\Models\User $user): void
    {
        abort_unless($user, 403);

        if ($user->isClientContact() && !$user->hasAccess('platform.systems.tasks')) {
            abort(403, 'Нет доступа к списку задач проекта');
        }

        if (
            !$user->hasAccess('platform.systems.tasks')
            && !$user->projects()->where('projects.id', $project->id)->exists()
        ) {
            abort(403, 'Нет доступа к этому проекту');
        }
    }

    /**
     * The screen's layout elements.
     *
     * @return \Orchid\Screen\Layout[]|string[]
     */
    public function layout(): iterable
    {
        return [
            Layout::view('partials.project-context-banner'),
            Layout::view('orchid.layouts.client-project-stats'),
            Layout::selection([
                TaskCategoryFilter::class,
                TaskStatusFilter::class,
                TaskPriorityFilter::class,
            ]),

            ClientListTaskLayout::class,

            Layout::modal('createTaskModal', [
                Layout::wrapper('orchid.layouts.task-create-shell', [
                    'fields' => ClientTaskCreateModalLayout::class,
                ]),
            ])
                ->title('Новая задача')
                ->size(Modal::SIZE_XL)
                ->applyButton('Создать')
                ->closeButton('Отмена'),
        ];
    }
}
