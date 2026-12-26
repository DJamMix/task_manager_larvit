<?php

namespace App\Orchid\Layouts\Task;

use App\CoreLayer\Enums\TaskPriorityEnum;
use App\CoreLayer\Enums\TaskTypeEnum;
use App\Models\Task;
use Orchid\Screen\Layouts\Table;
use Orchid\Screen\TD;

class TaskListLayout extends Table
{
    protected $target = 'tasks';

    protected $template = 'orchid.layouts.tasks-priority-table';

    protected function columns(): iterable
    {
        return [
            TD::make('name', __('task.name'))
                ->render(function (Task $task) {
                    $url = route('platform.systems.tasks.edit', $task->id);
                    $key = e($task->displayKey());
                    $bugTag = $task->type_task === TaskTypeEnum::BUG->value
                        ? '<span class="cd-type-pill cd-type-pill--bug">Баг</span>'
                        : '';
                    $overdueTag = $task->isOverdue()
                        ? '<span class="cd-type-pill cd-type-pill--overdue">Просрочено</span>'
                        : '';
                    $title = e($task->name);

                    return "<div class=\"cd-task-cell\"><div class=\"cd-task-meta\"><span class=\"cd-task-key\">{$key}</span>{$bugTag}{$overdueTag}</div><a href=\"{$url}\" class=\"cd-task-title\" title=\"{$title}\">{$title}</a></div>";
                }),

            TD::make('status', __('task.status.label'))
                ->render(fn (Task $task) => view('components.task.status', ['status' => $task->status])),

            TD::make('priority', 'Приоритет')
                ->render(function (Task $task) {
                    $priority = TaskPriorityEnum::tryFrom($task->priority);

                    return $priority ? $priority->badgeHtml() : '—';
                }),

            TD::make('project_id', __('task.project_id'))
                ->render(fn (Task $task) => '<span class="cd-nowrap">' . e($task->project->name ?? '—') . '</span>'),

            TD::make('task_category_id', __('task.task_category_id'))
                ->render(fn (Task $task) => '<span class="cd-nowrap">' . e($task->category->name ?? '—') . '</span>'),

            TD::make('executor_id', __('task.executor_id'))
                ->render(fn (Task $task) => '<span class="cd-nowrap">' . e($task->executor->name ?? 'Не назначен') . '</span>'),

            TD::make('end_datetime', 'Срок')
                ->render(function (Task $task) {
                    if (!$task->end_datetime) {
                        return '<span class="text-muted cd-tabular">—</span>';
                    }
                    $cls = $task->isOverdue() ? 'text-danger fw-medium' : 'text-muted';

                    return '<span class="cd-nowrap cd-tabular ' . $cls . '">' . $task->end_datetime->format('d.m.Y') . '</span>';
                }),
        ];
    }
}
