import React, { useState } from 'react';
import { LogOut, X } from 'lucide-react';
import { api, clearSession, getConfig, updateSettings } from '../api';
import type { AppConfig, User } from '../types';
import { Avatar } from './Avatar';

type SettingsModalProps = {
  user: User;
  onClose: () => void;
  onConfigUpdated: (cfg: AppConfig) => void;
  onLogout: () => void;
};

export const SettingsModal: React.FC<SettingsModalProps> = ({
  user,
  onClose,
  onConfigUpdated,
  onLogout,
}) => {
  const cfg = getConfig();
  const [serverUrl, setServerUrl] = useState(cfg.server_url);
  const [theme, setTheme] = useState<'dark' | 'light'>(cfg.theme);
  const [sound, setSound] = useState(cfg.sound_enabled);
  const [notifications, setNotifications] = useState(cfg.notifications_enabled);

  const handleSave = async (e: React.FormEvent) => {
    e.preventDefault();
    const updated = await updateSettings(serverUrl, theme, sound, notifications);
    onConfigUpdated(updated);
    onClose();
  };

  const handleLogout = async () => {
    try {
      await api('/logout', { method: 'POST' });
    } catch {
      /* ignore */
    }
    await clearSession();
    onLogout();
  };

  return (
    <div className="modal-backdrop" onClick={onClose}>
      <div className="modal-card" onClick={(e) => e.stopPropagation()}>
        <div className="modal-head">
          <h3>Настройки приложения</h3>
          <button type="button" className="icon-btn" onClick={onClose}>
            <X size={18} />
          </button>
        </div>

        <form className="modal-body" onSubmit={handleSave}>
          <div
            style={{
              display: 'flex',
              alignItems: 'center',
              gap: 12,
              padding: 12,
              borderRadius: 12,
              background: 'var(--bg-surface)',
              marginBottom: 16,
            }}
          >
            <Avatar url={user.avatar_url} initials={user.initials} color={user.color} size={46} />
            <div style={{ minWidth: 0, flex: 1 }}>
              <div style={{ fontWeight: 700, fontSize: 15 }}>{user.display_name || user.name}</div>
              <div style={{ fontSize: 12.5, color: 'var(--text-secondary)' }}>{user.email}</div>
            </div>
          </div>

          <div className="field">
            <label>Адрес сервера</label>
            <input
              className="input"
              value={serverUrl}
              onChange={(e) => setServerUrl(e.target.value)}
              required
            />
          </div>

          <div className="field">
            <label>Оформление</label>
            <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 8 }}>
              <button
                type="button"
                className={`btn ${theme === 'dark' ? 'btn-primary' : 'btn-soft'}`}
                onClick={() => setTheme('dark')}
              >
                Тёмная тема
              </button>
              <button
                type="button"
                className={`btn ${theme === 'light' ? 'btn-primary' : 'btn-soft'}`}
                onClick={() => setTheme('light')}
              >
                Светлая тема
              </button>
            </div>
          </div>

          <label style={{ display: 'flex', alignItems: 'center', gap: 10, margin: '14px 0', cursor: 'pointer' }}>
            <input type="checkbox" checked={sound} onChange={(e) => setSound(e.target.checked)} />
            <span style={{ fontSize: 13.5 }}>Звуковые уведомления о новых сообщениях</span>
          </label>

          <label style={{ display: 'flex', alignItems: 'center', gap: 10, margin: '10px 0 18px', cursor: 'pointer' }}>
            <input
              type="checkbox"
              checked={notifications}
              onChange={(e) => setNotifications(e.target.checked)}
            />
            <span style={{ fontSize: 13.5 }}>Системные уведомления рабочего стола</span>
          </label>

          <div style={{ display: 'flex', justifyContent: 'space-between', gap: 10 }}>
            <button type="button" className="btn btn-danger" onClick={handleLogout}>
              <LogOut size={15} />
              <span>Выйти</span>
            </button>
            <button type="submit" className="btn btn-primary">
              Сохранить
            </button>
          </div>
        </form>
      </div>
    </div>
  );
};
