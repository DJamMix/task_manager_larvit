import React, { useCallback, useEffect, useState } from 'react';
import { GitBranch, Kanban, Play, Plus, Timer, X } from 'lucide-react';
import { api } from '../api';

type BoardInfo = {
  id: number;
  name: string;
  type: string;
  project_id?: number | null;
  project_name?: string | null;
};

type BoardColumn = {
  slug: string;
  name: string;
  color: string;
};

type BoardTask = {
  id: number;
  key?: string;
  name: string;
  status: string;
  priority: string;
  project?: string | null;
  executor?: string | null;
  end_label?: string | null;
};

type SprintItem = {
  id: number;
  name: string;
  goal: string;
  status: 'planned' | 'active' | 'completed';
  project_name?: string | null;
  board_name?: string | null;
  start_date?: string | null;
  end_date?: string | null;
};

type TrackerViewProps = {
  onOpenTask: (taskId: number) => void;
};

export const TrackerView: React.FC<TrackerViewProps> = ({ onOpenTask }) => {
  const [subTab, setSubTab] = useState<'boards' | 'sprints' | 'workflow'>('boards');
  const [error, setError] = useState('');

  // Boards
  const [boards, setBoards] = useState<BoardInfo[]>([]);
  const [activeBoardId, setActiveBoardId] = useState<number>(0);
  const [columns, setColumns] = useState<BoardColumn[]>([]);
  const [tasks, setTasks] = useState<BoardTask[]>([]);
  const [dragTaskId, setDragTaskId] = useState<number | null>(null);
  const [showNewBoard, setShowNewBoard] = useState(false);
  const [boardName, setBoardName] = useState('');

  // Sprints
  const [sprints, setSprints] = useState<SprintItem[]>([]);
  const [showNewSprint, setShowNewSprint] = useState(false);
  const [sprintName, setSprintName] = useState('');
  const [sprintGoal, setSprintGoal] = useState('');
  const [sprintStart, setSprintStart] = useState('');
  const [sprintEnd, setSprintEnd] = useState('');

  // Workflow
  const [wfStatuses, setWfStatuses] = useState<Array<{ id: number; slug: string; name: string; color: string }>>([]);
  const [wfTransitions, setWfTransitions] = useState<Array<{ id: number; name: string; from: string; to: string }>>([]);

  const loadBoard = useCallback(async (boardId = 0) => {
    setError('');
    try {
      const qs = boardId > 0 ? `?board_id=${boardId}` : '';
      const res = await api<{
        boards: BoardInfo[];
        active_board_id: number;
        columns: BoardColumn[];
        tasks: BoardTask[];
      }>(`/boards${qs}`);
      setBoards(res.boards || []);
      setActiveBoardId(res.active_board_id || 0);
      setColumns(res.columns || []);
      setTasks(res.tasks || []);
    } catch (err: any) {
      setError(err?.message || 'Не удалось загрузить доски');
    }
  }, []);

  const loadSprints = useCallback(async () => {
    setError('');
    try {
      const res = await api<{ sprints: SprintItem[] }>('/sprints');
      setSprints(res.sprints || []);
    } catch (err: any) {
      setError(err?.message || 'Не удалось загрузить спринты');
    }
  }, []);

  const loadWorkflow = useCallback(async () => {
    setError('');
    try {
      const res = await api<{
        statuses: Array<{ id: number; slug: string; name: string; color: string }>;
        transitions: Array<{ id: number; name: string; from: string; to: string }>;
      }>('/workflow');
      setWfStatuses(res.statuses || []);
      setWfTransitions(res.transitions || []);
    } catch (err: any) {
      setError(err?.message || 'Не удалось загрузить workflow');
    }
  }, []);

  useEffect(() => {
    if (subTab === 'boards') void loadBoard(activeBoardId);
    else if (subTab === 'sprints') void loadSprints();
    else void loadWorkflow();
  }, [subTab]);

  const moveTask = async (taskId: number, status: string) => {
    setTasks((prev) => prev.map((t) => (t.id === taskId ? { ...t, status } : t)));
    try {
      await api('/boards/move-task', { method: 'POST', body: { task_id: taskId, status } });
    } catch (err: any) {
      alert(err?.message || 'Не удалось переместить задачу');
      void loadBoard(activeBoardId);
    }
  };

  const createBoard = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!boardName.trim()) return;
    await api('/boards', { method: 'POST', body: { name: boardName.trim() } });
    setShowNewBoard(false);
    setBoardName('');
    void loadBoard(0);
  };

  const createSprint = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!sprintName.trim()) return;
    await api('/sprints', {
      method: 'POST',
      body: {
        name: sprintName.trim(),
        goal: sprintGoal.trim() || undefined,
        start_date: sprintStart || undefined,
        end_date: sprintEnd || undefined,
      },
    });
    setShowNewSprint(false);
    setSprintName('');
    setSprintGoal('');
    void loadSprints();
  };

  const setSprintStatus = async (id: number, status: 'planned' | 'active' | 'completed') => {
    await api(`/sprints/${id}/status`, { method: 'POST', body: { status } });
    void loadSprints();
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
          flexShrink: 0,
        }}
      >
        <Kanban size={20} color="var(--accent)" />
        <h2 style={{ margin: 0, fontSize: 18, marginRight: 16 }}>Трекер</h2>
        <button
          type="button"
          className={`filter-pill ${subTab === 'boards' ? 'active' : ''}`}
          onClick={() => setSubTab('boards')}
        >
          Доски (Kanban)
        </button>
        <button
          type="button"
          className={`filter-pill ${subTab === 'sprints' ? 'active' : ''}`}
          onClick={() => setSubTab('sprints')}
        >
          Спринты
        </button>
        <button
          type="button"
          className={`filter-pill ${subTab === 'workflow' ? 'active' : ''}`}
          onClick={() => setSubTab('workflow')}
        >
          Workflow
        </button>
      </div>

      {error && (
        <div style={{ padding: '12px 24px', color: 'var(--danger)', fontSize: 13.5 }}>
          {error}
        </div>
      )}

      {subTab === 'boards' && (
        <div style={{ flex: 1, display: 'flex', flexDirection: 'column', minHeight: 0, padding: 16 }}>
          <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 14 }}>
            <select
              className="input"
              style={{ maxWidth: 280 }}
              value={activeBoardId}
              onChange={(e) => void loadBoard(Number(e.target.value))}
            >
              {boards.length === 0 && <option value={0}>Общая доска задач</option>}
              {boards.map((b) => (
                <option key={b.id} value={b.id}>
                  {b.name} {b.project_name ? `(${b.project_name})` : ''}
                </option>
              ))}
            </select>
            <button type="button" className="btn btn-soft" onClick={() => setShowNewBoard(true)}>
              <Plus size={15} />
              <span>Новая доска</span>
            </button>
          </div>

          <div
            style={{
              flex: 1,
              display: 'flex',
              gap: 12,
              overflowX: 'auto',
              paddingBottom: 8,
            }}
          >
            {columns.map((col) => {
              const colTasks = tasks.filter((t) => t.status === col.slug);
              return (
                <div
                  key={col.slug}
                  onDragOver={(e) => e.preventDefault()}
                  onDrop={() => {
                    if (dragTaskId !== null) {
                      void moveTask(dragTaskId, col.slug);
                      setDragTaskId(null);
                    }
                  }}
                  style={{
                    width: 280,
                    minWidth: 280,
                    display: 'flex',
                    flexDirection: 'column',
                    background: 'var(--bg-sidebar)',
                    border: '1px solid var(--border)',
                    borderRadius: 12,
                    padding: 10,
                  }}
                >
                  <div
                    style={{
                      display: 'flex',
                      alignItems: 'center',
                      justifyContent: 'space-between',
                      padding: '4px 6px 10px',
                      borderBottom: `2px solid ${col.color || 'var(--accent)'}`,
                      marginBottom: 8,
                    }}
                  >
                    <span style={{ fontWeight: 700, fontSize: 13 }}>{col.name}</span>
                    <span style={{ fontSize: 12, color: 'var(--text-muted)' }}>{colTasks.length}</span>
                  </div>

                  <div style={{ flex: 1, overflowY: 'auto', display: 'flex', flexDirection: 'column', gap: 8 }}>
                    {colTasks.map((t) => (
                      <div
                        key={t.id}
                        draggable
                        onDragStart={() => setDragTaskId(t.id)}
                        onClick={() => onOpenTask(t.id)}
                        style={{
                          padding: 10,
                          borderRadius: 10,
                          background: 'var(--bg-surface)',
                          border: '1px solid var(--border)',
                          cursor: 'grab',
                        }}
                      >
                        <div style={{ fontSize: 11.5, fontWeight: 700, color: 'var(--accent)', marginBottom: 4 }}>
                          {t.key || `#${t.id}`}
                        </div>
                        <div style={{ fontSize: 13, fontWeight: 600, marginBottom: 6 }}>{t.name}</div>
                        <div style={{ fontSize: 11.5, color: 'var(--text-secondary)' }}>
                          {[t.project, t.executor].filter(Boolean).join(' • ')}
                        </div>
                      </div>
                    ))}
                  </div>
                </div>
              );
            })}
          </div>
        </div>
      )}

      {subTab === 'sprints' && (
        <div style={{ flex: 1, overflowY: 'auto', padding: 24 }}>
          <div style={{ maxWidth: 880, margin: '0 auto' }}>
            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: 16 }}>
              <h3 style={{ margin: 0, fontSize: 17 }}>Спринты</h3>
              <button type="button" className="btn btn-primary" onClick={() => setShowNewSprint(true)}>
                <Plus size={15} />
                <span>Создать спринт</span>
              </button>
            </div>
            <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
              {sprints.map((s) => (
                <div
                  key={s.id}
                  style={{
                    display: 'flex',
                    alignItems: 'center',
                    justifyContent: 'space-between',
                    padding: 14,
                    borderRadius: 12,
                    background: 'var(--bg-sidebar)',
                    border: '1px solid var(--border)',
                    gap: 12,
                  }}
                >
                  <div>
                    <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 4 }}>
                      <Timer size={15} color="var(--accent)" />
                      <strong style={{ fontSize: 14.5 }}>{s.name}</strong>
                      <span className="status-badge" style={{ background: 'var(--accent-soft)', color: 'var(--accent)' }}>
                        {s.status === 'active' ? 'Активный' : s.status === 'completed' ? 'Завершён' : 'Запланирован'}
                      </span>
                    </div>
                    {s.goal && <div style={{ fontSize: 13, color: 'var(--text-secondary)' }}>{s.goal}</div>}
                    <div style={{ fontSize: 12, color: 'var(--text-muted)', marginTop: 4 }}>
                      {[s.project_name, s.start_date && `${s.start_date} — ${s.end_date || '...'}`]
                        .filter(Boolean)
                        .join(' • ')}
                    </div>
                  </div>
                  <div style={{ display: 'flex', gap: 6 }}>
                    {s.status === 'planned' && (
                      <button type="button" className="btn btn-soft" onClick={() => setSprintStatus(s.id, 'active')}>
                        <Play size={14} />
                        <span>Запустить</span>
                      </button>
                    )}
                    {s.status === 'active' && (
                      <button type="button" className="btn btn-soft" onClick={() => setSprintStatus(s.id, 'completed')}>
                        Завершить
                      </button>
                    )}
                  </div>
                </div>
              ))}
            </div>
          </div>
        </div>
      )}

      {subTab === 'workflow' && (
        <div style={{ flex: 1, overflowY: 'auto', padding: 24 }}>
          <div style={{ maxWidth: 880, margin: '0 auto' }}>
            <h3 style={{ margin: '0 0 12px', fontSize: 16 }}>Статусы задач</h3>
            <div style={{ display: 'flex', flexWrap: 'wrap', gap: 8, marginBottom: 24 }}>
              {wfStatuses.map((s) => (
                <span
                  key={s.id}
                  className="status-badge"
                  style={{ padding: '6px 12px', fontSize: 13, background: `${s.color || '#3b82f6'}22`, color: s.color || '#3b82f6' }}
                >
                  {s.name} ({s.slug})
                </span>
              ))}
            </div>

            <h3 style={{ margin: '0 0 12px', fontSize: 16 }}>Правила переходов</h3>
            <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
              {wfTransitions.map((t) => (
                <div
                  key={t.id}
                  style={{
                    display: 'flex',
                    alignItems: 'center',
                    gap: 10,
                    padding: '10px 14px',
                    borderRadius: 10,
                    background: 'var(--bg-sidebar)',
                    border: '1px solid var(--border)',
                    fontSize: 13.5,
                  }}
                >
                  <GitBranch size={15} color="var(--accent)" />
                  <strong>{t.from}</strong>
                  <span style={{ color: 'var(--text-muted)' }}>→</span>
                  <strong>{t.to}</strong>
                  {t.name && <span style={{ color: 'var(--text-secondary)' }}>({t.name})</span>}
                </div>
              ))}
            </div>
          </div>
        </div>
      )}

      {showNewBoard && (
        <div className="modal-backdrop" onClick={() => setShowNewBoard(false)}>
          <div className="modal-card" onClick={(e) => e.stopPropagation()}>
            <div className="modal-head">
              <h3>Новая доска</h3>
              <button type="button" className="icon-btn" onClick={() => setShowNewBoard(false)}>
                <X size={18} />
              </button>
            </div>
            <form className="modal-body" onSubmit={createBoard}>
              <div className="field">
                <label>Название</label>
                <input className="input" value={boardName} onChange={(e) => setBoardName(e.target.value)} required />
              </div>
              <button type="submit" className="btn btn-primary btn-block">
                Создать доску
              </button>
            </form>
          </div>
        </div>
      )}

      {showNewSprint && (
        <div className="modal-backdrop" onClick={() => setShowNewSprint(false)}>
          <div className="modal-card" onClick={(e) => e.stopPropagation()}>
            <div className="modal-head">
              <h3>Новый спринт</h3>
              <button type="button" className="icon-btn" onClick={() => setShowNewSprint(false)}>
                <X size={18} />
              </button>
            </div>
            <form className="modal-body" onSubmit={createSprint}>
              <div className="field">
                <label>Название</label>
                <input className="input" value={sprintName} onChange={(e) => setSprintName(e.target.value)} required />
              </div>
              <div className="field">
                <label>Цель спринта</label>
                <input className="input" value={sprintGoal} onChange={(e) => setSprintGoal(e.target.value)} />
              </div>
              <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 10 }}>
                <div className="field">
                  <label>Начало</label>
                  <input className="input" type="date" value={sprintStart} onChange={(e) => setSprintStart(e.target.value)} />
                </div>
                <div className="field">
                  <label>Конец</label>
                  <input className="input" type="date" value={sprintEnd} onChange={(e) => setSprintEnd(e.target.value)} />
                </div>
              </div>
              <button type="submit" className="btn btn-primary btn-block">
                Создать спринт
              </button>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
