@php
    $total = (int) ($stats['total'] ?? 0);
    $urgent = (int) ($stats['urgent'] ?? 0);
    $high = (int) ($stats['high_priority'] ?? 0);
    $inProgress = (int) ($stats['in_progress'] ?? 0);
    $overdue = (int) ($stats['overdue'] ?? 0);
    $completed = (int) ($stats['completed'] ?? 0);
@endphp

<div class="cd-kpi-grid" aria-label="Статистика задач">
    <a href="?" class="cd-kpi-card {{ $total === 0 ? 'is-zero' : '' }}">
        <span class="cd-kpi-card__label">Всего</span>
        <span class="cd-kpi-card__value">{{ $total }}</span>
    </a>

    <a href="?priority[]=blocker&priority[]=emergency" class="cd-kpi-card {{ $urgent > 0 ? 'is-danger' : 'is-zero' }}">
        <span class="cd-kpi-card__label">Срочные</span>
        <span class="cd-kpi-card__value">{{ $urgent }}</span>
    </a>

    <a href="?priority[]=high" class="cd-kpi-card {{ $high > 0 ? 'is-warning' : 'is-zero' }}">
        <span class="cd-kpi-card__label">Высокий</span>
        <span class="cd-kpi-card__value">{{ $high }}</span>
    </a>

    <a href="?filter[status]=in_progress" class="cd-kpi-card {{ $inProgress === 0 ? 'is-zero' : '' }}">
        <span class="cd-kpi-card__label">В работе</span>
        <span class="cd-kpi-card__value">{{ $inProgress }}</span>
    </a>

    <a href="?" class="cd-kpi-card {{ $overdue > 0 ? 'is-danger' : 'is-zero' }}">
        <span class="cd-kpi-card__label">Просрочено</span>
        <span class="cd-kpi-card__value">{{ $overdue }}</span>
    </a>

    <a href="?filter[status]=completed" class="cd-kpi-card {{ $completed === 0 ? 'is-zero' : '' }}">
        <span class="cd-kpi-card__label">Завершено</span>
        <span class="cd-kpi-card__value">{{ $completed }}</span>
    </a>
</div>
