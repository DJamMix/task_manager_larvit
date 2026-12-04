import React from 'react';
import {
  CheckSquare,
  Globe,
  MessageSquare,
  Moon,
  Settings,
  Sun,
} from 'lucide-react';
import type { User } from '../types';
import { Avatar } from './Avatar';

export type NavTab = 'chats' | 'tasks' | 'portal';

type NavRailProps = {
  activeTab: NavTab;
  onSelectTab: (tab: NavTab) => void;
  unreadTotal: number;
  theme: 'dark' | 'light';
  onToggleTheme: () => void;
  onOpenSettings: () => void;
  user: User;
};

export const NavRail: React.FC<NavRailProps> = ({
  activeTab,
  onSelectTab,
  unreadTotal,
  theme,
  onToggleTheme,
  onOpenSettings,
  user,
}) => {
  return (
    <aside className="nav-rail">
      <div className="rail-brand" title="CrewDev TaskManager">
        CD
      </div>

      <button
        type="button"
        className={`rail-item ${activeTab === 'chats' ? 'active' : ''}`}
        onClick={() => onSelectTab('chats')}
        title="Мессенджер (Ctrl+1)"
      >
        <MessageSquare size={21} />
        <span>Чаты</span>
        {unreadTotal > 0 && (
          <span className="rail-badge">{unreadTotal > 99 ? '99+' : unreadTotal}</span>
        )}
      </button>

      <button
        type="button"
        className={`rail-item ${activeTab === 'tasks' ? 'active' : ''}`}
        onClick={() => onSelectTab('tasks')}
        title="Мои задачи (Ctrl+2)"
      >
        <CheckSquare size={21} />
        <span>Задачи</span>
      </button>

      <button
        type="button"
        className={`rail-item ${activeTab === 'portal' ? 'active' : ''}`}
        onClick={() => onSelectTab('portal')}
        title="Веб-портал (Ctrl+3)"
      >
        <Globe size={21} />
        <span>Портал</span>
      </button>

      <div className="rail-spacer" />

      <button
        type="button"
        className="rail-item"
        onClick={onToggleTheme}
        title={theme === 'dark' ? 'Светлая тема' : 'Тёмная тема'}
      >
        {theme === 'dark' ? <Sun size={20} /> : <Moon size={20} />}
      </button>

      <button
        type="button"
        className="rail-item"
        onClick={onOpenSettings}
        title="Настройки"
      >
        <Settings size={20} />
      </button>

      <div
        style={{ marginTop: 6, cursor: 'pointer' }}
        onClick={onOpenSettings}
        title={user.display_name || user.name}
      >
        <Avatar
          url={user.avatar_url}
          initials={user.initials}
          color={user.color}
          size={38}
          online
        />
      </div>
    </aside>
  );
};
