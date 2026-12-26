@php
    /** @var array|null $newAgentToken */
    /** @var list<array<string, mixed>> $agentTokens */
    /** @var array<string, array{label: string, description: string, default: bool, group: string}> $availableAbilities */
    /** @var list<array{title: string, tools: list<array{name: string, scope: string, desc: string}>}> $toolGroups */
    $newAgentToken = $newAgentToken ?? null;
    $agentTokens = $agentTokens ?? [];
    $availableAbilities = $availableAbilities ?? [];
    $toolGroups = $toolGroups ?? [];
    $mcpUrl = $mcpUrl ?? url('/api/mcp');
    $apiUrl = $apiUrl ?? url('/api/v1');
    $openApiUrl = $openApiUrl ?? url('/api/v1/openapi.json');
@endphp

@if($newAgentToken)
    @php
        $mcpSnippet = json_encode([
            'mcpServers' => [
                'crewdev-tasks' => [
                    'url' => $mcpUrl,
                    'headers' => [
                        'Authorization' => 'Bearer ' . $newAgentToken['plain'],
                    ],
                ],
            ],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $curlSnippet = 'curl -H "Authorization: Bearer ' . $newAgentToken['plain'] . '" ' . $apiUrl . '/context';
    @endphp
    <div class="alert alert-success border-success shadow-sm mb-3 p-4" role="alert">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <strong>Токен «{{ $newAgentToken['name'] }}» создан</strong>
            <span class="badge bg-success">Показывается только один раз</span>
        </div>
        <p class="small mb-2">Скопируйте токен сейчас — после обновления страницы он больше не отобразится.</p>

        <div class="input-group input-group-sm mb-3">
            <input
                type="text"
                class="form-control font-monospace bg-white"
                readonly
                value="{{ $newAgentToken['plain'] }}"
                id="new-agent-token-value"
                style="color: var(--cd-text, #111827) !important; opacity: 1 !important; -webkit-text-fill-color: var(--cd-text, #111827);"
            >
            <button type="button" class="btn btn-success js-copy-btn" data-copy="{{ $newAgentToken['plain'] }}">
                Копировать токен
            </button>
        </div>

        <div class="row g-3">
            <div class="col-lg-7">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="small fw-semibold">Конфиг MCP (Claude Code / Cursor / Antigravity / VS Code)</span>
                    <button type="button" class="btn btn-sm btn-outline-success py-0 px-2 js-copy-btn" data-copy="{{ $mcpSnippet }}">
                        Копировать JSON
                    </button>
                </div>
                <pre class="bg-dark text-light rounded p-3 small mb-0" style="white-space: pre-wrap; word-break: break-all;"><code>{{ $mcpSnippet }}</code></pre>
            </div>
            <div class="col-lg-5">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="small fw-semibold">Быстрая проверка (REST)</span>
                    <button type="button" class="btn btn-sm btn-outline-success py-0 px-2 js-copy-btn" data-copy="{{ $curlSnippet }}">
                        Копировать curl
                    </button>
                </div>
                <pre class="bg-dark text-light rounded p-3 small mb-0" style="white-space: pre-wrap; word-break: break-all;"><code>{{ $curlSnippet }}</code></pre>
                <div class="mt-2 small text-muted">
                    Scopes:
                    @foreach($newAgentToken['abilities'] as $ab)
                        <span class="badge bg-light text-dark border me-1">{{ $ab }}</span>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
@endif

<div class="row g-3 mb-3">
    <div class="col-md-5">
        <div class="bg-white rounded shadow-sm p-3 h-100 border">
            <div class="text-muted small mb-1">MCP endpoint (Streamable HTTP)</div>
            <div class="d-flex align-items-center justify-content-between gap-2">
                <code class="text-truncate small">{{ $mcpUrl }}</code>
                <button type="button" class="btn btn-sm btn-link p-0 text-decoration-none flex-shrink-0 js-copy-btn" data-copy="{{ $mcpUrl }}">Копировать</button>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="bg-white rounded shadow-sm p-3 h-100 border">
            <div class="text-muted small mb-1">REST API v1</div>
            <div class="d-flex align-items-center justify-content-between gap-2">
                <code class="text-truncate small">{{ $apiUrl }}</code>
                <button type="button" class="btn btn-sm btn-link p-0 text-decoration-none flex-shrink-0 js-copy-btn" data-copy="{{ $apiUrl }}">Копировать</button>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="bg-white rounded shadow-sm p-3 h-100 border d-flex flex-column justify-content-between">
            <div class="text-muted small mb-1">Спецификация</div>
            <div class="d-flex align-items-center justify-content-between gap-2">
                <span class="small fw-semibold">OpenAPI 3.1</span>
                <a href="{{ $openApiUrl }}" target="_blank" class="btn btn-sm btn-outline-secondary py-0 px-2">Открыть</a>
            </div>
        </div>
    </div>
</div>

<div class="bg-white rounded shadow-sm p-4 mb-3">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div>
            <h5 class="mb-0">Мои токены</h5>
            <div class="text-muted small">Агент получает только пересечение <strong>ваших прав в Orchid ∩ выбранных scopes</strong>.</div>
        </div>
        <span class="badge bg-light text-dark border">{{ count($agentTokens) }} шт.</span>
    </div>

    @if(count($agentTokens) === 0)
        <div class="text-center text-muted py-4 border rounded bg-light">
            <div class="mb-1 fw-semibold">Активных токенов пока нет</div>
            <div class="small">Нажмите «Выпустить токен» в правом верхнем углу, выберите права (scopes) и срок действия.</div>
        </div>
    @else
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
                <thead>
                <tr class="text-muted small">
                    <th style="min-width: 170px;">Название</th>
                    <th>Права (scopes)</th>
                    <th style="min-width: 140px;">Использован</th>
                    <th style="min-width: 110px;">Истекает</th>
                    <th class="text-end" style="width: 110px;">Действие</th>
                </tr>
                </thead>
                <tbody>
                @foreach($agentTokens as $tok)
                    <tr class="{{ $tok['expired'] ? 'opacity-50' : '' }}">
                        <td>
                            <div class="fw-semibold text-nowrap">{{ $tok['name'] }}</div>
                            <div class="text-muted" style="font-size: 11px;">Создан {{ $tok['created_at'] }}</div>
                        </td>
                        <td>
                            @foreach($tok['abilities'] as $ab)
                                <span class="badge bg-light text-dark border me-1 mb-1" title="{{ $availableAbilities[$ab]['description'] ?? $ab }}">{{ $ab }}</span>
                            @endforeach
                        </td>
                        <td class="small text-muted">{{ $tok['last_used_at'] }}</td>
                        <td class="small">
                            @if($tok['expired'])
                                <span class="badge bg-danger">Истёк {{ $tok['expires_at'] }}</span>
                            @else
                                <span class="text-muted">{{ $tok['expires_at'] }}</span>
                            @endif
                        </td>
                        <td class="text-end">
                            <button
                                type="submit"
                                formnovalidate
                                data-controller="button"
                                data-turbo="true"
                                data-action="button#confirm"
                                data-button-confirm="Отозвать токен «{{ $tok['name'] }}»? Агент сразу потеряет доступ."
                                formaction="{{ route('platform.systems.ai_agents', ['method' => 'revokeAgentToken', 'token_id' => $tok['id']]) }}"
                                class="btn btn-sm btn-danger text-white"
                                style="border-width: 1px; border-style: solid; border-color: #dc3545;"
                            >
                                Отозвать
                            </button>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

@if(count($toolGroups) > 0)
    <div class="bg-white rounded shadow-sm p-4 mb-3">
        <h5 class="mb-1">Доступные инструменты MCP</h5>
        <p class="text-muted small mb-3">Список автоматически подстраивается под права вашего аккаунта. В контекст агента попадают только разрешённые ему инструменты.</p>

        @php
            $leftGroups = [];
            $rightGroups = [];
            $leftCount = 0;
            $rightCount = 0;
            foreach ($toolGroups as $group) {
                $cnt = count($group['tools']) + 1;
                if ($leftCount <= $rightCount) {
                    $leftGroups[] = $group;
                    $leftCount += $cnt;
                } else {
                    $rightGroups[] = $group;
                    $rightCount += $cnt;
                }
            }
        @endphp
        <div class="row g-3">
            <div class="col-lg-6 d-flex flex-column gap-3">
                @foreach($leftGroups as $group)
                    <div class="border rounded p-3 bg-light">
                        <div class="fw-semibold small mb-2">{{ $group['title'] }}</div>
                        <div class="d-flex flex-column gap-2">
                            @foreach($group['tools'] as $tool)
                                <div class="small">
                                    <div class="d-flex align-items-center justify-content-between gap-2">
                                        <code>{{ $tool['name'] }}</code>
                                        <span class="badge bg-white text-dark border" style="font-size: 10px;">{{ $tool['scope'] }}</span>
                                    </div>
                                    <div class="text-muted" style="font-size: 12px;">{{ $tool['desc'] }}</div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="col-lg-6 d-flex flex-column gap-3">
                @foreach($rightGroups as $group)
                    <div class="border rounded p-3 bg-light">
                        <div class="fw-semibold small mb-2">{{ $group['title'] }}</div>
                        <div class="d-flex flex-column gap-2">
                            @foreach($group['tools'] as $tool)
                                <div class="small">
                                    <div class="d-flex align-items-center justify-content-between gap-2">
                                        <code>{{ $tool['name'] }}</code>
                                        <span class="badge bg-white text-dark border" style="font-size: 10px;">{{ $tool['scope'] }}</span>
                                    </div>
                                    <div class="text-muted" style="font-size: 12px;">{{ $tool['desc'] }}</div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="mt-3 pt-3 border-top small text-muted">
            <strong class="me-1">Примеры запросов агенту:</strong>
            «Что у меня горит и просрочено?»,
            «Возьми задачу PHP-10 в работу и спиши 1.5 часа»,
            «Создай задачу в проекте таскменеджер в очереди PHP»
        </div>
    </div>
@endif

<script>
    (function () {
        if (window.__tmAgentCopyBound) return;
        window.__tmAgentCopyBound = true;
        document.addEventListener('click', function (e) {
            const btn = e.target.closest('.js-copy-btn');
            if (!btn) return;
            const text = btn.getAttribute('data-copy') || '';
            if (!text) return;
            const orig = btn.textContent;
            const done = () => {
                btn.textContent = 'Скопировано ✓';
                setTimeout(() => { btn.textContent = orig; }, 1600);
            };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(done).catch(() => {});
            } else {
                const ta = document.createElement('textarea');
                ta.value = text;
                ta.style.position = 'fixed';
                ta.style.opacity = '0';
                document.body.appendChild(ta);
                ta.select();
                try { document.execCommand('copy'); done(); } catch (_) {}
                ta.remove();
            }
        });
    })();
</script>
