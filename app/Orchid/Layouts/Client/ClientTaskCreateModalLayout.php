<?php

namespace App\Orchid\Layouts\Client;

use App\CoreLayer\Enums\TaskPriorityEnum;
use App\CoreLayer\Enums\TaskTypeEnum;
use App\Models\TaskCategory;
use App\Models\TaskQueue;
use App\Support\UploadLimits;
use Orchid\Screen\Field;
use Orchid\Screen\Fields\Group;
use Orchid\Screen\Fields\Input;
use Orchid\Screen\Fields\Quill;
use Orchid\Screen\Fields\Select;
use Orchid\Screen\Fields\Upload;
use Orchid\Screen\Layouts\Rows;

class ClientTaskCreateModalLayout extends Rows
{
    protected $title;

    protected function fields(): iterable
    {
        $task = $this->query->get('task');
        $isNew = !($task?->exists ?? false);

        return [
            Input::make('task.name')
                ->type('text')
                ->max(255)
                ->required()
                ->title('Название')
                ->placeholder('Название задачи')
                ->class('tc-field-title'),

            Select::make('task.queue_id')
                ->options(TaskQueue::optionsForSelect())
                ->title('Очередь')
                ->required($isNew)
                ->disabled(!$isNew)
                ->empty('Выберите очередь')
                ->help($isNew
                    ? 'Определяет ключ задачи: PHP-12, FRONTEND-5…'
                    : 'Очередь нельзя сменить после создания')
                ->class('tc-field-queue'),

            Group::make([
                Select::make('task.task_category_id')
                    ->fromModel(TaskCategory::class, 'name', 'id')
                    ->title('Категория')
                    ->required()
                    ->empty('Категория')
                    ->class('tc-field-chip'),

                Select::make('task.type_task')
                    ->options(TaskTypeEnum::options())
                    ->title('Тип')
                    ->required()
                    ->value(TaskTypeEnum::DEFAULT->value)
                    ->class('tc-field-chip'),

                Select::make('task.priority')
                    ->options(
                        collect(TaskPriorityEnum::orderedCases())
                            ->mapWithKeys(fn ($p) => [$p->value => "{$p->code()} {$p->label()}"])
                            ->all()
                    )
                    ->title('Приоритет')
                    ->required()
                    ->value(TaskPriorityEnum::MEDIUM->value)
                    ->class('tc-field-chip'),
            ])->fullWidth()->alignEnd(),

            Quill::make('task.description')
                ->toolbar(['text', 'list', 'quote'])
                ->height('160px')
                ->title('Описание')
                ->placeholder('Описание, шаги, критерии. Код — </>')
                ->required(),

            Upload::make('task.attachments')
                ->title('Вложения')
                ->acceptedFiles('image/*,application/pdf,.zip,.rar,.doc,.docx,.xls,.xlsx,.txt,.psd,.fig,.exe,.msi,.7z')
                ->storage('public')
                ->maxFileSize(UploadLimits::maxMb(256))
                ->maxFiles(8)
                ->help('До 256 МБ на файл'),
        ];
    }
}
