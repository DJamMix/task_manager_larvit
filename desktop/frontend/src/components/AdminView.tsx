import React, { useCallback, useEffect, useState } from 'react';
import { LogIn, Plus, Search, Shield, UserPlus, X } from 'lucide-react';
import { api } from '../api';
import type { User } from '../types';
import { Avatar } from './Avatar';
import { InvitesView } from './InvitesView';

type AdminUserRow = User & {
  position?: string;
  role_names?: string[];
  projects?: string[];
};

type AdminViewProps = {
  currentUserId: number;
  onImpersonate: (token: string, user: User) => void;
};

export const AdminView: React.FC<AdminViewProps> = ({ currentUserId, onImpersonate }) => {
  const [subTab, setSubTab] = useState<'users' | 'invites'>('users');
  const [users, setUsers] = useState<AdminUserRow[]>([]);
  const [query, setQuery] = useState('');
  const [showCreate, setShowCreate] = useState(false);

  const [roles, setRoles] = useState<Array<{ slug: string; name: string; description: string }>>([]);
  const [projects, setProjects] = useState<Array<{ id: number; name: string }>>([]);

  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [roleSlug, setRoleSlug] = useState('client');
  const [position, setPosition] = useState('');
  const [projectIds, setProjectIds] = useState<number[]>([]);

  const loadUsers = useCallback(async (q = '') => {
    const qs = q.trim() ? `?q=${encodeURIComponent(q.trim())}` : '';
    const res = await api<{ users: AdminUserRow[] }>(`/users${qs}`);
    setUsers(res.users || []);
  }, []);

  useEffect(() => {
    if (subTab === 'users') {
      void loadUsers(query);
    }
  }, [subTab, loadUsers]);

  const openCreate = async () => {
    setShowCreate(true);
    const meta = await api<{
      roles: Array<{ slug: string; name: string; description: string }>;
      projects: Array<{ id: number; name: string }>;
    }>('/users/meta');
    setRoles(meta.roles || []);
    setProjects(meta.projects || []);
  };

  const handleCreate = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      await api('/users', {
        method: 'POST',
        body: {
          name: name.trim(),
          email: email.trim(),
          password,
          role_slug: roleSlug,
          position: position.trim() || undefined,
          project_ids: projectIds,
        },
      });
      setShowCreate(false);
      setName('');
      setEmail('');
      setPassword('');
      setPosition('');
      setProjectIds([]);
      await loadUsers(query);
    } catch (err: any) {
      alert(err?.message || 'Не удалось создать пользователя');
    }
  };

  const handleImpersonate = async (u: AdminUserRow) => {
    if (!window.confirm(`Войти в систему под пользователем ${u.display_name || u.name}?`)) return;
    try {
      const res = await api<{ token: string; user: User }>(`/users/${u.id}/impersonate`, {
        method: 'POST',
      });
      onImpersonate(res.token, res.user);
    } catch (err: any) {
      alert(err?.message || 'Не удалось войти под пользователем');
    }
  };

  return (
    <div className="chat-stage" style={{ display: 'flex', flexDirection: 'column', height: '100%' }}>
      <div
        style={{
          padding: '12px 24px',
          background: 'var(--bg-sidebar)',
          borderBottom: '1px solid var(--border)',
          display: 'flex',
          alignItems: 'center',
          gap: 10,
        }}
      >
        <Shield size={20} color="var(--accent)" />
        <h2 style={{ margin: 0, fontSize: 18, marginRight: 16 }}>Администрирование</h2>
        <button
          type="button"
          className={`filter-pill ${subTab === 'users' ? 'active' : ''}`}
          onClick={() => setSubTab('users')}
        >
          Пользователи и клиенты
        </button>
        <button
          type="button"
          className={`filter-pill ${subTab === 'invites' ? 'active' : ''}`}
          onClick={() => setSubTab('invites')}
        >
          Приглашения (30 мин)
        </button>
      </div>

      {subTab === 'invites' ? (
        <InvitesView />
      ) : (
        <div style={{ flex: 1, overflowY: 'auto', padding: 24 }}>
          <div style={{ maxWidth: 940, width: '100%', margin: '0 auto' }}>
            <div style={{ display: 'flex', gap: 10, marginBottom: 16 }}>
              <div className="search-input-wrap" style={{ flex: 1 }}>
                <Search size={15} />
                <input
                  className="search-input"
                  placeholder="Поиск по имени, email или должности..."
                  value={query}
                  onChange={(e) => {
                    setQuery(e.target.value);
                    void loadUsers(e.target.value);
                  }}
                />
              </div>
              <button type="button" className="btn btn-primary" onClick={openCreate}>
                <UserPlus size={16} />
                <span>Создать аккаунт / клиента</span>
              </button>
            </div>

            <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
              {users.map((u) => (
                <div
                  key={u.id}
                  style={{
                    display: 'flex',
                    alignItems: 'center',
                    gap: 12,
                    padding: '12px 14px',
                    borderRadius: 12,
                    background: 'var(--bg-sidebar)',
                    border: '1px solid var(--border)',
                  }}
                >
                  <Avatar url={u.avatar_url} initials={u.initials} color={u.color} size={40} />
                  <div style={{ flex: 1, minWidth: 0 }}>
                    <div style={{ display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap' }}>
                      <span style={{ fontWeight: 700, fontSize: 14 }}>{u.display_name || u.name}</span>
                      {(u.role_names || []).map((rn) => (
                        <span
                          key={rn}
                          className="status-badge"
                          style={{ background: 'var(--accent-soft)', color: 'var(--accent)' }}
                        >
                          {rn}
                        </span>
                      ))}
                      {u.position && (
                        <span style={{ fontSize: 12, color: 'var(--text-muted)' }}>{u.position}</span>
                      )}
                    </div>
                    <div style={{ fontSize: 12.5, color: 'var(--text-secondary)', marginTop: 2 }}>
                      {u.email}
                      {u.projects && u.projects.length > 0 && ` • Проекты: ${u.projects.join(', ')}`}
                    </div>
                  </div>

                  {u.id !== currentUserId && (
                    <button
                      type="button"
                      className="btn btn-soft"
                      onClick={() => handleImpersonate(u)}
                      title="Войти в систему под этим пользователем"
                    >
                      <LogIn size={14} />
                      <span>Войти как</span>
                    </button>
                  )}
                </div>
              ))}
            </div>
          </div>
        </div>
      )}

      {showCreate && (
        <div className="modal-backdrop" onClick={() => setShowCreate(false)}>
          <div className="modal-card" onClick={(e) => e.stopPropagation()}>
            <div className="modal-head">
              <h3>Новый аккаунт / клиент</h3>
              <button type="button" className="icon-btn" onClick={() => setShowCreate(false)}>
                <X size={18} />
              </button>
            </div>
            <form className="modal-body" onSubmit={handleCreate}>
              <div className="field">
                <label>Имя</label>
                <input className="input" value={name} onChange={(e) => setName(e.target.value)} required />
              </div>
              <div className="field">
                <label>Email</label>
                <input
                  className="input"
                  type="email"
                  value={email}
                  onChange={(e) => setEmail(e.target.value)}
                  required
                />
              </div>
              <div className="field">
                <label>Пароль (минимум 6 символов)</label>
                <input
                  className="input"
                  type="password"
                  value={password}
                  onChange={(e) => setPassword(e.target.value)}
                  required
                />
              </div>
              <div className="field">
                <label>Роль</label>
                <select className="input" value={roleSlug} onChange={(e) => setRoleSlug(e.target.value)}>
                  {roles.map((r) => (
                    <option key={r.slug} value={r.slug}>
                      {r.name}
                    </option>
                  ))}
                </select>
              </div>
              <div className="field">
                <label>Должность (необязательно)</label>
                <input className="input" value={position} onChange={(e) => setPosition(e.target.value)} />
              </div>
              {projects.length > 0 && (
                <div className="field">
                  <label>Доступ к проектам (для клиентов/контактов)</label>
                  <div style={{ maxHeight: 130, overflowY: 'auto', border: '1px solid var(--border)', borderRadius: 10, padding: 8 }}>
                    {projects.map((p) => {
                      const checked = projectIds.includes(p.id);
                      return (
                        <label
                          key={p.id}
                          style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 6, cursor: 'pointer', fontSize: 13 }}
                        >
                          <input
                            type="checkbox"
                            checked={checked}
                            onChange={() =>
                              setProjectIds((prev) =>
                                checked ? prev.filter((id) => id !== p.id) : [...prev, p.id],
                              )
                            }
                          />
                          <span>{p.name}</span>
                        </label>
                      );
                    })}
                  </div>
                </div>
              )}
              <button type="submit" className="btn btn-primary btn-block">
                <Plus size={15} />
                <span>Создать аккаунт</span>
              </button>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
