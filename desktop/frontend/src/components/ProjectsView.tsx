import React, { useEffect, useState } from 'react';
import { FolderKanban } from 'lucide-react';
import { api } from '../api';
import type { ProjectSummary } from '../types';

type ProjectsViewProps = {
  onOpenProjectTasks: (projectId: number) => void;
};

export const ProjectsView: React.FC<ProjectsViewProps> = ({ onOpenProjectTasks }) => {
  const [projects, setProjects] = useState<ProjectSummary[]>([]);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    void api<{ projects: ProjectSummary[] }>('/projects')
      .then((res) => setProjects(res.projects || []))
      .finally(() => setLoading(false));
  }, []);

  return (
    <div className="chat-stage" style={{ padding: 24, overflowY: 'auto' }}>
      <div style={{ maxWidth: 960, width: '100%', margin: '0 auto' }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 18 }}>
          <FolderKanban size={22} color="var(--accent)" />
          <h2 style={{ margin: 0, fontSize: 20 }}>Проекты</h2>
        </div>

        {loading ? (
          <div style={{ color: 'var(--text-muted)' }}>Загрузка проектов...</div>
        ) : projects.length === 0 ? (
          <div style={{ color: 'var(--text-muted)' }}>Нет доступных проектов</div>
        ) : (
          <div
            style={{
              display: 'grid',
              gridTemplateColumns: 'repeat(auto-fill, minmax(260px, 1fr))',
              gap: 14,
            }}
          >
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
                    transition: 'border-color 0.14s',
                  }}
                >
                  <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: 6 }}>
                    <span style={{ fontWeight: 700, fontSize: 15 }}>{p.name}</span>
                    {p.code && (
                      <span style={{ fontSize: 11.5, color: 'var(--accent)', fontWeight: 700 }}>
                        {p.code}
                      </span>
                    )}
                  </div>
                  {p.description && (
                    <div
                      style={{
                        fontSize: 12.5,
                        color: 'var(--text-secondary)',
                        marginBottom: 12,
                        display: '-webkit-box',
                        WebkitLineClamp: 2,
                        WebkitBoxOrient: 'vertical',
                        overflow: 'hidden',
                      }}
                    >
                      {p.description}
                    </div>
                  )}
                  <div
                    style={{
                      height: 5,
                      borderRadius: 999,
                      background: 'var(--bg-surface)',
                      overflow: 'hidden',
                      marginBottom: 8,
                    }}
                  >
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
      </div>
    </div>
  );
};
