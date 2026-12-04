import type { AppConfig, User } from './types';

declare global {
  interface Window {
    go?: {
      main?: {
        App?: {
          GetConfig: () => Promise<AppConfig>;
          SaveSession: (token: string, userJSON: string) => Promise<void>;
          ClearSession: () => Promise<void>;
          UpdateSettings: (
            serverURL: string,
            theme: string,
            soundEnabled: boolean,
            notificationsEnabled: boolean,
          ) => Promise<AppConfig>;
          OpenExternal: (url: string) => Promise<void>;
          DownloadFile: (url: string, suggestedName: string) => Promise<string>;
          WindowMinimize: () => Promise<void>;
          WindowToggleMaximise: () => Promise<void>;
          WindowClose: () => Promise<void>;
          SetWindowTitle: (title: string) => Promise<void>;
          NotifySystem: (title: string, body: string) => Promise<void>;
        };
      };
    };
  }
}

export const isWails = (): boolean => Boolean(window.go?.main?.App);

let currentConfig: AppConfig = {
  server_url: 'https://tasks.crewdev.ru',
  token: '',
  user_json: '',
  theme: 'dark',
  sound_enabled: true,
  notifications_enabled: true,
  minimize_to_tray: true,
};

let currentUser: User | null = null;

export async function bootApp(): Promise<{ config: AppConfig; user: User | null }> {
  if (window.go?.main?.App) {
    currentConfig = await window.go.main.App.GetConfig();
  } else {
    const raw = localStorage.getItem('crewdev_desktop_cfg');
    if (raw) {
      try {
        currentConfig = { ...currentConfig, ...JSON.parse(raw) };
      } catch {
        /* ignore */
      }
    }
  }
  if (currentConfig.user_json) {
    try {
      currentUser = JSON.parse(currentConfig.user_json) as User;
    } catch {
      currentUser = null;
    }
  }
  return { config: currentConfig, user: currentUser };
}

export function getConfig(): AppConfig {
  return currentConfig;
}

export function getUser(): User | null {
  return currentUser;
}

export async function saveSession(token: string, user: User): Promise<void> {
  currentConfig.token = token;
  currentConfig.user_json = JSON.stringify(user);
  currentUser = user;
  if (window.go?.main?.App) {
    await window.go.main.App.SaveSession(token, currentConfig.user_json);
  } else {
    localStorage.setItem('crewdev_desktop_cfg', JSON.stringify(currentConfig));
  }
}

export async function clearSession(): Promise<void> {
  currentConfig.token = '';
  currentConfig.user_json = '';
  currentUser = null;
  if (window.go?.main?.App) {
    await window.go.main.App.ClearSession();
  } else {
    localStorage.setItem('crewdev_desktop_cfg', JSON.stringify(currentConfig));
  }
}

export async function updateSettings(
  serverURL: string,
  theme: 'dark' | 'light',
  soundEnabled: boolean,
  notificationsEnabled: boolean,
): Promise<AppConfig> {
  if (window.go?.main?.App) {
    currentConfig = await window.go.main.App.UpdateSettings(
      serverURL,
      theme,
      soundEnabled,
      notificationsEnabled,
    );
  } else {
    currentConfig = {
      ...currentConfig,
      server_url: serverURL.replace(/\/+$/, ''),
      theme,
      sound_enabled: soundEnabled,
      notifications_enabled: notificationsEnabled,
    };
    localStorage.setItem('crewdev_desktop_cfg', JSON.stringify(currentConfig));
  }
  return currentConfig;
}

export class ApiError extends Error {
  status: number;
  constructor(status: number, message: string) {
    super(message);
    this.status = status;
  }
}

function apiUrl(path: string): string {
  const clean = path.startsWith('/') ? path : `/${path}`;
  if (isWails()) {
    return `/__proxy/api/mobile${clean}`;
  }
  return `${currentConfig.server_url}/api/mobile${clean}`;
}

