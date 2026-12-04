import React, { useCallback, useEffect, useState } from 'react';
import { Bot, Copy, FileText, LogIn, Plus, Search, Shield, UserPlus, X } from 'lucide-react';
import { api } from '../api';
import type { User } from '../types';
import { Avatar } from './Avatar';
import { InvitesView } from './InvitesView';

type AdminUserRow = User & {
  position?: string;
  role_names?: string[];
  projects?: string[];
};

type RoleItem = {
  id: number;
  slug: string;
  name: string;
  users_count: number;
  permissions: string[];
};

type BotItem = {
  id: number;
  name: string;
  username: string;
  description: string;
  token_hint: string;
  is_active: boolean;
  webhook_url: string;
};

type ActItem = {
  id: number;
  number: string;
  date: string;
  project_name?: string | null;
  customer: string;
  executor: string;
  total_hours?: number | null;
  total_tasks?: number | null;
  status: string;
};

type AdminViewProps = {
  currentUserId: number;
  onImpersonate: (token: string, user: User) => void;
};

export const AdminView: React.FC<AdminViewProps> = ({ currentUserId, onImpersonate }) => {
  const [subTab, setSubTab] = useState<'users' | 'roles' | 'bots' | 'acts' | 'invites'>('users');
  const [error, setError] = useState('');

  // Users
  const [users, setUsers] = useState<AdminUserRow[]>([]);
  const [query, setQuery] = useState('');
  const [showCreate, setShowCreate] = useState(false);
  const [rolesMeta, setRolesMeta] = useState<Array<{ slug: string; name: string; description: string }>>([]);
  const [projectsMeta, setProjectsMeta] = useState<Array<{ id: number; name: string }>>([]);
  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [roleSlug, setRoleSlug] = useState('client');
  const [position, setPosition] = useState('');
  const [projectIds, setProjectIds] = useState<number[]>([]);

  // Roles, Bots, Acts
  const [roles, setRoles] = useState<RoleItem[]>([]);
  const [bots, setBots] = useState<BotItem[]>([]);
  const [botApiBase, setBotApiBase] = useState('');
  const [showCreateBot, setShowCreateBot] = useState(false);
  const [botName, setBotName] = useState('');
  const [botUsername, setBotUsername] = useState('');
  const [botWebhook, setBotWebhook] = useState('');
  const [createdBotToken, setCreatedBotToken] = useState('');
  const [acts, setActs] = useState<ActItem[]>([]);

  const loadUsers = useCallback(async (q = '') => {
    setError('');
    try {
      const qs = q.trim() ? `?q=${encodeURIComponent(q.trim())}` : '';
      const res = await api<{ users: AdminUserRow[] }>(`/users${qs}`);
      setUsers(res.users || []);
    } catch (err: any) {
      setError(err?.message || 'Не удалось загрузить пользователей');
    }
  }, []);

  useEffect(() => {
    setError('');
    if (subTab === 'users') {
      void loadUsers(query);
    } else if (subTab === 'roles') {
      void api<{ roles: RoleItem[] }>('/roles')
        .then((res) => setRoles(res.roles || []))
        .catch((err: any) => setError(err?.message || 'Не удалось загрузить роли'));
    } else if (subTab === 'bots') {
      void api<{ bots: BotItem[]; api_base: string }>('/bots')
        .then((res) => {
          setBots(res.bots || []);
          setBotApiBase(res.api_base || '');
        })
        .catch((err: any) => setError(err?.message || 'Не удалось загрузить ботов'));
    } else if (subTab === 'acts') {
      void api<{ acts: ActItem[] }>('/acts')
        .then((res) => setActs(res.acts || []))
        .catch((err: any) => setError(err?.message || 'Не удалось загрузить акты'));
    }
  }, [subTab]);

  const openCreate = async () => {
    setShowCreate(true);
    const meta = await api<{
      roles: Array<{ slug: string; name: string; description: string }>;
      projects: Array<{ id: number; name: string }>;
    }>('/users/meta');
    setRolesMeta(meta.roles || []);
    setProjectsMeta(meta.projects || []);
  };

  const handleCreateUser = async (e: React.FormEvent) => {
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
      const res = await api<{ token: string; user: User }>(`/users/${u.id}/impersonate`, { method: 'POST' });
      onImpersonate(res.token, res.user);
    } catch (err: any) {
      alert(err?.message || 'Не удалось войти под пользователем');
    }
  };

  const handleCreateBot = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      const res = await api<{ bot: BotItem; plain_token: string }>('/bots', {
        method: 'POST',
        body: {
          name: botName.trim(),
          username: botUsername.trim(),
          webhook_url: botWebhook.trim() || undefined,
        },
      });
      setCreatedBotToken(res.plain_token);
      setBotName('');
      setBotUsername('');
      setBotWebhook('');
      setShowCreateBot(false);
      const list = await api<{ bots: BotItem[]; api_base: string }>('/bots');
      setBots(list.bots || []);
    } catch (err: any) {
      alert(err?.message || 'Не удалось создать бота');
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
          gap: 8,
          flexWrap: 'wrap',
        }}
      >
        <Shield size={20} color="var(--accent)" />
        <h2 style={{ margin: 0, fontSize: 18, marginRight: 12 }}>Управление</h2>
        <button type="button" className={`filter-pill ${subTab === 'users' ? 'active' : ''}`} onClick={() => setSubTab('users')}>
          Пользователи
        </button>
        <button type="button" className={`filter-pill ${subTab === 'roles' ? 'active' : ''}`} onClick={() => setSubTab('roles')}>
          Роли
        </button>
        <button type="button" className={`filter-pill ${subTab === 'bots' ? 'active' : ''}`} onClick={() => setSubTab('bots')}>
          Боты и API
        </button>
        <button type="button" className={`filter-pill ${subTab === 'acts' ? 'active' : ''}`} onClick={() => setSubTab('acts')}>
          Акты
        </button>
        <button type="button" className={`filter-pill ${subTab === 'invites' ? 'active' : ''}`} onClick={() => setSubTab('invites')}>
          Приглашения
        </button>
      </div>

      {error && (
        <div style={{ padding: '12px 24px', color: 'var(--danger)', fontSize: 13.5 }}>
          {error}
        </div>
      )}

      {subTab === 'invites' ? (
        <InvitesView />
      ) : (
        <div style={{ flex: 1, overflowY: 'auto', padding: 24 }}>
          <div style={{ maxWidth: 940, width: '100%', margin: '0 auto' }}>
            {subTab === 'users' && (
              <>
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
                            <span key={rn} className="status-badge" style={{ background: 'var(--accent-soft)', color: 'var(--accent)' }}>
                              {rn}
                            </span>
                          ))}
                          {u.position && <span style={{ fontSize: 12, color: 'var(--text-muted)' }}>{u.position}</span>}
                        </div>
                        <div style={{ fontSize: 12.5, color: 'var(--text-secondary)', marginTop: 2 }}>
                          {u.email}
                          {u.projects && u.projects.length > 0 && ` • Проекты: ${u.projects.join(', ')}`}
                        </div>
                      </div>
                      {u.id !== currentUserId && (
                        <button type="button" className="btn btn-soft" onClick={() => handleImpersonate(u)}>
                          <LogIn size={14} />
                          <span>Войти как</span>
                        </button>
                      )}
                    </div>
                  ))}
                </div>
              </>
            )}

            {subTab === 'roles' && (
              <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
                {roles.map((r) => (
                  <div
                    key={r.id}
                    style={{
                      padding: 14,
                      borderRadius: 12,
                      background: 'var(--bg-sidebar)',
                      border: '1px solid var(--border)',
                    }}
                  >
                    <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: 6 }}>
                      <strong>{r.name} ({r.slug})</strong>
                      <span style={{ fontSize: 12.5, color: 'var(--text-secondary)' }}>Пользователей: {r.users_count}</span>
                    </div>
                    <div style={{ display: 'flex', flexWrap: 'wrap', gap: 6 }}>
                      {r.permissions.map((p) => (
                        <span key={p} style={{ fontSize: 11, padding: '2px 7px', borderRadius: 6, background: 'var(--bg-surface)', color: 'var(--text-secondary)' }}>
                          {p}
                        </span>
                      ))}
                    </div>
                  </div>
                ))}
              </div>
            )}

            {subTab === 'bots' && (
              <>
                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: 14 }}>
                  <div style={{ fontSize: 13, color: 'var(--text-secondary)' }}>
                    Bot API Base: <code className="selectable">{botApiBase || '/api/bot'}</code>
                  </div>
                  <button type="button" className="btn btn-primary" onClick={() => setShowCreateBot(true)}>
                    <Plus size={15} />
                    <span>Создать бота</span>
                  </button>
                </div>

                {createdBotToken && (
                  <div style={{ padding: 14, borderRadius: 12, background: 'rgba(79,174,78,0.14)', marginBottom: 14 }}>
                    <div style={{ fontWeight: 700, marginBottom: 6 }}>Токен нового бота (сохраните его сейчас):</div>
                    <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                      <code className="selectable" style={{ flex: 1 }}>{createdBotToken}</code>
                      <button type="button" className="btn btn-soft" onClick={() => void navigator.clipboard.writeText(createdBotToken)}>
                        <Copy size={14} />
                      </button>
                    </div>
                  </div>
                )}

                <div style={{ display: 'flex', flexDirection: 'column', gap: 8, marginBottom: 20 }}>
                  {bots.map((b) => (
                    <div
                      key={b.id}
                      style={{
                        display: 'flex',
                        alignItems: 'center',
                        justifyContent: 'space-between',
                        padding: 14,
                        borderRadius: 12,
                        background: 'var(--bg-sidebar)',
                        border: '1px solid var(--border)',
                      }}
                    >
                      <div>
                        <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                          <Bot size={16} color="var(--accent)" />
                          <strong>{b.name}</strong>
                          <span style={{ color: 'var(--text-secondary)', fontSize: 13 }}>@{b.username}</span>
                        </div>
                        <div style={{ fontSize: 12, color: 'var(--text-muted)', marginTop: 4 }}>
                          Токен: {b.token_hint} {b.webhook_url ? `• Webhook: ${b.webhook_url}` : ''}
                        </div>
                      </div>
                      <button
                        type="button"
                        className={`btn ${b.is_active ? 'btn-soft' : 'btn-danger'}`}
                        onClick={() =>
                          void api<{ is_active: boolean }>(`/bots/${b.id}/toggle`, { method: 'POST' }).then((res) =>
                            setBots((prev) => prev.map((x) => (x.id === b.id ? { ...x, is_active: res.is_active } : x))),
                          )
                        }
                      >
                        {b.is_active ? 'Активен' : 'Отключён'}
                      </button>
                    </div>
                  ))}
                </div>

                <div className="rich-html" style={{ padding: 16, borderRadius: 12, background: 'var(--bg-sidebar)', border: '1px solid var(--border)' }}>
                  <h4 style={{ marginTop: 0 }}>Быстрая справка Bot API</h4>
                  <pre>{`Authorization: Bearer <BOT_TOKEN>
GET  ${botApiBase}/getMe
GET  ${botApiBase}/getUpdates
POST ${botApiBase}/sendMessage   { "chat_id": 1, "text": "Привет!" }`}</pre>
                </div>
              </>
            )}

            {subTab === 'acts' && (
              <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
                {acts.map((a) => (
                  <div
                    key={a.id}
                    style={{
                      display: 'flex',
                      alignItems: 'center',
                      justifyContent: 'space-between',
                      padding: '12px 16px',
                      borderRadius: 12,
                      background: 'var(--bg-sidebar)',
                      border: '1px solid var(--border)',
                    }}
                  >
                    <div>
                      <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 4 }}>
                        <FileText size={15} color="var(--accent)" />
                        <strong>Акт № {a.number}</strong>
                        <span style={{ fontSize: 12, color: 'var(--text-muted)' }}>{a.date}</span>
                      </div>
                      <div style={{ fontSize: 12.5, color: 'var(--text-secondary)' }}>
                        {[a.project_name, a.customer && `Заказчик: ${a.customer}`, a.total_hours && `${a.total_hours} ч.`]
                          .filter(Boolean)
                          .join(' • ')}
                      </div>
                    </div>
                    {a.status && (
                      <span className="status-badge" style={{ background: 'var(--accent-soft)', color: 'var(--accent)' }}>
                        {a.status}
                      </span>
                    )}
                  </div>
                ))}
              </div>
            )}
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
            <form className="modal-body" onSubmit={handleCreateUser}>
              <div className="field">
                <label>Имя</label>
                <input className="input" value={name} onChange={(e) => setName(e.target.value)} required />
              </div>
              <div className="field">
                <label>Email</label>
                <input className="input" type="email" value={email} onChange={(e) => setEmail(e.target.value)} required />
              </div>
              <div className="field">
                <label>Пароль (минимум 6 символов)</label>
                <input className="input" type="password" value={password} onChange={(e) => setPassword(e.target.value)} required />
              </div>
              <div className="field">
                <label>Роль</label>
                <select className="input" value={roleSlug} onChange={(e) => setRoleSlug(e.target.value)}>
                  {rolesMeta.map((r) => (
                    <option key={r.slug} value={r.slug}>{r.name}</option>
                  ))}
                </select>
              </div>
              <div className="field">
                <label>Должность (необязательно)</label>
                <input className="input" value={position} onChange={(e) => setPosition(e.target.value)} />
              </div>
              {projectsMeta.length > 0 && (
                <div className="field">
                  <label>Доступ к проектам</label>
                  <div style={{ maxHeight: 130, overflowY: 'auto', border: '1px solid var(--border)', borderRadius: 10, padding: 8 }}>
                    {projectsMeta.map((p) => {
                      const checked = projectIds.includes(p.id);
                      return (
                        <label key={p.id} style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 6, cursor: 'pointer', fontSize: 13 }}>
                          <input
                            type="checkbox"
                            checked={checked}
                            onChange={() => setProjectIds((prev) => (checked ? prev.filter((id) => id !== p.id) : [...prev, p.id]))}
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

      {showCreateBot && (
        <div className="modal-backdrop" onClick={() => setShowCreateBot(false)}>
          <div className="modal-card" onClick={(e) => e.stopPropagation()}>
            <div className="modal-head">
              <h3>Создать бота</h3>
              <button type="button" className="icon-btn" onClick={() => setShowCreateBot(false)}>
                <X size={18} />
              </button>
            </div>
            <form className="modal-body" onSubmit={handleCreateBot}>
              <div className="field">
                <label>Имя бота</label>
                <input className="input" value={botName} onChange={(e) => setBotName(e.target.value)} required />
              </div>
              <div className="field">
                <label>Username (латиницей)</label>
                <input className="input" value={botUsername} onChange={(e) => setBotUsername(e.target.value)} required />
              </div>
              <div className="field">
                <label>Webhook URL (необязательно)</label>
                <input className="input" value={botWebhook} onChange={(e) => setBotWebhook(e.target.value)} />
              </div>
              <button type="submit" className="btn btn-primary btn-block">
                Создать бота
              </button>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
