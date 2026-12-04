import React from 'react';
import {
  CheckSquare,
  FolderKanban,
  Kanban,
  LayoutDashboard,
  MessageSquare,
  Moon,
  Settings,
  Shield,
  Sun,
} from 'lucide-react';
import type { Capabilities, User } from '../types';
import { Avatar } from './Avatar';
import { BrandLogo } from './BrandLogo';

export type NavTab = 'dashboard' | 'chats' | 'tasks' | 'tracker' | 'projects' | 'admin';

type NavRailProps = {
  activeTab: NavTab;
  onSelectTab: (tab: NavTab) => void;
  unreadTotal: number;
  theme: 'dark' | 'light';
  onToggleTheme: () => void;
  onOpenSettings: () => void;
  user: User;
  capabilities: Capabilities;
};

export const NavRail: React.FC<NavRailProps> = ({
  activeTab,
  onSelectTab,
  unreadTotal,
  theme,
  onToggleTheme,
  onOpenSettings,
  user,
  capabilities,
}) => {
  return (
    <aside className="nav-rail">
      <div style={{ marginBottom: 10 }} title="CrewDev TaskManager">
        <BrandLogo size={40} />
      </div>

      {!capabilities.is_guest_chat && (
        <button
          type="button"
          className={`rail-item ${activeTab === 'dashboard' ? 'active' : ''}`}
          onClick={() => onSelectTab('dashboard')}
          title="Дашборд"
        >
          <LayoutDashboard size={21} />
          <span>Обзор</span>
        </button>
      )}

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

      {capabilities.my_tasks && (
        <button
          type="button"
          className={`rail-item ${activeTab === 'tasks' ? 'active' : ''}`}
          onClick={() => onSelectTab('tasks')}
          title="Задачи (Ctrl+2)"
        >
          <CheckSquare size={21} />
          <span>Задачи</span>
        </button>
      )}

      {capabilities.my_tasks && (
        <button
          type="button"
          className={`rail-item ${activeTab === 'tracker' ? 'active' : ''}`}
          onClick={() => onSelectTab('tracker')}
          title="Доски, Спринты, Workflow"
        >
          <Kanban size={21} />
          <span>Доски</span>
        </button>
      )}

      {capabilities.can_view_projects && (
        <button
          type="button"
          className={`rail-item ${activeTab === 'projects' ? 'active' : ''}`}
          onClick={() => onSelectTab('projects')}
          title="Проекты (Ctrl+3)"
        >
          <FolderKanban size={21} />
          <span>Проекты</span>
        </button>
      )}

      {capabilities.can_manage_invites && (
        <button
          type="button"
          className={`rail-item ${activeTab === 'admin' ? 'active' : ''}`}
          onClick={() => onSelectTab('admin')}
          title="Администрирование и гости (Ctrl+4)"
        >
          <Shield size={21} />
          <span>Админ</span>
        </button>
      )}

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
