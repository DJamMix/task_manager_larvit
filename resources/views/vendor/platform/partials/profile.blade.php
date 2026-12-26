@php
    $user = Auth::user();
    $presenter = $user?->presenter();
    $image = ($user && method_exists($user, 'avatarUrl')) ? ($user->avatarUrl() ?: null) : $presenter?->image();
    $title = $presenter?->title() ?? ($user?->name ?? 'Профиль');
    $subtitle = $presenter?->subTitle() ?? '';
    $initials = method_exists($user, 'avatarInitials') ? $user->avatarInitials() : mb_strtoupper(mb_substr((string) $title, 0, 1));
    $avatarColor = method_exists($user, 'avatarColor') ? $user->avatarColor() : '#64748b';
@endphp

<div class="profile-container crewdev-profile">
    <a href="{{ route(config('platform.profile', 'platform.profile')) }}"
       class="crewdev-profile__user"
       title="{{ $title }}">
        @if($image)
            <img src="{{ $image }}"
                 alt="{{ $title }}"
                 class="crewdev-profile__avatar"
                 width="32"
                 height="32"
                 loading="lazy"
                 decoding="async"
                 onerror="this.hidden=true; if(this.nextElementSibling){this.nextElementSibling.hidden=false;}">
            <span class="crewdev-profile__avatar crewdev-profile__avatar--fallback"
                  style="--crewdev-avatar-bg: {{ $avatarColor }}"
                  hidden>
                {{ $initials }}
            </span>
        @else
            <span class="crewdev-profile__avatar crewdev-profile__avatar--fallback"
                  style="--crewdev-avatar-bg: {{ $avatarColor }}">
                {{ $initials }}
            </span>
        @endif

        <span class="crewdev-profile__meta">
            <span class="crewdev-profile__name">{{ $title }}</span>
            @if($subtitle !== '')
                <span class="crewdev-profile__sub">{{ $subtitle }}</span>
            @endif
        </span>
    </a>

    <div class="crewdev-profile__actions">
        <button type="button"
                class="crewdev-theme-toggle"
                id="crewdev-theme-toggle"
                title="Тёмная тема"
                aria-label="Переключить тему"
                aria-pressed="false"
                onclick="window.crewdevToggleTheme && window.crewdevToggleTheme(event)">
            <svg class="crewdev-theme-icon crewdev-theme-icon--moon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>
            </svg>
            <svg class="crewdev-theme-icon crewdev-theme-icon--sun" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="4"/>
                <path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/>
            </svg>
        </button>

        <div class="crewdev-profile__notify">
            <x-orchid-notification/>
        </div>
    </div>
</div>
