<div class="crewdev-aside-brand-wrap">
    <span class="crewdev-aside-brand" title="{{ config('app.name') }}">
        <span class="crewdev-brand-dot" aria-hidden="true"></span>
        <span>{{ config('app.name') }}</span>
    </span>
    @auth
        <button type="button"
                class="crewdev-aside-toggle"
                id="crewdev-aside-toggle"
                title="Свернуть меню"
                aria-label="Свернуть меню"
                aria-pressed="false"
                onclick="window.crewdevToggleAside && window.crewdevToggleAside(event)">
            <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.1" aria-hidden="true">
                <path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        </button>
    @endauth
</div>
@php
    $userTheme = 'light';
    if (auth()->check()) {
        try {
            $t = auth()->user()->uiPreference('theme', 'light');
            $userTheme = in_array($t, ['light', 'dark'], true) ? $t : 'light';
        } catch (\Throwable) {
            $userTheme = 'light';
        }
    }
@endphp
<script>
(function () {
    var THEME_KEY = 'crewdev.theme';
    var SERVER_THEME = @json($userTheme);

    function readTheme() {
        try {
            var stored = localStorage.getItem(THEME_KEY);
            if (stored === 'dark' || stored === 'light') return stored;
        } catch (e) {}
        return SERVER_THEME === 'dark' ? 'dark' : 'light';
    }

    function applyTheme(theme) {
        theme = theme === 'dark' ? 'dark' : 'light';
        var root = document.documentElement;
        root.setAttribute('data-theme', theme);
        root.setAttribute('data-bs-theme', theme);
        var btn = document.getElementById('crewdev-theme-toggle');
        if (btn) {
            var isDark = theme === 'dark';
            btn.setAttribute('aria-pressed', isDark ? 'true' : 'false');
            btn.title = isDark ? 'Светлая тема' : 'Тёмная тема';
            btn.setAttribute('aria-label', btn.title);
        }
    }

    function syncTheme() {
        applyTheme(readTheme());
    }

    window.crewdevToggleTheme = function (event) {
        if (event) {
            event.preventDefault();
            event.stopPropagation();
        }
        var current = document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
        var next = current === 'dark' ? 'light' : 'dark';
        try { localStorage.setItem(THEME_KEY, next); } catch (e) {}
        applyTheme(next);

        var ui = window.__crewdevUi || {};
        ui.theme = next;
        if (ui.prefsUrl && ui.csrf) {
            fetch(ui.prefsUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': ui.csrf,
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({ theme: next }),
                credentials: 'same-origin'
            }).catch(function () {});
        }
        return false;
    };

    syncTheme();
    if (!window.__crewdevThemeBound) {
        window.__crewdevThemeBound = true;
        document.addEventListener('DOMContentLoaded', syncTheme);
        document.addEventListener('turbo:load', syncTheme);
        document.addEventListener('turbo:render', syncTheme);
        document.addEventListener('turbo:before-render', function () {
            applyTheme(readTheme());
        });
    }
})();
</script>
@auth
@php
    $sidebarCollapsed = false;
    try {
        $sidebarCollapsed = (bool) auth()->user()->uiPreference('sidebar_collapsed', false);
    } catch (\Throwable) {
        $sidebarCollapsed = false;
    }
@endphp
<script>
window.__crewdevUi = window.__crewdevUi || {
    sidebarCollapsed: @json($sidebarCollapsed),
    theme: @json($userTheme),
    prefsUrl: @json(route('platform.ui.preferences', [], false)),
    csrf: @json(csrf_token())
};

