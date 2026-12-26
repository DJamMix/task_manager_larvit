@php
    $stats = $inbox_stats ?? ['new' => 0, 'estimation' => 0, 'comments' => 0];
@endphp

<div class="row g-2 g-md-3 mb-3">
    <div class="col-12 col-md-4">
        <div class="cd-inbox-card cd-inbox-card--info">
            <div class="cd-inbox-card__label">Взять в работу</div>
            <div class="d-flex align-items-end justify-content-between">
                <div class="cd-inbox-card__value">{{ $stats['new'] }}</div>
                <span class="cd-inbox-pill cd-inbox-pill--info">Взять</span>
            </div>
            <div class="cd-inbox-card__hint">Задачи в статусе «Новая»</div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="cd-inbox-card cd-inbox-card--warning">
            <div class="cd-inbox-card__label">Нужна оценка</div>
            <div class="d-flex align-items-end justify-content-between">
                <div class="cd-inbox-card__value">{{ $stats['estimation'] }}</div>
                <span class="cd-inbox-pill cd-inbox-pill--warning">Оценка</span>
            </div>
            <div class="cd-inbox-card__hint">Клиент ждёт вашу оценку часов</div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="cd-inbox-card cd-inbox-card--neutral">
            <div class="cd-inbox-card__label">Комментарии</div>
            <div class="d-flex align-items-end justify-content-between">
                <div class="cd-inbox-card__value">{{ $stats['comments'] }}</div>
                <span class="cd-inbox-pill cd-inbox-pill--neutral">Сообщения</span>
            </div>
            <div class="cd-inbox-card__hint">Сообщения по вашим задачам</div>
        </div>
    </div>
</div>
