import React from 'react';
import { proxiedMediaUrl } from '../api';

type AvatarProps = {
  url?: string;
  initials: string;
  color: string;
  size?: number;
  shape?: string;
  online?: boolean;
};

export const Avatar: React.FC<AvatarProps> = ({
  url,
  initials,
  color,
  size = 42,
  shape = 'round',
  online,
}) => {
  const src = url ? proxiedMediaUrl(url) : '';
  return (
    <div style={{ position: 'relative', width: size, height: size, flexShrink: 0 }}>
      <div
        className={`avatar ${shape === 'square' ? 'square' : ''}`}
        style={{
          width: size,
          height: size,
          background: color || '#3b82f6',
          fontSize: Math.max(11, Math.round(size * 0.36)),
        }}
      >
        {src ? <img src={src} alt={initials} loading="lazy" /> : initials}
      </div>
      {online !== undefined && (
        <span
          style={{
            position: 'absolute',
            right: -1,
            bottom: -1,
            width: Math.max(9, Math.round(size * 0.26)),
            height: Math.max(9, Math.round(size * 0.26)),
            borderRadius: '50%',
            background: online ? '#10b981' : '#64748b',
            border: '2px solid var(--bg-sidebar)',
          }}
        />
      )}
    </div>
  );
};