export function proxiedMediaUrl(rawUrl: string): string {
  if (!rawUrl) return '';
  if (rawUrl.startsWith('blob:') || rawUrl.startsWith('data:')) return rawUrl;
  if (!isWails()) {
    return rawUrl.startsWith('http')
      ? rawUrl
      : `${currentConfig.server_url}${rawUrl.startsWith('/') ? '' : '/'}${rawUrl}`;
  }
  if (rawUrl.startsWith(currentConfig.server_url)) {
    return `/__proxy${rawUrl.slice(currentConfig.server_url.length)}`;
  }
  if (rawUrl.startsWith('/')) {
    return `/__proxy${rawUrl}`;
  }
  return rawUrl;
}

export function rewriteHtmlMedia(html: string): string {
  if (!html || !isWails()) return html;
  const base = currentConfig.server_url.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  return html
    .replace(new RegExp(`src=["']${base}(/[^"']+)["']`, 'gi'), 'src="/__proxy$1"')
    .replace(/src=["'](\/(?:storage|admin|api)[^"']+)["']/gi, 'src="/__proxy$1"');
}

export function portalBaseUrl(): string {
  if (isWails()) {
    return '/__portal/admin';
  }
  return `${currentConfig.server_url}/admin`;
}

export async function api<T = unknown>(
  path: string,
  options: {
    method?: string;
    body?: unknown;
    formData?: FormData;
  } = {},
): Promise<T> {
  const headers = new Headers();
  headers.set('Accept', 'application/json');
  if (currentConfig.token) {
    headers.set('Authorization', `Bearer ${currentConfig.token}`);
  }

  let body: BodyInit | undefined;
  if (options.formData) {
    body = options.formData;
  } else if (options.body !== undefined) {
    headers.set('Content-Type', 'application/json');
    body = JSON.stringify(options.body);
  }

  const res = await fetch(apiUrl(path), {
    method: options.method || 'GET',
    headers,
    body,
  });

  if (res.status === 401) {
    await clearSession();
    throw new ApiError(401, 'Сессия истекла. Войдите снова.');
  }

  const text = await res.text();
  let data: any = null;
  try {
    data = text ? JSON.parse(text) : null;
  } catch {
    data = { message: text };
  }

  if (!res.ok) {
    const firstErr = data?.errors
      ? (Object.values(data.errors as Record<string, string[]>)[0] || [])[0]
      : undefined;
    const msg = data?.message || data?.errors?.email?.[0] || firstErr || `Ошибка ${res.status}`;
    throw new ApiError(res.status, String(msg));
  }

  return data as T;
}

export async function downloadAttachment(url: string, name: string): Promise<void> {
  if (window.go?.main?.App) {
    await window.go.main.App.DownloadFile(url, name);
    return;
  }
  const a = document.createElement('a');
  a.href = proxiedMediaUrl(url);
  a.download = name;
  a.click();
}

export function playNotificationSound(): void {
  if (!currentConfig.sound_enabled) return;
  try {
    const ctx = new AudioContext();
    const osc = ctx.createOscillator();
    const gain = ctx.createGain();
    osc.type = 'sine';
    osc.frequency.setValueAtTime(660, ctx.currentTime);
    osc.frequency.exponentialRampToValueAtTime(880, ctx.currentTime + 0.08);
    gain.gain.setValueAtTime(0.08, ctx.currentTime);
    gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.22);
    osc.connect(gain);
    gain.connect(ctx.destination);
    osc.start();
    osc.stop(ctx.currentTime + 0.22);
  } catch {
    /* audio context blocked */
  }
}

export function notifyDesktop(title: string, body: string): void {
  if (!currentConfig.notifications_enabled) return;
  if (window.go?.main?.App?.NotifySystem) {
    void window.go.main.App.NotifySystem(title, body);
    return;
  }
  if ('Notification' in window && Notification.permission === 'granted') {
    new Notification(title, { body });
  } else if ('Notification' in window && Notification.permission === 'default') {
    void Notification.requestPermission();
  }
}

export function setWindowUnreadTitle(unread: number): void {
  const title = unread > 0 ? `(${unread}) CrewDev TaskManager` : 'CrewDev TaskManager';
  document.title = title;
  if (window.go?.main?.App?.SetWindowTitle) {
    void window.go.main.App.SetWindowTitle(title);
  }
}
