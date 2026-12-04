import React, { useRef, useState } from 'react';
import { ExternalLink, RefreshCw } from 'lucide-react';
import { getConfig, portalBaseUrl } from '../api';

export const PortalView: React.FC = () => {
  const iframeRef = useRef<HTMLIFrameElement | null>(null);
  const [url] = useState(portalBaseUrl());
  const cfg = getConfig();

  const reload = () => {
    if (iframeRef.current) {
      iframeRef.current.src = iframeRef.current.src;
    }
  };

  const openBrowser = () => {
    const ext = `${cfg.server_url}/admin`;
    if (window.go?.main?.App) {
      void window.go.main.App.OpenExternal(ext);
    } else {
      window.open(ext, '_blank');
    }
  };

  return (
    <div className="portal-stage">
      <div className="portal-toolbar">
        <button type="button" className="icon-btn" onClick={reload} title="Обновить портал">
          <RefreshCw size={17} />
        </button>
        <div
          style={{
            flex: 1,
            height: 32,
            borderRadius: 8,
            background: 'var(--bg-input)',
            border: '1px solid var(--border)',
            display: 'flex',
            alignItems: 'center',
            padding: '0 12px',
            fontSize: 12.5,
            color: 'var(--text-secondary)',
          }}
        >
          {cfg.server_url}/admin
        </div>
        <button type="button" className="btn btn-soft" style={{ height: 32 }} onClick={openBrowser}>
          <ExternalLink size={14} />
          <span>В браузере</span>
        </button>
      </div>
      <iframe
        ref={iframeRef}
        src={url}
        className="portal-frame"
        title="CrewDev Portal"
        allow="microphone; camera; clipboard-read; clipboard-write"
      />
    </div>
  );
};
