<?php

namespace App\Orchid\Layouts\Client;

use App\CoreLayer\Enums\TaskPriorityEnum;
use App\CoreLayer\Enums\TaskTypeEnum;
use App\Models\Task;
use Orchid\Screen\Actions\DropDown;
use Orchid\Screen\Actions\Link;
use Orchid\Screen\Layouts\Table;
use Orchid\Screen\TD;

class ClientListTaskLayout extends Table
{
    protected $target = 'tasks';

    protected $template = 'orchid.layouts.tasks-priority-table';

    protected function columns(): iterable
    {
        return [
            TD::make('name', __('task.name'))
                ->render(function (Task $task) {
                    $url = route('platform.systems.client.project.tasks.view', ['project' => $task->project, 'task' => $task]);
                    $key = e($task->displayKey());
                    $bugTag = $task->type_task === TaskTypeEnum::BUG->value
                        ? '<span class="cd-type-pill cd-type-pill--bug">Баг</span>'
                        : '';
                    $title = e($task->name);

                    return "<div class=\"cd-task-cell\"><div class=\"cd-task-meta\"><span class=\"cd-task-key\">{$key}</span>{$bugTag}</div><a href=\"{$url}\" class=\"cd-task-title\" title=\"{$title}\">{$title}</a></div>";
                }),

            TD::make('priority', 'Приоритет')
                ->render(function (Task $task) {
                    $priority = TaskPriorityEnum::tryFrom($task->priority);

                    return $priority ? $priority->badgeHtml() : '—';
                }),

            TD::make('status', __('task.status.label'))
                ->render(fn (Task $task) => view('components.task.status', ['status' => $task->status])),

            TD::make('task_category_id', __('task.task_category_id'))
                ->render(fn (Task $task) => '<span class="cd-nowrap">' . e($task->category->name ?? '—') . '</span>'),

            TD::make('actions', '')
                ->align(TD::ALIGN_RIGHT)
                ->width('56px')
                ->render(function (Task $task) {
                    return DropDown::make()
                        ->icon('bs.three-dots')
                        ->list([
                            Link::make('Просмотр')
                                ->route('platform.systems.client.project.tasks.view', ['project' => $task->project, 'task' => $task])
                                ->icon('bs.eye'),
                        ]);
                }),
        ];
    }
}
