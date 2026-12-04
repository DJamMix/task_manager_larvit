import React, { useEffect, useState } from 'react';
import { bootApp, getConfig, updateSettings } from './api';
import { CallOverlay } from './components/CallOverlay';
import { LoginView } from './components/LoginView';
import { MessengerView } from './components/MessengerView';
import { NavRail, type NavTab } from './components/NavRail';
import { PortalView } from './components/PortalView';
import { SettingsModal } from './components/SettingsModal';
import { TasksView } from './components/TasksView';
import type { AppConfig, CallConnection, User } from './types';

export function App() {
  const [ready, setReady] = useState(false);
  const [user, setUser] = useState<User | null>(null);
  const [theme, setTheme] = useState<'dark' | 'light'>('dark');
  const [tab, setTab] = useState<NavTab>('chats');
  const [unreadTotal, setUnreadTotal] = useState(0);
  const [showSettings, setShowSettings] = useState(false);
  const [activeCall, setActiveCall] = useState<{ conn: CallConnection; title: string } | null>(
    null,
  );
  const [jumpTaskId, setJumpTaskId] = useState<number | null>(null);

  useEffect(() => {
    void bootApp().then(({ config, user: loadedUser }) => {
      setTheme(config.theme || 'dark');
      document.documentElement.setAttribute('data-theme', config.theme || 'dark');
      setUser(loadedUser && config.token ? loadedUser : null);
      setReady(true);
    });
  }, []);

  useEffect(() => {
    document.documentElement.setAttribute('data-theme', theme);
  }, [theme]);

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if ((e.ctrlKey || e.metaKey) && e.key === '1') {
        e.preventDefault();
        setTab('chats');
      } else if ((e.ctrlKey || e.metaKey) && e.key === '2') {
        e.preventDefault();
        setTab('tasks');
      } else if ((e.ctrlKey || e.metaKey) && e.key === '3') {
        e.preventDefault();
        setTab('portal');
      }
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, []);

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
    return <LoginView onSuccess={(u) => setUser(u)} />;
  }

  return (
    <div className="desktop-shell">
      <NavRail
        activeTab={tab}
        onSelectTab={setTab}
        unreadTotal={unreadTotal}
        theme={theme}
        onToggleTheme={toggleTheme}
        onOpenSettings={() => setShowSettings(true)}
        user={user}
      />

      <main style={{ flex: 1, minWidth: 0, height: '100%', display: 'flex' }}>
        <div style={{ display: tab === 'chats' ? 'flex' : 'none', flex: 1, minWidth: 0 }}>
          <MessengerView
            onUnreadChange={setUnreadTotal}
            onStartCall={(conn, title) => setActiveCall({ conn, title })}
            onOpenTask={(taskId) => {
              setJumpTaskId(taskId);
              setTab('tasks');
            }}
          />
        </div>

        {tab === 'tasks' && <TasksView initialTaskId={jumpTaskId} />}

        <div style={{ display: tab === 'portal' ? 'flex' : 'none', flex: 1, minWidth: 0 }}>
          <PortalView />
        </div>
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
