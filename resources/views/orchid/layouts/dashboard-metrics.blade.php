@php
    $m = $metrics ?? [];
    $val = static function (string $key, string $fallback = '0') use ($m): string {
        $raw = $m[$key] ?? $fallback;
        if (is_array($raw)) {
            $raw = $raw['value'] ?? $fallback;
        }
        return (string) $raw;
    };
    $num = static function (string $s): float {
        return (float) str_replace([',', ' '], ['.', ''], preg_replace('/[^\d.,\-]/u', '', $s) ?? '0');
    };

    $active = $val('active');
    $inProgress = $val('in_progress');
    $overdue = $val('overdue');
    $completedMonth = $val('completed_month');
    $waitingClient = $val('waiting_client');
    $waitingTeam = $val('waiting_team');
    $projects = $val('projects');
    $total = $val('total');
    $hoursWeek = $val('hours_week', '0.0 ч');
    $hoursMonth = $val('hours_month', '0.0 ч');
    $spentTotal = $val('spent_total', '0.0 ч');
    $estimateRatio = $val('estimate_ratio', '0%');
@endphp

<div class="cd-dash-kpi-primary" aria-label="Ключевые показатели">
    <div class="cd-kpi-card cd-kpi-card--lg {{ $num($active) == 0.0 ? 'is-zero' : '' }}">
        <span class="cd-kpi-card__label">Активные</span>
        <span class="cd-kpi-card__value">{{ $active }}</span>
        <span class="cd-kpi-card__sub cd-tabular">из {{ $total }} всего</span>
    </div>

    <div class="cd-kpi-card cd-kpi-card--lg {{ $num($inProgress) > 0 ? 'is-accent' : 'is-zero' }}">
        <span class="cd-kpi-card__label">В работе</span>
        <span class="cd-kpi-card__value">{{ $inProgress }}</span>
        <span class="cd-kpi-card__sub">в текущем спринте и очереди</span>
    </div>

    <div class="cd-kpi-card cd-kpi-card--lg {{ $num($overdue) > 0 ? 'is-danger' : 'is-zero' }}">
        <span class="cd-kpi-card__label">Просрочено</span>
        <span class="cd-kpi-card__value">{{ $overdue }}</span>
        <span class="cd-kpi-card__sub">{{ $num($overdue) > 0 ? 'требуют внимания' : 'нарушений сроков нет' }}</span>
    </div>

    <div class="cd-kpi-card cd-kpi-card--lg {{ $num($completedMonth) > 0 ? 'is-success' : 'is-zero' }}">
        <span class="cd-kpi-card__label">Закрыто за месяц</span>
        <span class="cd-kpi-card__value">{{ $completedMonth }}</span>
        <span class="cd-kpi-card__sub">выполненные задачи</span>
    </div>
</div>

<div class="cd-dash-kpi-secondary" aria-label="Дополнительные показатели">
    <div class="cd-kpi-card {{ $num($waitingClient) == 0.0 ? 'is-zero' : '' }}">
        <span class="cd-kpi-card__label">Ждут клиента</span>
        <span class="cd-kpi-card__value">{{ $waitingClient }}</span>
    </div>

    <div class="cd-kpi-card {{ $num($waitingTeam) == 0.0 ? 'is-zero' : '' }}">
        <span class="cd-kpi-card__label">Ждут команду</span>
        <span class="cd-kpi-card__value">{{ $waitingTeam }}</span>
    </div>

    <div class="cd-kpi-card {{ $num($projects) == 0.0 ? 'is-zero' : '' }}">
        <span class="cd-kpi-card__label">Проекты</span>
        <span class="cd-kpi-card__value">{{ $projects }}</span>
    </div>

    <div class="cd-kpi-card {{ $num($hoursWeek) == 0.0 ? 'is-zero' : '' }}">
        <span class="cd-kpi-card__label">Часы за неделю</span>
        <span class="cd-kpi-card__value">{{ $hoursWeek }}</span>
    </div>

    <div class="cd-kpi-card {{ $num($hoursMonth) == 0.0 ? 'is-zero' : '' }}">
        <span class="cd-kpi-card__label">Часы за месяц</span>
        <span class="cd-kpi-card__value">{{ $hoursMonth }}</span>
        <span class="cd-kpi-card__sub cd-tabular">всего {{ $spentTotal }}</span>
    </div>

    <div class="cd-kpi-card {{ $num($estimateRatio) == 0.0 ? 'is-zero' : '' }}">
        <span class="cd-kpi-card__label">Факт / оценка</span>
        <span class="cd-kpi-card__value">{{ $estimateRatio }}</span>
    </div>
</div>
