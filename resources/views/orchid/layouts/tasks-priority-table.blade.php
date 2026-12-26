@empty(!$title)
    <fieldset>
        <div class="col p-0 px-3">
            <legend class="text-body-emphasis mt-2 mx-2">
                {{ $title }}
            </legend>
        </div>
    </fieldset>
@endempty

<div class="bg-white rounded shadow-sm mb-3 overflow-hidden"
     data-controller="table"
     data-table-slug="{{ $slug }}">

    @if($rows->isEmpty())
        @php
            $hasQueryFilters = request()->query->count() > 0;
            $hasProjectContext = app(\App\Services\ProjectContext::class)->has();
        @endphp
        <div class="cd-empty-state">
            <div class="cd-empty-state__icon" aria-hidden="true">
                <x-orchid-icon :path="$iconNotFound ?? 'bs.inbox'" width="20" height="20"/>
            </div>
            <h3 class="cd-empty-state__title">{!! $textNotFound !!}</h3>
            <p class="cd-empty-state__sub">{!! $subNotFound !!}</p>
            <div class="d-flex flex-wrap justify-content-center gap-2 mt-2">
                @if($hasQueryFilters)
                    <a href="{{ url()->current() }}" class="btn btn-sm btn-default">
                        Сбросить фильтры
                    </a>
                @endif
                @if($hasProjectContext)
                    <a href="{{ route('platform.project-context.switch', ['project_id' => '']) }}" class="btn btn-sm btn-default">
                        Показать все проекты
                    </a>
                @endif
            </div>
        </div>
    @else
        <div class="table-responsive">
            <table @class([
                        'table',
                        'tasks-priority-table',
                        'table-compact'  => $compact,
                        'table-striped'  => $striped,
                        'table-bordered' => $bordered,
                        'table-hover'    => $hoverable,
                   ])>

                @if($showHeader)
                    <thead>
                        <tr>
                            @foreach($columns as $column)
                                {!! $column->buildTh() !!}
                            @endforeach
                        </tr>
                    </thead>
                @endif

                <tbody>
                @foreach($rows as $source)
                    @php
                        $rowClass = '';
                        if (is_object($source) && method_exists($source, 'priorityRowClass')) {
                            $rowClass = $source->priorityRowClass();
                        } elseif (is_object($source) && isset($source->priority)) {
                            $rowClass = \App\CoreLayer\Enums\TaskPriorityEnum::tryFrom($source->priority)?->rowClass() ?? '';
                        }
                    @endphp
                    <tr class="{{ $rowClass }}">
                        @foreach($columns as $column)
                            {!! $column->buildTd($source, $loop->parent) !!}
                        @endforeach
                    </tr>
                @endforeach

                @if($total->isNotEmpty() && $rows->isNotEmpty())
                    <tr>
                        @foreach($total as $column)
                            {!! $column->buildTd($repository, $loop) !!}
                        @endforeach
                    </tr>
                @endif
                </tbody>
            </table>
        </div>

        @include('platform::layouts.pagination', [
            'paginator' => $rows,
            'columns' => $columns,
            'onEachSide' => $onEachSide,
        ])
    @endif
</div>
