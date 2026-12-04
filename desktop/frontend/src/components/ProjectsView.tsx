import React, { useCallback, useEffect, useState } from 'react';
import { FolderKanban, Plus, Trash2, X } from 'lucide-react';
import { api } from '../api';
import type { ProjectSummary } from '../types';

type ProjectsViewProps = {
  canCreateProjects: boolean;
  onOpenProjectTasks: (projectId: number) => void;
};

export const ProjectsView: React.FC<ProjectsViewProps> = ({
  canCreateProjects,
  onOpenProjectTasks,
}) => {
  const [subTab, setSubTab] = useState<'projects' | 'categories' | 'queues'>('projects');
  const [projects, setProjects] = useState<ProjectSummary[]>([]);
  const [categories, setCategories] = useState<Array<{ id: number; name: string; tasks_count?: number }>>([]);
  const [queues, setQueues] = useState<Array<{ id: number; key: string; name: string; description?: string }>>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  const [showNewProj, setShowNewProj] = useState(false);
  const [pName, setPName] = useState('');
  const [pCode, setPCode] = useState('');
  const [pDesc, setPDesc] = useState('');

  const [catName, setCatName] = useState('');
  const [qKey, setQKey] = useState('');
  const [qName, setQName] = useState('');

  const loadAll = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      if (subTab === 'projects') {
        const res = await api<{ projects: ProjectSummary[] }>('/projects');
        setProjects(res.projects || []);
      } else if (subTab === 'categories') {
        const res = await api<{ categories: Array<{ id: number; name: string; tasks_count?: number }> }>('/categories');
        setCategories(res.categories || []);
      } else {
        const res = await api<{ queues: Array<{ id: number; key: string; name: string; description?: string }> }>('/queues');
        setQueues(res.queues || []);
      }
    } catch (err: any) {
      setError(err?.message || 'Ошибка загрузки');
    } finally {
      setLoading(false);
    }
  }, [subTab]);

  useEffect(() => {
    void loadAll();
  }, [loadAll]);

  const createProject = async (e: React.FormEvent) => {
    e.preventDefault();
    await api('/projects', {
      method: 'POST',
      body: { name: pName.trim(), code: pCode.trim() || undefined, description: pDesc.trim() || undefined },
    });
    setShowNewProj(false);
    setPName('');
    setPCode('');
    setPDesc('');
    void loadAll();
  };

  const addCategory = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!catName.trim()) return;
    await api('/categories', { method: 'POST', body: { name: catName.trim() } });
    setCatName('');
    void loadAll();
  };

  const addQueue = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!qKey.trim() || !qName.trim()) return;
    await api('/queues', { method: 'POST', body: { key: qKey.trim(), name: qName.trim() } });
    setQKey('');
    setQName('');
    void loadAll();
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
        <FolderKanban size={20} color="var(--accent)" />
        <h2 style={{ margin: 0, fontSize: 18, marginRight: 16 }}>Справочники</h2>
        <button
          type="button"
          className={`filter-pill ${subTab === 'projects' ? 'active' : ''}`}
          onClick={() => setSubTab('projects')}
        >
          Проекты
        </button>
        <button
          type="button"
          className={`filter-pill ${subTab === 'categories' ? 'active' : ''}`}
          onClick={() => setSubTab('categories')}
        >
          Категории задач
        </button>
        <button
          type="button"
          className={`filter-pill ${subTab === 'queues' ? 'active' : ''}`}
          onClick={() => setSubTab('queues')}
        >
          Очереди задач
        </button>
      </div>

      <div style={{ flex: 1, overflowY: 'auto', padding: 24 }}>
        <div style={{ maxWidth: 960, width: '100%', margin: '0 auto' }}>
          {error && <div style={{ color: 'var(--danger)', marginBottom: 12 }}>{error}</div>}

          {subTab === 'projects' && (
            <>
              {canCreateProjects && (
                <div style={{ display: 'flex', justifyContent: 'flex-end', marginBottom: 14 }}>
                  <button type="button" className="btn btn-primary" onClick={() => setShowNewProj(true)}>
                    <Plus size={15} />
                    <span>Создать проект</span>
                  </button>
                </div>
              )}
              {loading ? (
                <div style={{ color: 'var(--text-muted)' }}>Загрузка проектов...</div>
              ) : (
                <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(260px, 1fr))', gap: 14 }}>
                  {projects.map((p) => {
                    const pct = p.total_tasks > 0 ? Math.round((p.completed_tasks / p.total_tasks) * 100) : 0;
                    return (
                      <div
                        key={p.id}
                        onClick={() => onOpenProjectTasks(p.id)}
                        style={{
                          padding: 16,
                          borderRadius: 12,
                          background: 'var(--bg-sidebar)',
                          border: '1px solid var(--border)',
                          cursor: 'pointer',
                        }}
                      >
                        <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: 6 }}>
                          <span style={{ fontWeight: 700, fontSize: 15 }}>{p.name}</span>
                          {p.code && <span style={{ fontSize: 11.5, color: 'var(--accent)', fontWeight: 700 }}>{p.code}</span>}
                        </div>
                        {p.description && (
                          <div style={{ fontSize: 12.5, color: 'var(--text-secondary)', marginBottom: 12 }}>
                            {p.description}
                          </div>
                        )}
                        <div style={{ height: 5, borderRadius: 999, background: 'var(--bg-surface)', overflow: 'hidden', marginBottom: 8 }}>
                          <div style={{ width: `${pct}%`, height: '100%', background: 'var(--accent)' }} />
                        </div>
                        <div style={{ display: 'flex', justifyContent: 'space-between', fontSize: 12, color: 'var(--text-secondary)' }}>
                          <span>Активных: {p.active_tasks}</span>
                          <span>Всего: {p.total_tasks}</span>
                        </div>
                      </div>
                    );
                  })}
                </div>
              )}
            </>
          )}

          {subTab === 'categories' && (
            <div style={{ maxWidth: 620 }}>
              <form onSubmit={addCategory} style={{ display: 'flex', gap: 8, marginBottom: 16 }}>
                <input
                  className="input"
                  placeholder="Новая категория задач..."
                  value={catName}
                  onChange={(e) => setCatName(e.target.value)}
                />
                <button type="submit" className="btn btn-primary">
                  Добавить
                </button>
              </form>
              <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
                {categories.map((c) => (
                  <div
                    key={c.id}
                    style={{
                      display: 'flex',
                      alignItems: 'center',
                      justifyContent: 'space-between',
                      padding: '10px 14px',
                      borderRadius: 10,
                      background: 'var(--bg-sidebar)',
                      border: '1px solid var(--border)',
                    }}
                  >
                    <span style={{ fontWeight: 600 }}>{c.name}</span>
                    <button
                      type="button"
                      className="icon-btn"
                      onClick={() => void api(`/categories/${c.id}`, { method: 'DELETE' }).then(loadAll)}
                    >
                      <Trash2 size={15} />
                    </button>
                  </div>
                ))}
              </div>
            </div>
          )}

          {subTab === 'queues' && (
            <div style={{ maxWidth: 680 }}>
              <form onSubmit={addQueue} style={{ display: 'flex', gap: 8, marginBottom: 16 }}>
                <input
                  className="input"
                  style={{ maxWidth: 130 }}
                  placeholder="Ключ (DEV)"
                  value={qKey}
                  onChange={(e) => setQKey(e.target.value)}
                />
                <input
                  className="input"
                  placeholder="Название очереди..."
                  value={qName}
                  onChange={(e) => setQName(e.target.value)}
                />
                <button type="submit" className="btn btn-primary">
                  Создать
                </button>
              </form>
              <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
                {queues.map((q) => (
                  <div
                    key={q.id}
                    style={{
                      display: 'flex',
                      alignItems: 'center',
                      justifyContent: 'space-between',
                      padding: '10px 14px',
                      borderRadius: 10,
                      background: 'var(--bg-sidebar)',
                      border: '1px solid var(--border)',
                    }}
                  >
                    <div>
                      <span style={{ fontWeight: 700, color: 'var(--accent)', marginRight: 8 }}>{q.key}</span>
                      <span style={{ fontWeight: 600 }}>{q.name}</span>
                    </div>
                    <button
                      type="button"
                      className="icon-btn"
                      onClick={() => void api(`/queues/${q.id}`, { method: 'DELETE' }).then(loadAll)}
                    >
                      <Trash2 size={15} />
                    </button>
                  </div>
                ))}
              </div>
            </div>
          )}
        </div>
      </div>

      {showNewProj && (
        <div className="modal-backdrop" onClick={() => setShowNewProj(false)}>
          <div className="modal-card" onClick={(e) => e.stopPropagation()}>
            <div className="modal-head">
              <h3>Новый проект</h3>
              <button type="button" className="icon-btn" onClick={() => setShowNewProj(false)}>
                <X size={18} />
              </button>
            </div>
            <form className="modal-body" onSubmit={createProject}>
              <div className="field">
                <label>Название</label>
                <input className="input" value={pName} onChange={(e) => setPName(e.target.value)} required />
              </div>
              <div className="field">
                <label>Код (например: CRM)</label>
                <input className="input" value={pCode} onChange={(e) => setPCode(e.target.value)} />
              </div>
              <div className="field">
                <label>Описание</label>
                <textarea className="composer-input" rows={3} style={{ width: '100%' }} value={pDesc} onChange={(e) => setPDesc(e.target.value)} />
              </div>
              <button type="submit" className="btn btn-primary btn-block">
                Создать проект
              </button>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
