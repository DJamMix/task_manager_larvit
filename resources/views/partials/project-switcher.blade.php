@php
    $projects = $availableProjects ?? collect();
    $currentId = $activeProjectId ?? null;
    $current = $activeProject ?? null;
    $switchUrl = route('platform.project-context.switch', [], false);
    $palette = ['#6366F1', '#3B82F6', '#10B981', '#F59E0B', '#8B5CF6', '#EC4899', '#06B6D4', '#F97316'];
@endphp

@if($projects->isNotEmpty())
    <div class="project-switcher" data-project-switcher>
        {{-- Развёрнутый вид --}}
        <div class="project-switcher__full px-3 pt-3 pb-2">
            <div class="d-flex align-items-center justify-content-between mb-1">
                <label class="form-label small mb-0 text-uppercase project-switcher__label">
                    Активный проект
                </label>
                @if($currentId)
                    <a href="{{ $switchUrl }}?project_id="
                       data-turbo="false"
                       class="project-switcher__reset"
                       title="Сбросить фильтр проекта">
                        сбросить
                    </a>
                @endif
            </div>

            <form method="GET" action="{{ $switchUrl }}" class="m-0">
                <select name="project_id"
                        class="form-select form-select-sm project-switcher__select"
                        onchange="this.form.submit()"
                        aria-label="Выбор активного проекта">
                    <option value="">Все проекты</option>
                    @foreach($projects as $project)
                        <option value="{{ $project->id }}" @selected((int) $currentId === (int) $project->id)>
                            {{ $project->name }}
                        </option>
                    @endforeach
                </select>
            </form>
        </div>

        {{-- Свёрнутый вид: кнопка → модалка --}}
        <div class="project-switcher__compact">
            <button type="button"
                    class="project-switcher__btn {{ $currentId ? 'is-active' : '' }}"
                    data-bs-toggle="modal"
                    data-bs-target="#crewdev-project-modal"
                    title="{{ $current?->name ? 'Проект: '.$current->name : 'Выбрать проект' }}"
                    aria-label="Выбрать активный проект">
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true">
                    <path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7z" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                @if($currentId)
                    <span class="project-switcher__dot" aria-hidden="true"></span>
                @endif
            </button>
        </div>
    </div>

    <div class="modal fade cd-proj-modal" id="crewdev-project-modal" tabindex="-1" aria-labelledby="crewdev-project-modal-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header cd-proj-modal__head">
                    <div class="cd-proj-modal__title-wrap">
                        <h5 class="modal-title cd-proj-modal__title" id="crewdev-project-modal-title">Активный проект</h5>
                        <span class="cd-proj-modal__count">{{ $projects->count() }}</span>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Закрыть"></button>
                </div>

                @if($projects->count() > 4)
                    <div class="cd-proj-modal__search-wrap">
                        <svg class="cd-proj-modal__search-ico" viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <circle cx="11" cy="11" r="7"/>
                            <path d="M20 20l-3.5-3.5" stroke-linecap="round"/>
                        </svg>
                        <input type="search"
                               id="crewdev-project-search"
                               class="cd-proj-modal__search"
                               placeholder="Найти проект…"
                               autocomplete="off"
                               aria-label="Поиск проекта">
                    </div>
                @endif

                <div class="modal-body p-0">
                    <div class="cd-proj-modal__list" id="crewdev-project-list">
                        <a href="{{ $switchUrl }}?project_id="
                           data-turbo="false"
                           class="cd-proj-item {{ !$currentId ? 'is-active' : '' }}"
                           data-project-all="1">
                            <span class="cd-proj-item__icon cd-proj-item__icon--all" aria-hidden="true">
                                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2">
                                    <rect x="3" y="3" width="7" height="7" rx="1.5"/>
                                    <rect x="14" y="3" width="7" height="7" rx="1.5"/>
                                    <rect x="3" y="14" width="7" height="7" rx="1.5"/>
                                    <rect x="14" y="14" width="7" height="7" rx="1.5"/>
                                </svg>
                            </span>
                            <span class="cd-proj-item__name">Все проекты</span>
                            @unless($currentId)
                                <svg class="cd-proj-item__check" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M20 6L9 17l-5-5"/>
                                </svg>
                            @endunless
                        </a>

                        <div class="cd-proj-modal__sep" id="crewdev-project-sep" aria-hidden="true"></div>

                        @foreach($projects as $project)
                            @php
                                $projName = trim((string) $project->name);
                                $projWords = preg_split('/\s+/u', $projName) ?: [];
                                $projMono = count($projWords) >= 2
                                    ? mb_strtoupper(mb_substr($projWords[0], 0, 1) . mb_substr($projWords[1], 0, 1))
                                    : mb_strtoupper(mb_substr($projName, 0, 2));
                                $projColor = $palette[((int) $project->id) % count($palette)];
                                $isSelected = (int) $currentId === (int) $project->id;
                            @endphp
                            <a href="{{ $switchUrl }}?project_id={{ $project->id }}"
                               data-turbo="false"
                               class="cd-proj-item {{ $isSelected ? 'is-active' : '' }}"
                               data-project-name="{{ mb_strtolower($projName) }}">
                                <span class="cd-proj-item__icon" style="--proj-c: {{ $projColor }}" aria-hidden="true">{{ $projMono }}</span>
                                <span class="cd-proj-item__name">{{ $project->name }}</span>
                                @if($isSelected)
                                    <svg class="cd-proj-item__check" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M20 6L9 17l-5-5"/>
                                    </svg>
                                @endif
                            </a>
                        @endforeach

                        <div class="cd-proj-modal__empty" id="crewdev-project-empty" hidden>
                            Ничего не найдено
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script>
    (function () {
        var existing = document.querySelectorAll('body > #crewdev-project-modal');
        var modal = document.getElementById('crewdev-project-modal');
        existing.forEach(function (el) {
            if (el !== modal) el.remove();
        });
        if (modal && modal.parentElement !== document.body) {
            document.body.appendChild(modal);
        }
        if (!modal || modal.dataset.cdBound === '1') return;
        modal.dataset.cdBound = '1';

        var search = modal.querySelector('#crewdev-project-search');
        var items = Array.prototype.slice.call(modal.querySelectorAll('.cd-proj-item[data-project-name]'));
        var sep = modal.querySelector('#crewdev-project-sep');
        var empty = modal.querySelector('#crewdev-project-empty');

        function applyFilter() {
            var q = (search ? search.value : '').trim().toLowerCase();
            var visible = 0;
            items.forEach(function (item) {
                var name = item.getAttribute('data-project-name') || '';
                var match = !q || name.indexOf(q) !== -1;
                item.hidden = !match;
                if (match) visible++;
            });
            if (sep) sep.hidden = !!q;
            if (empty) empty.hidden = visible > 0 || !q;
        }

        if (search) {
            search.addEventListener('input', applyFilter);
            modal.addEventListener('shown.bs.modal', function () {
                search.focus();
            });
            modal.addEventListener('hidden.bs.modal', function () {
                search.value = '';
                applyFilter();
            });
        }
    })();
    </script>
@endif
