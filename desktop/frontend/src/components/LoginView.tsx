import React, { useState } from 'react';
import { Lock, Mail, Server } from 'lucide-react';
import { api, getConfig, saveSession, updateSettings } from '../api';
import { BrandLogo } from './BrandLogo';
import type { User } from '../types';

type LoginViewProps = {
  onSuccess: (user: User) => void;
};

export const LoginView: React.FC<LoginViewProps> = ({ onSuccess }) => {
  const cfg = getConfig();
  const [serverUrl, setServerUrl] = useState(cfg.server_url || 'https://tasks.crewdev.ru');
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setError('');
    setLoading(true);
    try {
      await updateSettings(serverUrl, cfg.theme, cfg.sound_enabled, cfg.notifications_enabled);
      const res = await api<{ token: string; user: User }>('/login', {
        method: 'POST',
        body: {
          email: email.trim(),
          password,
          device_name: 'CrewDev-Desktop',
        },
      });
      await saveSession(res.token, res.user);
      onSuccess(res.user);
    } catch (err: any) {
      setError(err?.message || 'Не удалось войти');
    } finally {
      setLoading(false);
    }
  };

  return (
    <div className="login-screen">
      <div className="login-card">
        <div className="brand-header">
          <BrandLogo size={46} />
          <div>
            <h1 className="brand-title">CrewDev TaskManager</h1>
          </div>
        </div>
        <p className="brand-sub">Мессенджер, видеозвонки, задачи и портал команды</p>

        <form onSubmit={handleSubmit}>
          <div className="field">
            <label>
              <Server size={12} style={{ verticalAlign: -2, marginRight: 5 }} />
              Сервер
            </label>
            <input
              className="input"
              value={serverUrl}
              onChange={(e) => setServerUrl(e.target.value)}
              placeholder="https://tasks.crewdev.ru"
              required
            />
          </div>

          <div className="field">
            <label>
              <Mail size={12} style={{ verticalAlign: -2, marginRight: 5 }} />
              Email
            </label>
            <input
              className="input"
              type="email"
              value={email}
              onChange={(e) => setEmail(e.target.value)}
              placeholder="name@crewdev.ru"
              autoComplete="username"
              required
            />
          </div>

          <div className="field">
            <label>
              <Lock size={12} style={{ verticalAlign: -2, marginRight: 5 }} />
              Пароль
            </label>
            <input
              className="input"
              type="password"
              value={password}
              onChange={(e) => setPassword(e.target.value)}
              placeholder="••••••••"
              autoComplete="current-password"
              required
            />
          </div>

          {error && (
            <div
              style={{
                padding: '9px 12px',
                borderRadius: 10,
                background: 'rgba(239, 68, 68, 0.14)',
                color: 'var(--danger)',
                fontSize: 13,
                marginBottom: 14,
              }}
            >
              {error}
            </div>
          )}

          <button className="btn btn-primary btn-block" type="submit" disabled={loading}>
            {loading ? 'Вход...' : 'Войти в рабочее пространство'}
          </button>
        </form>
      </div>
    </div>
  );
};
