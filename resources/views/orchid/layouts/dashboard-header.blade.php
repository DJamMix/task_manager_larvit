@php
    $scope = $scope ?? ['role' => 'user'];
    $project = $activeProject ?? ($scope['project'] ?? null);
    $roleLabel = match ($scope['role'] ?? 'user') {
        'admin' => 'Админ / менеджер',
        'employee' => 'Сотрудник',
        'client' => 'Клиент',
        'contact' => 'Контакт клиента',
        default => 'Пользователь',
    };
@endphp

<div class="cd-dash-hero">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div>
            <div class="cd-dash-hero__eyebrow">Рабочий стол</div>
            <h2 class="cd-dash-hero__title">Здравствуйте, {{ $user->name ?? 'коллега' }}</h2>
            <div class="cd-dash-hero__sub">
                Режим: <strong>{{ $roleLabel }}</strong>
                @if($project)
                    · проект <strong>{{ $project->name }}</strong>
                @else
                    · все доступные проекты
                @endif
            </div>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            @if(($scope['role'] ?? '') === 'admin')
                <span class="cd-dash-pill cd-dash-pill--accent">Полная аналитика</span>
            @endif
            <span class="cd-dash-pill cd-tabular">Обновлено {{ now()->format('d.m.Y H:i') }}</span>
        </div>
    </div>
</div>
