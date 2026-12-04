import React, { useEffect, useState } from 'react';
import {
  AlertTriangle,
  CheckSquare,
  FolderKanban,
  Inbox,
  LayoutDashboard,
  MessageSquare,
} from 'lucide-react';
import { api } from '../api';

type DashboardData = {
  stats: {
    my_active: number;
    my_inbox: number;
    overdue: number;
    all_active: number;
    unread_chats: number;
    projects: number;
  };
  by_status: Array<{ status: string; label: string; color: string; count: number }>;
  recent_tasks: Array<{
    id: number;
    key?: string;
    name: string;
    status_label: string;
    status_color: string;
    project?: string | null;
    executor?: string | null;
    end_label?: string | null;
  }>;
};

type DashboardViewProps = {
  onOpenChats: () => void;
  onOpenTasks: () => void;
  onOpenTask: (taskId: number) => void;
  onOpenProjects: () => void;
};

export const DashboardView: React.FC<DashboardViewProps> = ({
  onOpenChats,
  onOpenTasks,
  onOpenTask,
  onOpenProjects,
}) => {
  const [data, setData] = useState<DashboardData | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  const load = () => {
    setLoading(true);
    setError('');
    void api<DashboardData>('/dashboard')
      .then((res) => setData(res))
      .catch((err: any) => setError(err?.message || 'Не удалось загрузить дашборд'))
      .finally(() => setLoading(false));
  };

  useEffect(() => {
    load();
  }, []);

  if (loading) {
    return (
      <div className="chat-stage" style={{ padding: 24 }}>
        <div style={{ color: 'var(--text-muted)' }}>Загрузка дашборда...</div>
      </div>
    );
  }

  if (error || !data) {
    return (
      <div className="chat-stage" style={{ padding: 24 }}>
        <div style={{ maxWidth: 480, padding: 18, borderRadius: 12, background: 'var(--bg-sidebar)', border: '1px solid var(--border)' }}>
          <div style={{ color: 'var(--danger)', fontWeight: 700, marginBottom: 8 }}>Ошибка загрузки дашборда</div>
          <div style={{ fontSize: 13.5, color: 'var(--text-secondary)', marginBottom: 14 }}>
            {error || 'Нет данных от сервера. Убедитесь, что серверное API обновлено.'}
          </div>
          <button type="button" className="btn btn-primary" onClick={load}>
            Повторить
          </button>
        </div>
      </div>
    );
  }

  const maxStatus = Math.max(1, ...data.by_status.map((s) => s.count));

  const cards = [
    { label: 'Мои задачи', value: data.stats.my_active, icon: CheckSquare, color: 'var(--accent)', onClick: onOpenTasks },
    { label: 'Входящие', value: data.stats.my_inbox, icon: Inbox, color: '#8b5cf6', onClick: onOpenTasks },
    { label: 'Просрочено', value: data.stats.overdue, icon: AlertTriangle, color: 'var(--danger)', onClick: onOpenTasks },
    { label: 'Непрочитано в чатах', value: data.stats.unread_chats, icon: MessageSquare, color: 'var(--success)', onClick: onOpenChats },
    { label: 'Проектов', value: data.stats.projects, icon: FolderKanban, color: '#f59e0b', onClick: onOpenProjects },
  ];

  return (
    <div className="chat-stage" style={{ padding: 24, overflowY: 'auto' }}>
      <div style={{ maxWidth: 980, width: '100%', margin: '0 auto' }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 18 }}>
          <LayoutDashboard size={22} color="var(--accent)" />
          <h2 style={{ margin: 0, fontSize: 20 }}>Дашборд</h2>
        </div>

        <div
          style={{
            display: 'grid',
            gridTemplateColumns: 'repeat(auto-fit, minmax(170px, 1fr))',
            gap: 12,
            marginBottom: 22,
          }}
        >
          {cards.map((c) => {
            const Icon = c.icon;
            return (
              <div
                key={c.label}
                onClick={c.onClick}
                style={{
                  padding: 16,
                  borderRadius: 12,
                  background: 'var(--bg-sidebar)',
                  border: '1px solid var(--border)',
                  cursor: 'pointer',
                }}
              >
                <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 10 }}>
                  <span style={{ fontSize: 12.5, color: 'var(--text-secondary)', fontWeight: 600 }}>
                    {c.label}
                  </span>
                  <Icon size={17} color={c.color} />
                </div>
                <div style={{ fontSize: 26, fontWeight: 800 }}>{c.value}</div>
              </div>
            );
          })}
        </div>

        <div style={{ display: 'grid', gridTemplateColumns: '1fr 1.4fr', gap: 16 }}>
          <div
            style={{
              padding: 18,
              borderRadius: 12,
              background: 'var(--bg-sidebar)',
              border: '1px solid var(--border)',
            }}
          >
            <h3 style={{ margin: '0 0 14px', fontSize: 15 }}>Задачи по статусам</h3>
            {data.by_status.length === 0 ? (
              <div style={{ color: 'var(--text-muted)', fontSize: 13 }}>Нет задач</div>
            ) : (
              <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
                {data.by_status.map((s) => (
                  <div key={s.status}>
                    <div style={{ display: 'flex', justifyContent: 'space-between', fontSize: 12.5, marginBottom: 4 }}>
                      <span>{s.label}</span>
                      <strong>{s.count}</strong>
                    </div>
                    <div style={{ height: 6, borderRadius: 999, background: 'var(--bg-surface)', overflow: 'hidden' }}>
                      <div
                        style={{
                          width: `${Math.round((s.count / maxStatus) * 100)}%`,
                          height: '100%',
                          background: s.color || 'var(--accent)',
                        }}
                      />
                    </div>
                  </div>
                ))}
              </div>
            )}
          </div>

          <div
            style={{
              padding: 18,
              borderRadius: 12,
              background: 'var(--bg-sidebar)',
              border: '1px solid var(--border)',
            }}
          >
            <h3 style={{ margin: '0 0 14px', fontSize: 15 }}>Последние задачи</h3>
            {data.recent_tasks.length === 0 ? (
              <div style={{ color: 'var(--text-muted)', fontSize: 13 }}>Нет задач</div>
            ) : (
              <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
                {data.recent_tasks.map((t) => (
                  <div
                    key={t.id}
                    onClick={() => onOpenTask(t.id)}
                    style={{
                      padding: '9px 12px',
                      borderRadius: 10,
                      background: 'var(--bg-surface)',
                      border: '1px solid var(--border)',
                      cursor: 'pointer',
                    }}
                  >
                    <div style={{ display: 'flex', justifyContent: 'space-between', gap: 8, marginBottom: 3 }}>
                      <span style={{ fontSize: 12, fontWeight: 700, color: 'var(--accent)' }}>
                        {t.key || `#${t.id}`}
                      </span>
                      <span
                        className="status-badge"
                        style={{
                          background: `${t.status_color}22`,
                          color: t.status_color,
                        }}
                      >
                        {t.status_label}
                      </span>
                    </div>
                    <div style={{ fontSize: 13.5, fontWeight: 600 }}>{t.name}</div>
                    <div style={{ fontSize: 11.5, color: 'var(--text-secondary)', marginTop: 3 }}>
                      {[t.project, t.executor, t.end_label].filter(Boolean).join(' • ')}
                    </div>
                  </div>
                ))}
              </div>
            )}
          </div>
        </div>
      </div>
    </div>
  );
};
