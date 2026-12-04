import React, { useCallback, useEffect, useState } from 'react';
import {
  CheckCircle2,
  Clock,
  Download,
  FileText,
  MessageSquare,
  Plus,
  Search,
  Send,
  X,
} from 'lucide-react';
import { api, downloadAttachment, proxiedMediaUrl, rewriteHtmlMedia } from '../api';
import type { Capabilities, CommentCard, PipelineStep, StatusAction, TaskCard } from '../types';
import { Avatar } from './Avatar';

function isImageFile(name: string, mime?: string): boolean {
  if (mime && mime.startsWith('image/')) return true;
  return /\.(png|jpe?g|gif|webp|bmp|svg)$/i.test(name);
}

type TasksViewProps = {
  capabilities: Capabilities;
  initialTaskId?: number | null;
  projectIdFilter?: number | null;
};

export const TasksView: React.FC<TasksViewProps> = ({
  capabilities,
  initialTaskId,
  projectIdFilter,
}) => {
  const [tasks, setTasks] = useState<TaskCard[]>([]);
  const [scope, setScope] = useState<'my' | 'inbox' | 'all' | 'completed'>('my');
  const [query, setQuery] = useState('');
  const [loading, setLoading] = useState(false);

  const [showCreate, setShowCreate] = useState(false);
  const [meta, setMeta] = useState<{
    projects: Array<{ id: number; name: string }>;
    categories: Array<{ id: number; name: string }>;
    executors: Array<{ id: number; name: string }>;
  }>({ projects: [], categories: [], executors: [] });
  const [newName, setNewName] = useState('');
  const [newDesc, setNewDesc] = useState('');
  const [newProjectId, setNewProjectId] = useState('');
  const [newExecutorId, setNewExecutorId] = useState('');

  const [selectedId, setSelectedId] = useState<number | null>(initialTaskId || null);
  const [detail, setDetail] = useState<TaskCard | null>(null);
  const [comments, setComments] = useState<CommentCard[]>([]);
  const [history, setHistory] = useState<CommentCard[]>([]);
  const [actions, setActions] = useState<StatusAction[]>([]);
  const [pipeline, setPipeline] = useState<PipelineStep[]>([]);
  const [canDiscuss, setCanDiscuss] = useState(false);
  const [subTab, setSubTab] = useState<'comments' | 'history'>('comments');
  const [commentText, setCommentText] = useState('');
  const [lightboxUrl, setLightboxUrl] = useState<string | null>(null);

  const loadTasks = useCallback(
    async (q = '', nextScope = scope) => {
      setLoading(true);
      try {
        const params = new URLSearchParams();
        params.set('scope', nextScope);
        if (q.trim()) params.set('q', q.trim());
        if (projectIdFilter) params.set('project_id', String(projectIdFilter));
        const res = await api<{ tasks: TaskCard[] }>(`/tasks?${params.toString()}`);
        setTasks(res.tasks || []);
      } finally {
        setLoading(false);
      }
    },
    [scope, projectIdFilter],
  );

  const openCreateModal = async () => {
    setShowCreate(true);
    const res = await api<{
      projects: Array<{ id: number; name: string }>;
      categories: Array<{ id: number; name: string }>;
      executors: Array<{ id: number; name: string }>;
    }>('/tasks/meta');
    setMeta(res);
    if (!newProjectId && res.projects[0]) {
      setNewProjectId(String(res.projects[0].id));
    }
  };

  const handleCreateTask = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!newName.trim() || !newProjectId) return;
    try {
      const res = await api<{ task: TaskCard }>('/tasks', {
        method: 'POST',
        body: {
          name: newName.trim(),
          description: newDesc.trim(),
          project_id: Number(newProjectId),
          executor_id: newExecutorId ? Number(newExecutorId) : undefined,
        },
      });
      setShowCreate(false);
      setNewName('');
      setNewDesc('');
      await loadTasks(query, scope);
      void openTask(res.task.id);
    } catch (err: any) {
      alert(err?.message || 'Не удалось создать задачу');
    }
  };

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
    try {
      await api(`/tasks/${detail.id}/status`, {
        method: 'POST',
        body: { status: act.to },
      });
      await openTask(detail.id);
      await loadTasks(query);
    } catch (err: any) {
      alert(err?.message || 'Не удалось сменить статус');
    }
  };

  const sendComment = async () => {
    if (!detail || !commentText.trim()) return;
    try {
      await api(`/tasks/${detail.id}/comments`, {
        method: 'POST',
        body: { text: commentText.trim() },
      });
      setCommentText('');
      await openTask(detail.id);
    } catch (err: any) {
      alert(err?.message || 'Не удалось отправить комментарий');
    }
  };

  return (
    <div className="workspace-pane">
      <section className="list-sidebar">
        <div className="sidebar-head">
          <h2>Задачи</h2>
          {capabilities.can_create_tasks && (
            <button type="button" className="icon-btn" onClick={openCreateModal} title="Создать задачу">
              <Plus size={18} />
            </button>
          )}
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
                void loadTasks(e.target.value, scope);
              }}
            />
          </div>
        </div>

        <div className="filter-tabs" style={{ flexWrap: 'wrap' }}>
          <button
            type="button"
            className={`filter-pill ${scope === 'my' ? 'active' : ''}`}
            onClick={() => {
              setScope('my');
              void loadTasks(query, 'my');
            }}
          >
            Мои
          </button>
          <button
            type="button"
            className={`filter-pill ${scope === 'inbox' ? 'active' : ''}`}
            onClick={() => {
              setScope('inbox');
              void loadTasks(query, 'inbox');
            }}
          >
            Входящие
          </button>
          {capabilities.can_create_tasks && (
            <button
              type="button"
              className={`filter-pill ${scope === 'all' ? 'active' : ''}`}
              onClick={() => {
                setScope('all');
                void loadTasks(query, 'all');
              }}
            >
              Все
            </button>
          )}
          <button
            type="button"
            className={`filter-pill ${scope === 'completed' ? 'active' : ''}`}
            onClick={() => {
              setScope('completed');
              void loadTasks(query, 'completed');
            }}
          >
            Архив
          </button>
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
              className="selectable rich-html"
              style={{
                padding: 16,
                borderRadius: 12,
                background: 'var(--bg-sidebar)',
                border: '1px solid var(--border)',
                marginBottom: 18,
                fontSize: 14,
              }}
              onClick={(e) => {
                const target = e.target as HTMLElement;
                if (target.tagName === 'IMG') {
                  setLightboxUrl((target as HTMLImageElement).src);
                }
              }}
              dangerouslySetInnerHTML={{
                __html: rewriteHtmlMedia(detail.description_html || detail.description || 'Описание отсутствует'),
              }}
            />

            {detail.attachments && detail.attachments.length > 0 && (
              <div style={{ marginBottom: 18 }}>
                <div style={{ fontSize: 13, fontWeight: 700, marginBottom: 8 }}>Вложения</div>
                <div className="att-gallery">
                  {detail.attachments
                    .filter((att) => isImageFile(att.name, att.mime))
                    .map((att) => {
                      const src = proxiedMediaUrl(att.url);
                      return (
                        <div key={att.id} className="att-thumb" onClick={() => setLightboxUrl(src)} title={att.name}>
                          <img src={src} alt={att.name} loading="lazy" />
                        </div>
                      );
                    })}
                </div>
                <div style={{ display: 'flex', flexWrap: 'wrap', gap: 8, marginTop: 8 }}>
                  {detail.attachments
                    .filter((att) => !isImageFile(att.name, att.mime))
                    .map((att) => (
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
                      className="selectable rich-html"
                      style={{ fontSize: 13.5 }}
                      onClick={(e) => {
                        const target = e.target as HTMLElement;
                        if (target.tagName === 'IMG') {
                          setLightboxUrl((target as HTMLImageElement).src);
                        }
                      }}
                      dangerouslySetInnerHTML={{ __html: rewriteHtmlMedia(c.html || c.text) }}
                    />
                    {c.attachments && c.attachments.length > 0 && (
                      <div className="att-gallery">
                        {c.attachments.map((att) =>
                          isImageFile(att.name) ? (
                            <div
                              key={att.id}
                              className="att-thumb"
                              onClick={() => setLightboxUrl(proxiedMediaUrl(att.url))}
                            >
                              <img src={proxiedMediaUrl(att.url)} alt={att.name} loading="lazy" />
                            </div>
                          ) : (
                            <button
                              key={att.id}
                              type="button"
                              className="btn btn-soft"
                              onClick={() => downloadAttachment(att.url, att.name)}
                            >
                              <FileText size={13} />
                              <span>{att.name}</span>
                              <Download size={12} />
                            </button>
                          ),
                        )}
                      </div>
                    )}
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

      {lightboxUrl && (
        <div className="modal-backdrop" onClick={() => setLightboxUrl(null)}>
          <img
            src={lightboxUrl}
            alt="Preview"
            style={{ maxWidth: '90vw', maxHeight: '90vh', borderRadius: 10 }}
          />
        </div>
      )}

      {showCreate && (
        <div className="modal-backdrop" onClick={() => setShowCreate(false)}>
          <div className="modal-card" onClick={(e) => e.stopPropagation()}>
            <div className="modal-head">
              <h3>Новая задача</h3>
              <button type="button" className="icon-btn" onClick={() => setShowCreate(false)}>
                <X size={18} />
              </button>
            </div>
            <form className="modal-body" onSubmit={handleCreateTask}>
              <div className="field">
                <label>Название</label>
                <input
                  className="input"
                  value={newName}
                  onChange={(e) => setNewName(e.target.value)}
                  placeholder="Краткая суть задачи"
                  required
                />
              </div>
              <div className="field">
                <label>Проект</label>
                <select
                  className="input"
                  value={newProjectId}
                  onChange={(e) => setNewProjectId(e.target.value)}
                  required
                >
                  {meta.projects.map((p) => (
                    <option key={p.id} value={p.id}>
                      {p.name}
                    </option>
                  ))}
                </select>
              </div>
              <div className="field">
                <label>Исполнитель</label>
                <select
                  className="input"
                  value={newExecutorId}
                  onChange={(e) => setNewExecutorId(e.target.value)}
                >
                  <option value="">Назначить на себя</option>
                  {meta.executors.map((u) => (
                    <option key={u.id} value={u.id}>
                      {u.name}
                    </option>
                  ))}
                </select>
              </div>
              <div className="field">
                <label>Описание</label>
                <textarea
                  className="composer-input"
                  rows={4}
                  style={{ width: '100%' }}
                  value={newDesc}
                  onChange={(e) => setNewDesc(e.target.value)}
                  placeholder="Детали, шаги, ссылки..."
                />
              </div>
              <button type="submit" className="btn btn-primary btn-block">
                Создать задачу
              </button>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
