import React, { useEffect, useState } from 'react';
import { api, bootApp, getConfig, setWindowUnreadTitle, updateSettings } from './api';
import { CallOverlay } from './components/CallOverlay';
import { InvitesView } from './components/InvitesView';
import { LoginView } from './components/LoginView';
import { MessengerView } from './components/MessengerView';
import { NavRail, type NavTab } from './components/NavRail';
import { ProjectsView } from './components/ProjectsView';
import { SettingsModal } from './components/SettingsModal';
import { TasksView } from './components/TasksView';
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
        setTab('invites');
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
    <div className="desktop-shell">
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

        {tab === 'projects' && capabilities.can_view_projects && (
          <ProjectsView
            onOpenProjectTasks={(projectId) => {
              setProjectFilter(projectId);
              setTab('tasks');
            }}
          />
        )}

        {tab === 'invites' && capabilities.can_manage_invites && <InvitesView />}
      </main>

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
            setUser(null);
          }}
        />
      )}
    </div>
  );
}

export default App;
