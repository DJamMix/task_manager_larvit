@php
    $health = $project_health ?? collect();
    $bottlenecks = $bottlenecks ?? [];
    $accuracy = $estimate_accuracy ?? ['sample' => 0, 'avg_ratio' => 0, 'under' => 0, 'over' => 0, 'on_track' => 0];
    $executors = $top_executors ?? collect();
    $acts = $acts_summary ?? ['visible' => false];
@endphp

<div class="row g-3 mb-3">
    <div class="col-lg-8">
        <div class="bg-white rounded shadow-sm p-3 p-md-4 h-100">
            <div class="mb-3">
                <h3 class="cd-section-title">Здоровье проектов</h3>
                <div class="cd-section-sub">Прогресс, просрочки и часы</div>
            </div>

            @if($health->isEmpty())
                <div class="text-muted small">Нет проектов для отображения</div>
            @else
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                        <tr>
                            <th>Проект</th>
                            <th class="text-center">Прогресс</th>
                            <th class="text-center">Активные</th>
                            <th class="text-center">Просрочено</th>
                            <th class="text-end">Факт / оценка</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($health as $row)
                            <tr>
                                <td class="fw-medium">{{ $row['name'] }}</td>
                                <td style="min-width:140px;">
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="progress flex-grow-1" style="height:6px;">
                                            <div class="progress-bar" style="width: {{ $row['percent'] }}%"></div>
                                        </div>
                                        <span class="small text-muted cd-tabular" style="width:36px;">{{ $row['percent'] }}%</span>
                                    </div>
                                </td>
                                <td class="text-center cd-tabular">{{ $row['active'] }} / {{ $row['total'] }}</td>
                                <td class="text-center">
                                    @if($row['overdue'] > 0)
                                        <span class="cd-soft-pill cd-soft-pill--danger">{{ $row['overdue'] }}</span>
                                    @else
                                        <span class="text-muted cd-tabular">0</span>
                                    @endif
                                </td>
                                <td class="text-end cd-tabular text-muted">{{ number_format($row['spent'], 1) }} / {{ $row['estimated'] > 0 ? number_format($row['estimated'], 1) : '—' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    <div class="col-lg-4">
        <div class="bg-white rounded shadow-sm p-3 p-md-4 mb-3">
            <h3 class="cd-section-title mb-1">Точность оценок</h3>
            <div class="cd-section-sub mb-3">Сравнение факта и плана</div>

            @if(($accuracy['sample'] ?? 0) === 0)
                <div class="text-muted small">Пока мало данных для сравнения</div>
            @else
                <div class="fs-2 fw-semibold cd-tabular mb-1">{{ $accuracy['avg_ratio'] }}%</div>
                <div class="cd-section-sub mb-3">средний факт к оценке · выборка {{ $accuracy['sample'] }}</div>
                <div class="d-flex gap-2 flex-wrap">
                    <span class="cd-soft-pill cd-soft-pill--success">В плане: {{ $accuracy['on_track'] }}</span>
                    <span class="cd-soft-pill cd-soft-pill--info">Меньше: {{ $accuracy['under'] }}</span>
                    <span class="cd-soft-pill cd-soft-pill--danger">Больше: {{ $accuracy['over'] }}</span>
                </div>
            @endif
        </div>

        @if(!empty($acts['visible']))
            <div class="bg-white rounded shadow-sm p-3 p-md-4">
                <h3 class="cd-section-title mb-1">Акты</h3>
                <div class="cd-section-sub mb-3">Документы выполненных работ</div>
                <div class="row g-2">
                    <div class="col-4">
                        <div class="border rounded p-2 text-center">
                            <div class="fw-semibold fs-5 cd-tabular">{{ $acts['total'] }}</div>
                            <div class="small text-muted">всего</div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="border rounded p-2 text-center">
                            <div class="fw-semibold fs-5 cd-tabular">{{ $acts['month_count'] }}</div>
                            <div class="small text-muted">за месяц</div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="border rounded p-2 text-center">
                            <div class="fw-semibold fs-5 cd-tabular">{{ $acts['month_hours'] }}</div>
                            <div class="small text-muted">часов</div>
                        </div>
                    </div>
                </div>
            </div>
        @endif
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-lg-6">
        <div class="bg-white rounded shadow-sm p-3 p-md-4 h-100">
            <h3 class="cd-section-title mb-1">Узкие места</h3>
            <div class="cd-section-sub mb-3">Статусы, где задачи «зависают»</div>

            @if(empty($bottlenecks))
                <div class="text-muted small">Узких мест не видно — хороший знак</div>
            @else
                <div class="table-responsive">
                    <table class="table table-sm mb-0 align-middle">
                        <thead>
                        <tr>
                            <th>Статус</th>
                            <th class="text-center">Задач</th>
                            <th class="text-end">Средний возраст</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($bottlenecks as $item)
                            <tr>
                                <td>{{ $item['label'] }}</td>
                                <td class="text-center"><span class="cd-soft-pill cd-soft-pill--neutral">{{ $item['count'] }}</span></td>
                                <td class="text-end cd-tabular text-muted">{{ $item['avg_days'] }} дн.</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    <div class="col-lg-6">
        <div class="bg-white rounded shadow-sm p-3 p-md-4 h-100">
            <h3 class="cd-section-title mb-1">Топ исполнителей по часам</h3>
            <div class="cd-section-sub mb-3">За последние 30 дней</div>

            @if(collect($executors)->isEmpty())
                <div class="text-muted small">Нет данных трекинга за период</div>
            @else
                <div class="table-responsive">
                    <table class="table table-sm mb-0 align-middle">
                        <thead>
                        <tr>
                            <th>Сотрудник</th>
                            <th class="text-center">Задач</th>
                            <th class="text-end">Часы</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($executors as $row)
                            <tr>
                                <td class="fw-medium">{{ $row['name'] }}</td>
                                <td class="text-center cd-tabular">{{ $row['tasks'] }}</td>
                                <td class="text-end cd-tabular">{{ number_format($row['hours'], 1) }} ч</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</div>
