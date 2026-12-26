@php $stats = $project_stats ?? []; @endphp
<div class="row g-2 g-md-3 mb-3">
    <div class="col-6 col-md-3">
        <div class="cd-kpi-card h-100">
            <span class="cd-kpi-card__label">Всего задач</span>
            <span class="cd-kpi-card__value">{{ $stats['total'] ?? 0 }}</span>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="cd-kpi-card h-100">
            <span class="cd-kpi-card__label">В работе</span>
            <span class="cd-kpi-card__value">{{ $stats['active'] ?? 0 }}</span>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="cd-kpi-card h-100">
            <span class="cd-kpi-card__label">Готово</span>
            <span class="cd-kpi-card__value">{{ $stats['done'] ?? 0 }}</span>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="cd-kpi-card h-100">
            <span class="cd-kpi-card__label">Прогресс</span>
            <span class="cd-kpi-card__value">{{ $stats['percent'] ?? 0 }}%</span>
            <div class="progress" style="height: 5px;">
                <div class="progress-bar" style="width: {{ $stats['percent'] ?? 0 }}%"></div>
            </div>
        </div>
    </div>
</div>
