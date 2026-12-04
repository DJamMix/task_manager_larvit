import React, { useEffect, useRef, useState } from 'react';
import {
  createLocalAudioTrack,
  createLocalVideoTrack,
  Room,
  RoomEvent,
  Track,
} from 'livekit-client';
import { Mic, MicOff, PhoneOff, Video, VideoOff } from 'lucide-react';
import { api } from '../api';
import type { CallConnection } from '../types';

type CallOverlayProps = {
  call: CallConnection;
  chatTitle: string;
  onClosed: () => void;
};

export const CallOverlay: React.FC<CallOverlayProps> = ({ call, chatTitle, onClosed }) => {
  const localRef = useRef<HTMLVideoElement | null>(null);
  const remoteRef = useRef<HTMLDivElement | null>(null);
  const roomRef = useRef<Room | null>(null);

  const [micOn, setMicOn] = useState(true);
  const [camOn, setCamOn] = useState(call.video !== false);
  const [status, setStatus] = useState('Подключение...');

  useEffect(() => {
    let cancelled = false;
    const room = new Room({ adaptiveStream: true, dynacast: true });
    roomRef.current = room;

    const audioEls: HTMLElement[] = [];

    room.on(RoomEvent.TrackSubscribed, (track, _pub, participant) => {
      if (track.kind === Track.Kind.Video && remoteRef.current) {
        const el = track.attach();
        el.dataset.participant = participant.identity;
        remoteRef.current.appendChild(el);
      } else if (track.kind === Track.Kind.Audio) {
        const el = track.attach();
        document.body.appendChild(el);
        audioEls.push(el);
      }
    });

    room.on(RoomEvent.TrackUnsubscribed, (track) => {
      track.detach().forEach((el) => el.remove());
    });

    room.on(RoomEvent.Disconnected, () => {
      if (!cancelled) onClosed();
    });

    (async () => {
      try {
        await room.connect(call.ws_url, call.token);
        if (cancelled) return;
        setStatus('В звонке');

        try {
          const mic = await createLocalAudioTrack();
          await room.localParticipant.publishTrack(mic);
        } catch {
          setMicOn(false);
        }

        if (call.video !== false) {
          try {
            const cam = await createLocalVideoTrack({ facingMode: 'user' });
            await room.localParticipant.publishTrack(cam);
            if (localRef.current) cam.attach(localRef.current);
          } catch {
            setCamOn(false);
          }
        }
      } catch (err: any) {
        setStatus(err?.message || 'Ошибка подключения');
      }
    })();

    return () => {
      cancelled = true;
      audioEls.forEach((el) => el.remove());
      void room.disconnect();
    };
  }, [call]);

  const toggleMic = async () => {
    const next = !micOn;
    await roomRef.current?.localParticipant.setMicrophoneEnabled(next);
    setMicOn(next);
  };

  const toggleCam = async () => {
    const next = !camOn;
    await roomRef.current?.localParticipant.setCameraEnabled(next);
    setCamOn(next);
  };

  const hangup = async (endForAll = false) => {
    try {
      await api(`/calls/${call.call_id}/${endForAll ? 'end' : 'leave'}`, { method: 'POST' });
    } catch {
      /* ignore */
    }
    await roomRef.current?.disconnect();
    onClosed();
  };

  return (
    <div className="call-bar">
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12 }}>
        <div>
          <div style={{ fontWeight: 700, fontSize: 14 }}>{chatTitle}</div>
          <div style={{ fontSize: 12, color: 'var(--success)' }}>{status}</div>
        </div>
        <div style={{ display: 'flex', gap: 6 }}>
          <button type="button" className={`icon-btn ${micOn ? 'active' : ''}`} onClick={toggleMic} title="Микрофон">
            {micOn ? <Mic size={17} /> : <MicOff size={17} />}
          </button>
          <button type="button" className={`icon-btn ${camOn ? 'active' : ''}`} onClick={toggleCam} title="Камера">
            {camOn ? <Video size={17} /> : <VideoOff size={17} />}
          </button>
          <button
            type="button"
            className="btn btn-danger"
            style={{ height: 34, padding: '0 12px' }}
            onClick={() => hangup(Boolean(call.can_end))}
            title="Завершить звонок"
          >
            <PhoneOff size={15} />
            <span>Выйти</span>
          </button>
        </div>
      </div>

      <div className="call-video-grid" ref={remoteRef}>
        {camOn && <video ref={localRef} autoPlay muted playsInline />}
      </div>
    </div>
  );
};
