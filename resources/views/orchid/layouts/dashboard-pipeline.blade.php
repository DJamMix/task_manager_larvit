@php
    $pipeline = $pipeline ?? [];
    $max = max(1, collect($pipeline)->max('count') ?: 1);
@endphp

<div class="bg-white rounded shadow-sm p-3 p-md-4 mb-3">
    <div class="mb-3">
        <h3 class="cd-section-title">Пайплайн задач</h3>
        <div class="cd-section-sub">Где сейчас находятся задачи по этапам</div>
    </div>

    <div class="cd-pipeline-grid">
        @foreach($pipeline as $step)
            @php
                $count = (int) ($step['count'] ?? 0);
                $pct = (int) round(($count / $max) * 100);
            @endphp
            <div class="cd-pipeline-step {{ $count === 0 ? 'is-zero' : '' }}">
                <div class="cd-pipeline-step__label" title="{{ $step['label'] }}">{{ $step['label'] }}</div>
                <div class="cd-pipeline-step__value">{{ $count }}</div>
                <div class="progress" style="height: 5px;">
                    <div class="progress-bar" style="width: {{ $pct }}%"></div>
                </div>
            </div>
        @endforeach
    </div>
</div>
