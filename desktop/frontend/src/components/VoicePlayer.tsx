import React, { useEffect, useMemo, useRef, useState } from 'react';
import { Pause, Play } from 'lucide-react';
import { proxiedMediaUrl } from '../api';

type VoicePlayerProps = {
  url: string;
  label?: string;
};

function fmt(sec: number): string {
  if (!Number.isFinite(sec) || sec < 0) return '0:00';
  const s = Math.floor(sec);
  return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
}

export const VoicePlayer: React.FC<VoicePlayerProps> = ({ url, label }) => {
  const audioRef = useRef<HTMLAudioElement | null>(null);
  const [playing, setPlaying] = useState(false);
  const [progress, setProgress] = useState(0);
  const [timeText, setTimeText] = useState(label || '0:00');

  const bars = useMemo(
    () => Array.from({ length: 28 }, (_, i) => 24 + Math.round(72 * Math.abs(Math.sin(i * 0.7 + 1)))),
    [],
  );

  useEffect(() => {
    return () => {
      if (audioRef.current) {
        audioRef.current.pause();
        audioRef.current = null;
      }
    };
  }, []);

  const toggle = async () => {
    if (!audioRef.current) {
      const audio = new Audio(proxiedMediaUrl(url));
      audio.preload = 'metadata';
      audio.addEventListener('loadedmetadata', () => {
        if (Number.isFinite(audio.duration)) {
          setTimeText(fmt(audio.duration));
        }
      });
      audio.addEventListener('timeupdate', () => {
        const d = audio.duration || 1;
        setProgress(audio.currentTime / d);
        setTimeText(fmt(audio.currentTime));
      });
      audio.addEventListener('ended', () => {
        setPlaying(false);
        setProgress(0);
        setTimeText(fmt(audio.duration));
      });
      audioRef.current = audio;
    }

    const audio = audioRef.current;
    if (audio.paused) {
      await audio.play();
      setPlaying(true);
    } else {
      audio.pause();
      setPlaying(false);
    }
  };

  return (
    <div className="voice-player">
      <button type="button" className="voice-play-btn" onClick={toggle} aria-label="Play voice">
        {playing ? <Pause size={15} /> : <Play size={15} />}
      </button>
      <div className="voice-bars">
        {bars.map((h, idx) => (
          <span
            key={idx}
            className={`voice-bar ${idx / bars.length <= progress ? 'played' : ''}`}
            style={{ height: `${h}%` }}
          />
        ))}
      </div>
      <span style={{ fontSize: 11, opacity: 0.85, minWidth: 34, textAlign: 'right' }}>{timeText}</span>
    </div>
  );
};
