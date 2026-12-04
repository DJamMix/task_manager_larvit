import React, { useEffect, useState } from 'react';
import { api, bootApp, getConfig, saveSession, setWindowUnreadTitle, updateSettings } from './api';
import { AdminView } from './components/AdminView';
import { CallOverlay } from './components/CallOverlay';
import { DashboardView } from './components/DashboardView';
import { LoginView } from './components/LoginView';
import { MessengerView } from './components/MessengerView';
import { NavRail, type NavTab } from './components/NavRail';
import { ProjectsView } from './components/ProjectsView';
import { SettingsModal } from './components/SettingsModal';
import { TasksView } from './components/TasksView';
import { TrackerView } from './components/TrackerView';
import type { AppConfig, CallConnection, Capabilities, User } from './types';

const defaultCapabilities: Capabilities = {
  chats: true,
  my_tasks: true,
  calls: true,
  can_create_chat: false,
  can_start_direct: true,
  can_manage_invites: false,
  can_view_projects: false,
  can_create_tasks: false,
  is_guest_chat: false,
};

export function App() {
  const [ready, setReady] = useState(false);
  const [user, setUser] = useState<User | null>(null);
  const [capabilities, setCapabilities] = useState<Capabilities>(defaultCapabilities);
  const [theme, setTheme] = useState<'dark' | 'light'>('dark');
  const [tab, setTab] = useState<NavTab>('chats');
  const [unreadTotal, setUnreadTotal] = useState(0);
  const [showSettings, setShowSettings] = useState(false);
  const [activeCall, setActiveCall] = useState<{ conn: CallConnection; title: string } | null>(
    null,
  );
  const [jumpTaskId, setJumpTaskId] = useState<number | null>(null);
  const [projectFilter, setProjectFilter] = useState<number | null>(null);
  const [adminBackup, setAdminBackup] = useState<{ token: string; user: User } | null>(null);

  const loadMe = async () => {
    try {
      const res = await api<{ user: User; capabilities: Capabilities }>('/me');
      setUser(res.user);
      setCapabilities({ ...defaultCapabilities, ...(res.capabilities || {}) });
    } catch {
      /* handled by api */
    }
  };

  useEffect(() => {
    if ('Notification' in window && Notification.permission === 'default') {
      void Notification.requestPermission();
    }
    void bootApp().then(async ({ config, user: loadedUser }) => {
      setTheme(config.theme || 'dark');
      document.documentElement.setAttribute('data-theme', config.theme || 'dark');
      if (loadedUser && config.token) {
        setUser(loadedUser);
        await loadMe();
      } else {
        setUser(null);
      }
      setReady(true);
    });
  }, []);

  useEffect(() => {
    document.documentElement.setAttribute('data-theme', theme);
  }, [theme]);

  useEffect(() => {
    setWindowUnreadTitle(unreadTotal);
  }, [unreadTotal]);

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if ((e.ctrlKey || e.metaKey) && e.key === '1') {
        e.preventDefault();
        setTab('chats');
      } else if ((e.ctrlKey || e.metaKey) && e.key === '2' && capabilities.my_tasks) {
        e.preventDefault();
        setTab('tasks');
      } else if ((e.ctrlKey || e.metaKey) && e.key === '3' && capabilities.can_view_projects) {
        e.preventDefault();
        setTab('projects');
      } else if ((e.ctrlKey || e.metaKey) && e.key === '4' && capabilities.can_manage_invites) {
        e.preventDefault();
        setTab('admin');
      }
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [capabilities]);

  const toggleTheme = async () => {
    const next = theme === 'dark' ? 'light' : 'dark';
    setTheme(next);
    const cfg = getConfig();
    await updateSettings(cfg.server_url, next, cfg.sound_enabled, cfg.notifications_enabled);
  };

  const handleImpersonate = async (targetToken: string, targetUser: User) => {
    const cfg = getConfig();
    if (!adminBackup && user && cfg.token) {
      setAdminBackup({ token: cfg.token, user });
    }
    await saveSession(targetToken, targetUser);
    setUser(targetUser);
    await loadMe();
    setTab('chats');
  };

  const handleRestoreAdmin = async () => {
    if (!adminBackup) return;
    await saveSession(adminBackup.token, adminBackup.user);
    setUser(adminBackup.user);
    setAdminBackup(null);
    await loadMe();
    setTab('admin');
  };

  if (!ready) {
    return null;
  }

  if (!user) {
    return (
      <LoginView
        onSuccess={async (u) => {
          setUser(u);
          await loadMe();
          setTab('chats');
        }}
      />
    );
  }

  return (
    <div className="desktop-shell" style={{ flexDirection: 'column' }}>
      {adminBackup && (
        <div
          style={{
            height: 36,
            padding: '0 16px',
            background: 'var(--accent)',
            color: '#fff',
            display: 'flex',
            alignItems: 'center',
            justifyContent: 'space-between',
            fontSize: 13,
            fontWeight: 600,
            flexShrink: 0,
          }}
        >
          <span>Режим просмотра от имени: {user.display_name || user.name}</span>
          <button
            type="button"
            onClick={handleRestoreAdmin}
            style={{
              border: 0,
              borderRadius: 6,
              padding: '4px 10px',
              background: 'rgba(255,255,255,0.2)',
              color: '#fff',
              cursor: 'pointer',
              fontWeight: 700,
              fontSize: 12,
            }}
          >
            Вернуться в админку
          </button>
        </div>
      )}

      <div style={{ flex: 1, minHeight: 0, display: 'flex' }}>
        <NavRail
          activeTab={tab}
          onSelectTab={(next) => {
            if (next === 'tasks') setProjectFilter(null);
            setTab(next);
          }}
          unreadTotal={unreadTotal}
          theme={theme}
          onToggleTheme={toggleTheme}
          onOpenSettings={() => setShowSettings(true)}
          user={user}
          capabilities={capabilities}
        />

        <main style={{ flex: 1, minWidth: 0, height: '100%', display: 'flex' }}>
          {tab === 'dashboard' && !capabilities.is_guest_chat && (
            <DashboardView
              onOpenChats={() => setTab('chats')}
              onOpenTasks={() => {
                setProjectFilter(null);
                setTab('tasks');
              }}
              onOpenTask={(taskId) => {
                setJumpTaskId(taskId);
                setTab('tasks');
              }}
              onOpenProjects={() => setTab('projects')}
            />
          )}

          <div style={{ display: tab === 'chats' ? 'flex' : 'none', flex: 1, minWidth: 0 }}>
            <MessengerView
              capabilities={capabilities}
              onUnreadChange={setUnreadTotal}
              onStartCall={(conn, title) => setActiveCall({ conn, title })}
              onOpenTask={(taskId) => {
                if (!capabilities.my_tasks) return;
                setJumpTaskId(taskId);
                setTab('tasks');
              }}
            />
          </div>

          {tab === 'tasks' && capabilities.my_tasks && (
            <TasksView
              capabilities={capabilities}
              initialTaskId={jumpTaskId}
              projectIdFilter={projectFilter}
            />
          )}

          {tab === 'tracker' && capabilities.my_tasks && (
            <TrackerView
              onOpenTask={(taskId) => {
                setJumpTaskId(taskId);
                setTab('tasks');
              }}
            />
          )}

          {tab === 'projects' && capabilities.can_view_projects && (
            <ProjectsView
              canCreateProjects={capabilities.can_create_tasks}
              onOpenProjectTasks={(projectId) => {
                setProjectFilter(projectId);
                setTab('tasks');
              }}
            />
          )}

          {tab === 'admin' && capabilities.can_manage_invites && (
            <AdminView currentUserId={user.id} onImpersonate={handleImpersonate} />
          )}
        </main>
      </div>

      {activeCall && (
        <CallOverlay
          call={activeCall.conn}
          chatTitle={activeCall.title}
          onClosed={() => setActiveCall(null)}
        />
      )}

      {showSettings && (
        <SettingsModal
          user={user}
          onClose={() => setShowSettings(false)}
          onConfigUpdated={(cfg: AppConfig) => setTheme(cfg.theme)}
          onLogout={() => {
            setShowSettings(false);
            setAdminBackup(null);
            setUser(null);
          }}
        />
      )}
    </div>
  );
}

export default App;