(function () {
    var KEY = 'crewdev.aside.collapsed';
    var CLASS = 'crewdev-aside-collapsed';
    var scrollTimer = null;

    function readLocal() {
        try { return localStorage.getItem(KEY); } catch (e) { return null; }
    }

    function writeLocal(collapsed) {
        try { localStorage.setItem(KEY, collapsed ? '1' : '0'); } catch (e) {}
    }

    function isIconEl(el) {
        if (!el || el.nodeType !== 1) return false;
        return el.matches('svg, i, img, .icon, [class*="bi"], .orchid-icon')
            || !!el.querySelector('svg, i, .icon, [class*="bi"]');
    }

    /** Orchid часто рендерит название текстовой нодой — оборачиваем, чтобы надёжно скрыть */
    function wrapNavLabels() {
        document.querySelectorAll('.aside a.nav-link').forEach(function (link) {
            if (link.dataset.crewdevLabeled === '1') return;
            link.dataset.crewdevLabeled = '1';

            Array.prototype.slice.call(link.childNodes).forEach(function (node) {
                if (node.nodeType === 3) {
                    var text = node.textContent.replace(/\s+/g, ' ');
                    if (!text.trim()) {
                        node.textContent = '';
                        return;
                    }
                    var span = document.createElement('span');
                    span.className = 'crewdev-nav-label';
                    span.textContent = text.trim();
                    link.replaceChild(span, node);
                    return;
                }
                if (node.nodeType === 1) {
                    if (node.classList.contains('badge')) return;
                    if (isIconEl(node)) return;
                    if (node.classList.contains('crewdev-nav-label')) return;
                    // обычный span/div с текстом без иконки внутри
                    if (!node.querySelector('svg, i, .icon, [class*="bi"]')) {
                        node.classList.add('crewdev-nav-label');
                    }
                }
            });
        });
    }

    function syncLinkTitles(collapsed) {
        document.querySelectorAll('.aside a.nav-link').forEach(function (link) {
            if (collapsed) {
                if (!link.dataset.crewdevTitleSaved) {
                    link.dataset.crewdevTitleSaved = '1';
                    link.dataset.crewdevTitleOrig = link.getAttribute('title') || '';
                }
                var labelEl = link.querySelector('.crewdev-nav-label');
                var label = labelEl
                    ? labelEl.textContent.replace(/\s+/g, ' ').trim()
                    : (link.textContent || '').replace(/\s+/g, ' ').trim();
                if (label) link.setAttribute('title', label);
            } else if (link.dataset.crewdevTitleSaved) {
                var orig = link.dataset.crewdevTitleOrig || '';
                if (orig) link.setAttribute('title', orig);
                else link.removeAttribute('title');
                delete link.dataset.crewdevTitleSaved;
                delete link.dataset.crewdevTitleOrig;
            }
        });
    }

    function bindScrollbar() {
        document.querySelectorAll('.aside .aside-collapse, .aside-collapse').forEach(function (el) {
            if (el.dataset.crewdevScrollBound === '1') return;
            el.dataset.crewdevScrollBound = '1';
            el.addEventListener('scroll', function () {
                el.classList.add('is-scrolling');
                clearTimeout(scrollTimer);
                scrollTimer = setTimeout(function () {
                    el.classList.remove('is-scrolling');
                }, 700);
            }, { passive: true });
        });
    }

    function apply(collapsed) {
        collapsed = !!collapsed;
        wrapNavLabels();
        document.documentElement.classList.toggle(CLASS, collapsed);
        if (document.body) document.body.classList.toggle(CLASS, collapsed);

        var btn = document.getElementById('crewdev-aside-toggle');
        if (btn) {
            btn.title = collapsed ? 'Развернуть меню' : 'Свернуть меню';
            btn.setAttribute('aria-label', btn.title);
            btn.setAttribute('aria-pressed', collapsed ? 'true' : 'false');
        }
        syncLinkTitles(collapsed);
        bindScrollbar();
    }

    function current() {
        return document.documentElement.classList.contains(CLASS)
            || !!(document.body && document.body.classList.contains(CLASS));
    }

    window.crewdevToggleAside = function (event) {
        if (event) {
            event.preventDefault();
            event.stopPropagation();
        }
        var next = !current();
        apply(next);
        writeLocal(next);

        var ui = window.__crewdevUi || {};
        if (ui.prefsUrl && ui.csrf) {
            fetch(ui.prefsUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': ui.csrf,
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({ sidebar_collapsed: next }),
                credentials: 'same-origin'
            }).catch(function () {});
        }
        return false;
    };

    function boot() {
        var stored = readLocal();
        var collapsed;
        if (stored === '1') collapsed = true;
        else if (stored === '0') collapsed = false;
        else collapsed = !!(window.__crewdevUi && window.__crewdevUi.sidebarCollapsed);
        apply(collapsed);
    }

    boot();
    document.addEventListener('DOMContentLoaded', boot);
    document.addEventListener('turbo:load', boot);
    document.addEventListener('turbo:render', boot);

    // Останавливаем фоновый поллинг /admin/api/notifications после истечения сессии (419/401)
    // и не дёргаем его на свёрнутых вкладках — защищает PHP-FPM и логи от шторма 419.
    function installNotificationPollGuard() {
        if (!window.axios || window.__crewdevNotifGuardInstalled) return;
        window.__crewdevNotifGuardInstalled = true;

        var isNotifUrl = function (url) {
            return typeof url === 'string' && url.indexOf('/api/notifications') !== -1;
        };

        window.axios.interceptors.request.use(function (config) {
            if (isNotifUrl(config && config.url)) {
                if (window.__crewdevSessionExpired || document.hidden) {
                    var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
                    if (controller) {
                        controller.abort();
                        config.signal = controller.signal;
                    } else {
                        return Promise.reject(new Error('Notification poll paused'));
                    }
                }
            }
            return config;
        });

        window.axios.interceptors.response.use(
            function (response) {
                return response;
            },
            function (error) {
                var status = error && error.response ? error.response.status : 0;
                var url = error && error.config ? error.config.url : '';
                if (isNotifUrl(url) && (status === 419 || status === 401)) {
                    window.__crewdevSessionExpired = true;
                    document.querySelectorAll('[data-controller~="notification"]').forEach(function (el) {
                        var list = (el.getAttribute('data-controller') || '')
                            .split(/\s+/)
                            .filter(function (c) { return c && c !== 'notification'; });
                        if (list.length) el.setAttribute('data-controller', list.join(' '));
                        else el.removeAttribute('data-controller');
                    });
                }
                return Promise.reject(error);
            }
        );
    }

    installNotificationPollGuard();
    document.addEventListener('DOMContentLoaded', installNotificationPollGuard);
    document.addEventListener('turbo:load', installNotificationPollGuard);
})();
</script>
@endauth
