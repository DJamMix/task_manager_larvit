@php
    /** @var array|null $newAgentToken */
    /** @var list<array<string, mixed>> $agentTokens */
    /** @var array<string, array{label: string, description: string, default: bool, group: string}> $availableAbilities */
    $newAgentToken = $newAgentToken ?? null;
    $agentTokens = $agentTokens ?? [];
    $availableAbilities = $availableAbilities ?? [];
    $mcpUrl = $mcpUrl ?? url('/api/mcp');
    $apiUrl = $apiUrl ?? url('/api/v1');
    $openApiUrl = $openApiUrl ?? url('/api/v1/openapi.json');
@endphp

<div class="bg-white rounded shadow-sm p-4 mb-3">
    <div class="d-flex flex-column flex-md-row align-items-md-start justify-content-between gap-3 mb-3">
        <div style="min-width: 0;">
            <h5 class="mb-1">API-токены для AI-агентов и MCP</h5>
            <p class="text-muted small mb-0">
                Выпишите персональный токен и передайте его вашему AI-агенту (Claude Code, Cursor, Antigravity, VS Code и др.).
                Агент сможет действовать только в пределах <strong>ваших прав в таск-менеджере ∩ выбранных scopes</strong>.
            </p>
        </div>
        <div class="d-flex gap-2 align-items-center flex-shrink-0">
            @if(count($availableAbilities) > 0)
                <button
                    type="button"
                    class="btn btn-sm btn-primary text-nowrap"
                    data-bs-toggle="modal"
                    data-bs-target="#screen-modal-createAgentTokenModal"
                >
                    Выпустить AI-токен
                </button>
            @endif
            <a href="{{ $openApiUrl }}" target="_blank" class="btn btn-sm btn-outline-secondary text-nowrap">
                OpenAPI JSON
            </a>
        </div>
    </div>

    <div class="row g-2 mb-3">
        <div class="col-md-6">
            <div class="p-2 px-3 rounded border bg-light small d-flex align-items-center justify-content-between gap-2">
                <div class="text-truncate">
                    <span class="text-muted">MCP URL:</span>
                    <code class="ms-1">{{ $mcpUrl }}</code>
                </div>
                <button type="button" class="btn btn-sm btn-link p-0 text-decoration-none js-copy-btn" data-copy="{{ $mcpUrl }}">
                    Копировать
                </button>
            </div>
        </div>
        <div class="col-md-6">
            <div class="p-2 px-3 rounded border bg-light small d-flex align-items-center justify-content-between gap-2">
                <div class="text-truncate">
                    <span class="text-muted">REST API:</span>
                    <code class="ms-1">{{ $apiUrl }}</code>
                </div>
                <button type="button" class="btn btn-sm btn-link p-0 text-decoration-none js-copy-btn" data-copy="{{ $apiUrl }}">
                    Копировать
                </button>
            </div>
        </div>
    </div>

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
        <div class="alert alert-success border-success mb-4" role="alert">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <strong>Токен «{{ $newAgentToken['name'] }}» создан!</strong>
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
                    <pre class="bg-dark text-light rounded p-2 small mb-0" style="white-space: pre-wrap; word-break: break-all;"><code>{{ $mcpSnippet }}</code></pre>
                </div>
                <div class="col-lg-5">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="small fw-semibold">Быстрая проверка (REST)</span>
                        <button type="button" class="btn btn-sm btn-outline-success py-0 px-2 js-copy-btn" data-copy="{{ $curlSnippet }}">
                            Копировать curl
                        </button>
                    </div>
                    <pre class="bg-dark text-light rounded p-2 small mb-0" style="white-space: pre-wrap; word-break: break-all;"><code>{{ $curlSnippet }}</code></pre>
                    <div class="mt-2 small text-muted">
                        Выданные scopes:
                        @foreach($newAgentToken['abilities'] as $ab)
                            <span class="badge bg-light text-dark border me-1">{{ $ab }}</span>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if(count($agentTokens) === 0)
        <div class="text-center text-muted py-4 border rounded bg-light">
            <div class="mb-1 fw-semibold">Активных токенов для AI-агентов пока нет</div>
            <div class="small">Нажмите «Выпустить AI-токен», выберите нужные права (scopes) и срок действия.</div>
        </div>
    @else
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
                <thead>
                <tr class="text-muted small">
                    <th>Название</th>
                    <th>Права (scopes)</th>
                    <th>Последнее использование</th>
                    <th>Истекает</th>
                    <th class="text-end">Действие</th>
                </tr>
                </thead>
                <tbody>
                @foreach($agentTokens as $tok)
                    <tr class="{{ $tok['expired'] ? 'opacity-50' : '' }}">
                        <td>
                            <div class="fw-semibold">{{ $tok['name'] }}</div>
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
                                formaction="{{ route('platform.profile', ['method' => 'revokeAgentToken', 'token_id' => $tok['id']]) }}"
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

    @if(count($availableAbilities) > 0)
        <div class="mt-3 pt-3 border-top small text-muted">
            <strong>Что умеет MCP-сервер:</strong>
            <code>get_context</code>, <code>get_my_summary</code>, <code>list_tasks</code>, <code>get_task</code> (по id или ключу <code>PHP-42</code>),
            <code>create_task</code>, <code>update_task</code>, <code>batch_update_status</code>, <code>add_comment</code>,
            <code>link_tasks</code>, <code>log_time</code>, <code>get_board</code>, <code>move_task_on_board</code>,
            <code>list_sprints</code>, <code>assign_task_to_sprint</code>
            @if(array_key_exists('chats:read', $availableAbilities))
                + опционально <code>list_chats</code>, <code>get_chat_messages</code>, <code>send_chat_message</code>
            @endif.
            Список инструментов автоматически фильтруется под права вашего аккаунта и выбранные scopes токена.
        </div>
    @endif
</div>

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
