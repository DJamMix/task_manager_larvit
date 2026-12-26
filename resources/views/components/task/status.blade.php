@props(['status'])

@php
    $enum = \App\CoreLayer\Enums\TaskStatusEnum::tryFrom((string) $status);
    $color = $enum?->color() ?? '#6B7280';
    $label = $enum?->label() ?? (string) $status;
@endphp

<span class="cd-status-pill" style="--st: {{ $color }};">
    <span class="cd-status-pill__dot" aria-hidden="true"></span>
    <span class="cd-status-pill__label">{{ $label }}</span>
</span>
