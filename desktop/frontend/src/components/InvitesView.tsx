import React, { useCallback, useEffect, useState } from 'react';
import { Check, Copy, Link2, Plus } from 'lucide-react';
import { api } from '../api';
import type { UserInviteItem } from '../types';

export const InvitesView: React.FC = () => {
  const [invites, setInvites] = useState<UserInviteItem[]>([]);
  const [creating, setCreating] = useState(false);
  const [copiedId, setCopiedId] = useState<number | null>(null);

  const load = useCallback(async () => {
    const res = await api<{ invites: UserInviteItem[] }>('/invites');
    setInvites(res.invites || []);
  }, []);

  useEffect(() => {
    void load();
  }, [load]);

  const copyUrl = async (inv: UserInviteItem) => {
    try {
      await navigator.clipboard.writeText(inv.url);
      setCopiedId(inv.id);
      setTimeout(() => setCopiedId(null), 2000);
    } catch {
      /* ignore */
    }
  };

  const createInvite = async () => {
    setCreating(true);
    try {
      const res = await api<{ invite: UserInviteItem }>('/invites', { method: 'POST' });
      setInvites((prev) => [res.invite, ...prev]);
      await copyUrl(res.invite);
    } catch (err: any) {
      alert(err?.message || 'Не удалось создать ссылку');
    } finally {
      setCreating(false);
    }
  };

  const statusLabel = (s: UserInviteItem['status']) => {
    if (s === 'active') return { text: 'Активна (30 мин)', color: 'var(--success)' };
    if (s === 'used') return { text: 'Использована', color: 'var(--accent)' };
    return { text: 'Истекла', color: 'var(--text-muted)' };
  };

  return (
    <div className="chat-stage" style={{ padding: 24, overflowY: 'auto' }}>
      <div style={{ maxWidth: 820, width: '100%', margin: '0 auto' }}>
        <div
          style={{
            display: 'flex',
            alignItems: 'center',
            justifyContent: 'space-between',
            gap: 12,
            marginBottom: 18,
          }}
        >
          <div>
            <h2 style={{ margin: '0 0 4px', fontSize: 20 }}>Приглашения гостей</h2>
            <div style={{ fontSize: 13, color: 'var(--text-secondary)' }}>
              Одноразовые ссылки на регистрацию (действуют 30 минут). Гость сможет общаться только с теми, кто напишет ему первым.
            </div>
          </div>
          <button
            type="button"
            className="btn btn-primary"
            onClick={createInvite}
            disabled={creating}
          >
            <Plus size={16} />
            <span>{creating ? 'Создание...' : 'Создать ссылку'}</span>
          </button>
        </div>

        <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
          {invites.map((inv) => {
            const st = statusLabel(inv.status);
            return (
              <div
                key={inv.id}
                style={{
                  display: 'flex',
                  alignItems: 'center',
                  justifyContent: 'space-between',
                  gap: 14,
                  padding: '12px 16px',
                  borderRadius: 12,
                  background: 'var(--bg-sidebar)',
                  border: '1px solid var(--border)',
                }}
              >
                <div style={{ minWidth: 0, flex: 1 }}>
                  <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 4 }}>
                    <Link2 size={14} color="var(--accent)" />
                    <span
                      className="status-badge"
                      style={{ background: `${st.color}22`, color: st.color }}
                    >
                      {st.text}
                    </span>
                    {inv.expires_label && (
                      <span style={{ fontSize: 12, color: 'var(--text-muted)' }}>
                        до {inv.expires_label}
                      </span>
                    )}
                    {inv.used_by_name && (
                      <span style={{ fontSize: 12.5, color: 'var(--text)' }}>
                        • Зарегистрирован: <strong>{inv.used_by_name}</strong>
                      </span>
                    )}
                  </div>
                  <div
                    className="selectable"
                    style={{
                      fontSize: 12.5,
                      color: 'var(--text-secondary)',
                      whiteSpace: 'nowrap',
                      overflow: 'hidden',
                      textOverflow: 'ellipsis',
                    }}
                  >
                    {inv.url}
                  </div>
                </div>

                {inv.status === 'active' && (
                  <button
                    type="button"
                    className="btn btn-soft"
                    onClick={() => copyUrl(inv)}
                    style={{ flexShrink: 0 }}
                  >
                    {copiedId === inv.id ? <Check size={14} /> : <Copy size={14} />}
                    <span>{copiedId === inv.id ? 'Скопировано' : 'Копировать'}</span>
                  </button>
                )}
              </div>
            );
          })}
        </div>
      </div>
    </div>
  );
};
