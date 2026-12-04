import React, { useCallback, useEffect, useState } from 'react';
import {
  CheckCircle2,
  Clock,
  Download,
  FileText,
  MessageSquare,
  Search,
  Send,
} from 'lucide-react';
import { api, downloadAttachment } from '../api';
import type { CommentCard, PipelineStep, StatusAction, TaskCard } from '../types';
import { Avatar } from './Avatar';

type TasksViewProps = {
  initialTaskId?: number | null;
};

export const TasksView: React.FC<TasksViewProps> = ({ initialTaskId }) => {
  const [tasks, setTasks] = useState<TaskCard[]>([]);
  const [query, setQuery] = useState('');
  const [loading, setLoading] = useState(false);

  const [selectedId, setSelectedId] = useState<number | null>(initialTaskId || null);
  const [detail, setDetail] = useState<TaskCard | null>(null);
  const [comments, setComments] = useState<CommentCard[]>([]);
  const [history, setHistory] = useState<CommentCard[]>([]);
  const [actions, setActions] = useState<StatusAction[]>([]);
  const [pipeline, setPipeline] = useState<PipelineStep[]>([]);
  const [canDiscuss, setCanDiscuss] = useState(false);
  const [subTab, setSubTab] = useState<'comments' | 'history'>('comments');
  const [commentText, setCommentText] = useState('');

  const loadTasks = useCallback(async (q = '') => {
    setLoading(true);
    try {
      const qs = q.trim() ? `?q=${encodeURIComponent(q.trim())}` : '';
      const res = await api<{ tasks: TaskCard[] }>(`/tasks${qs}`);
      setTasks(res.tasks || []);
    } finally {
      setLoading(false);
    }
  }, []);

  const openTask = useCallback(async (id: number) => {
    setSelectedId(id);
    const res = await api<{
      task: TaskCard;
      comments: CommentCard[];
      history: CommentCard[];
      status_actions: StatusAction[];
      pipeline: PipelineStep[];
      can_discuss: boolean;
    }>(`/tasks/${id}`);
    setDetail(res.task);
    setComments(res.comments || []);
    setHistory(res.history || []);
    setActions(res.status_actions || []);
    setPipeline(res.pipeline || []);
    setCanDiscuss(Boolean(res.can_discuss));
  }, []);

  useEffect(() => {
    void loadTasks();
  }, [loadTasks]);

  useEffect(() => {
    if (initialTaskId) {
      void openTask(initialTaskId);
    }
  }, [initialTaskId, openTask]);

  const changeStatus = async (act: StatusAction) => {
    if (!detail) return;
    if (act.confirm && !window.confirm(act.confirm)) return;
    await api(`/tasks/${detail.id}/status`, {
      method: 'POST',
      body: { status: act.to },
    });
    await openTask(detail.id);
    await loadTasks(query);
  };

  const sendComment = async () => {
    if (!detail || !commentText.trim()) return;
    await api(`/tasks/${detail.id}/comments`, {
      method: 'POST',
      body: { body: commentText.trim() },
    });
    setCommentText('');
    await openTask(detail.id);
  };

  return (
    <div className="workspace-pane">
      <section className="list-sidebar">
        <div className="sidebar-head">
          <h2>Мои задачи</h2>
        </div>

        <div className="search-box">
          <div className="search-input-wrap">
            <Search size={15} />
            <input
              className="search-input"
              placeholder="Поиск по номеру или названию..."
              value={query}
              onChange={(e) => {
                setQuery(e.target.value);
                void loadTasks(e.target.value);
              }}
            />
          </div>
        </div>

        <div className="scroll-list">
          {loading && tasks.length === 0 && (
            <div style={{ padding: 20, textAlign: 'center', color: 'var(--text-muted)' }}>
              Загрузка задач...
            </div>
          )}

          {tasks.map((t) => (
            <div
              key={t.id}
              className={`task-card-row ${selectedId === t.id ? 'active' : ''}`}
              onClick={() => openTask(t.id)}
            >
              <div style={{ display: 'flex', justifyContent: 'space-between', gap: 8, marginBottom: 6 }}>
                <span style={{ fontSize: 12, fontWeight: 700, color: 'var(--accent)' }}>
                  {t.key || `#${t.id}`}
                </span>
                <span
                  className="status-badge"
                  style={{
                    background: `${t.status_color || '#3b82f6'}22`,
                    color: t.status_color || '#3b82f6',
                  }}
                >
                  {t.status_label}
                </span>
              </div>
              <div style={{ fontSize: 13.5, fontWeight: 600, marginBottom: 6 }}>{t.name}</div>
              <div style={{ display: 'flex', gap: 10, fontSize: 11.5, color: 'var(--text-secondary)' }}>
                {t.project && <span>{t.project}</span>}
                {t.end_label && (
                  <span style={{ display: 'inline-flex', alignItems: 'center', gap: 3 }}>
                    <Clock size={11} />
                    {t.end_label}
                  </span>
                )}
              </div>
            </div>
          ))}
        </div>
      </section>

      <section className="chat-stage" style={{ overflowY: 'auto', padding: 24 }}>
        {!detail ? (
          <div className="empty-state">
            <div className="empty-icon">
              <CheckCircle2 size={28} />
            </div>
            <div style={{ fontSize: 17, fontWeight: 700, color: 'var(--text)' }}>
              Выберите задачу
            </div>
            <div style={{ fontSize: 13.5 }}>
              Просматривайте описание, меняйте статус и общайтесь в комментариях.
            </div>
          </div>
        ) : (
          <div style={{ maxWidth: 820, width: '100%', margin: '0 auto' }}>
            <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 8 }}>
              <span style={{ fontSize: 13, fontWeight: 700, color: 'var(--accent)' }}>
                {detail.key || `#${detail.id}`}
              </span>
              <span
                className="status-badge"
                style={{
                  background: `${detail.status_color || '#3b82f6'}22`,
                  color: detail.status_color || '#3b82f6',
                }}
              >
                {detail.status_label}
              </span>
              {detail.project && (
                <span style={{ fontSize: 12.5, color: 'var(--text-secondary)' }}>
                  • {detail.project}
                </span>
              )}
            </div>

            <h1 style={{ fontSize: 22, margin: '0 0 14px' }}>{detail.name}</h1>

            {pipeline.length > 0 && (
              <div className="pipeline-bar">
                {pipeline.map((p) => (
                  <span key={p.value} className={`pipeline-step ${p.state}`}>
                    {p.label}
                  </span>
                ))}
              </div>
            )}

            {actions.length > 0 && (
              <div style={{ display: 'flex', flexWrap: 'wrap', gap: 8, marginBottom: 18 }}>
                {actions.map((a) => (
                  <button
                    key={a.to}
                    type="button"
                    className={`btn ${a.tone === 'next' ? 'btn-primary' : 'btn-soft'}`}
                    onClick={() => changeStatus(a)}
                  >
                    {a.label}
                  </button>
                ))}
              </div>
            )}

            <div
              className="selectable"
              style={{
                padding: 18,
                borderRadius: 14,
                background: 'var(--bg-sidebar)',
                border: '1px solid var(--border)',
                marginBottom: 18,
                fontSize: 14,
                lineHeight: 1.55,
              }}
              dangerouslySetInnerHTML={{
                __html: detail.description_html || detail.description || 'Описание отсутствует',
              }}
            />

            {detail.attachments && detail.attachments.length > 0 && (
              <div style={{ marginBottom: 18 }}>
                <div style={{ fontSize: 13, fontWeight: 700, marginBottom: 8 }}>Вложения</div>
                <div style={{ display: 'flex', flexWrap: 'wrap', gap: 8 }}>
                  {detail.attachments.map((att) => (
                    <button
                      key={att.id}
                      type="button"
                      className="btn btn-soft"
                      onClick={() => downloadAttachment(att.url, att.name)}
                    >
                      <FileText size={14} />
                      <span>{att.name}</span>
                      <Download size={13} />
                    </button>
                  ))}
                </div>
              </div>
            )}

            <div style={{ display: 'flex', gap: 8, marginBottom: 12 }}>
              <button
                type="button"
                className={`filter-pill ${subTab === 'comments' ? 'active' : ''}`}
                onClick={() => setSubTab('comments')}
              >
                <MessageSquare size={13} style={{ marginRight: 5, verticalAlign: -2 }} />
                Обсуждение ({comments.length})
              </button>
              <button
                type="button"
                className={`filter-pill ${subTab === 'history' ? 'active' : ''}`}
                onClick={() => setSubTab('history')}
              >
                История ({history.length})
              </button>
            </div>

            <div style={{ display: 'flex', flexDirection: 'column', gap: 10, marginBottom: 16 }}>
              {(subTab === 'comments' ? comments : history).map((c) => (
                <div
                  key={c.id}
                  style={{
                    display: 'flex',
                    gap: 10,
                    padding: 12,
                    borderRadius: 12,
                    background: 'var(--bg-sidebar)',
                    border: '1px solid var(--border)',
                  }}
                >
                  <Avatar initials={c.author.initials} color={c.author.color} size={32} />
                  <div style={{ flex: 1, minWidth: 0 }}>
                    <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: 4 }}>
                      <span style={{ fontWeight: 700, fontSize: 13 }}>{c.author.name}</span>
                      <span style={{ fontSize: 11, color: 'var(--text-muted)' }}>{c.created_label}</span>
                    </div>
                    <div
                      className="selectable"
                      style={{ fontSize: 13.5, lineHeight: 1.45 }}
                      dangerouslySetInnerHTML={{ __html: c.html || c.text }}
                    />
                  </div>
                </div>
              ))}
            </div>

            {canDiscuss && subTab === 'comments' && (
              <div style={{ display: 'flex', gap: 8 }}>
                <input
                  className="input"
                  placeholder="Написать комментарий..."
                  value={commentText}
                  onChange={(e) => setCommentText(e.target.value)}
                  onKeyDown={(e) => {
                    if (e.key === 'Enter') void sendComment();
                  }}
                />
                <button type="button" className="btn btn-primary" onClick={sendComment}>
                  <Send size={15} />
                </button>
              </div>
            )}
          </div>
        )}
      </section>
    </div>
  );
};
