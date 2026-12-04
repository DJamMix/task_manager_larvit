import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
  ArrowDown,
  Bell,
  BellOff,
  Download,
  FileText,
  Forward,
  Image as ImageIcon,
  Mic,
  Paperclip,
  Phone,
  Pin,
  Plus,
  Reply,
  Search,
  Send,
  Square,
  Trash2,
  UserPlus,
  Users,
  Video,
  X,
} from 'lucide-react';
import {
  api,
  downloadAttachment,
  notifyDesktop,
  playNotificationSound,
  proxiedMediaUrl,
  rewriteHtmlMedia,
} from '../api';
import type {
  CallConnection,
  Capabilities,
  ChatMessage,
  ChatSummary,
  Interlocutor,
  MentionUser,
  PollResponse,
} from '../types';
import { Avatar } from './Avatar';
import { VoicePlayer } from './VoicePlayer';

type MessengerViewProps = {
  capabilities: Capabilities;
  onUnreadChange: (count: number) => void;
  onStartCall: (conn: CallConnection, title: string) => void;
  onOpenTask?: (taskId: number) => void;
};

export const MessengerView: React.FC<MessengerViewProps> = ({
  capabilities,
  onUnreadChange,
  onStartCall,
  onOpenTask,
}) => {
  const [chats, setChats] = useState<ChatSummary[]>([]);
  const [filter, setFilter] = useState<'all' | 'pinned' | 'direct'>('all');
  const [search, setSearch] = useState('');
  const [activeChatId, setActiveChatId] = useState<number | null>(null);
  const [activeChat, setActiveChat] = useState<ChatSummary | null>(null);
  const [messages, setMessages] = useState<ChatMessage[]>([]);
  const [hasMore, setHasMore] = useState(false);
  const [oldestId, setOldestId] = useState<number | null>(null);
  const [mentionUsers, setMentionUsers] = useState<MentionUser[]>([]);
  const [typingNames, setTypingNames] = useState<string[]>([]);
  const [loadingChat, setLoadingChat] = useState(false);

  const [text, setText] = useState('');
  const [sending, setSending] = useState(false);
  const [replyTo, setReplyTo] = useState<ChatMessage | null>(null);
  const [pendingFiles, setPendingFiles] = useState<File[]>([]);
  const [recording, setRecording] = useState(false);
  const [recordSec, setRecordSec] = useState(0);

  const [lightboxUrl, setLightboxUrl] = useState<string | null>(null);
  const [forwardMsg, setForwardMsg] = useState<ChatMessage | null>(null);
  const [showNewDm, setShowNewDm] = useState(false);
  const [showNewGroup, setShowNewGroup] = useState(false);
  const [groupTitle, setGroupTitle] = useState('');
  const [groupMembers, setGroupMembers] = useState<number[]>([]);
  const [interlocutors, setInterlocutors] = useState<Interlocutor[]>([]);
  const [dmSearch, setDmSearch] = useState('');
  const [showScrollFab, setShowScrollFab] = useState(false);

  const feedRef = useRef<HTMLDivElement | null>(null);
  const fileInputRef = useRef<HTMLInputElement | null>(null);
  const mediaRecRef = useRef<MediaRecorder | null>(null);
  const recordTimerRef = useRef<number | null>(null);
  const recordChunksRef = useRef<BlobPart[]>([]);
  const sinceIdRef = useRef<number>(0);
  const lastTypingSentRef = useRef<number>(0);
  const prevChatsStateRef = useRef<Map<number, { unread: number; lastId: number }> | null>(null);

  const scrollToBottom = useCallback((smooth = true) => {
    const el = feedRef.current;
    if (!el) return;
    el.scrollTo({
      top: el.scrollHeight,
      behavior: smooth ? 'smooth' : 'auto',
    });
  }, []);

  const loadChats = useCallback(async () => {
    try {
      const res = await api<{ chats: ChatSummary[] }>('/chats');
      setChats(res.chats || []);
      const total = (res.chats || []).reduce((acc, c) => acc + (c.unread || 0), 0);
      onUnreadChange(total);
    } catch {
      /* handled by api */
    }
  }, [onUnreadChange]);

  useEffect(() => {
    void loadChats();
  }, [loadChats]);

  const openChat = useCallback(
    async (chatId: number) => {
      setActiveChatId(chatId);
      setLoadingChat(true);
      setReplyTo(null);
      setTypingNames([]);
      try {
        const res = await api<{
          chat: ChatSummary;
          messages: ChatMessage[];
          has_more: boolean;
          oldest_id: number | null;
          mention_users: MentionUser[];
        }>(`/chats/${chatId}`);
        setActiveChat(res.chat);
        setMessages(res.messages || []);
        setHasMore(Boolean(res.has_more));
        setOldestId(res.oldest_id);
        setMentionUsers(res.mention_users || []);
        const maxId = (res.messages || []).reduce((m, x) => Math.max(m, x.id), 0);
        sinceIdRef.current = maxId;
        setChats((prev) =>
          prev.map((c) => (c.id === chatId ? { ...c, unread: 0 } : c)),
        );
        requestAnimationFrame(() => scrollToBottom(false));
      } finally {
        setLoadingChat(false);
      }
    },
    [scrollToBottom],
  );

  // Real-time polling loop
  useEffect(() => {
    const timer = window.setInterval(async () => {
      try {
        const q = new URLSearchParams();
        if (sinceIdRef.current > 0) q.set('since', String(sinceIdRef.current));
        if (activeChatId) q.set('chat', String(activeChatId));
        const res = await api<PollResponse>(`/chats/poll?${q.toString()}`);

        if (res.chats) {
          const prevMap = prevChatsStateRef.current;
          if (prevMap) {
            for (const c of res.chats) {
              const prev = prevMap.get(c.id);
              const isNewUnread =
                !c.muted &&
                prev &&
                (c.unread > prev.unread || (c.id !== activeChatId && c.last_id > prev.lastId && c.unread > 0));
              if (isNewUnread) {
                playNotificationSound();
                notifyDesktop(c.title, c.preview || 'Новое сообщение');
              }
            }
          }
          const nextMap = new Map<number, { unread: number; lastId: number }>();
          for (const c of res.chats) {
            nextMap.set(c.id, { unread: c.unread || 0, lastId: c.last_id || 0 });
          }
          prevChatsStateRef.current = nextMap;

          setChats(res.chats);
          const total = res.chats.reduce((acc, c) => acc + (c.unread || 0), 0);
          onUnreadChange(total);
        }

        if (res.typing && activeChatId) {
          setTypingNames(res.typing.map((t) => t.name));
        } else {
          setTypingNames([]);
        }

        if (res.messages && res.messages.length > 0 && activeChatId) {
          setMessages((prev) => {
            const existing = new Set(prev.map((m) => m.id));
            const fresh = res.messages.filter((m) => !existing.has(m.id));
            if (fresh.length === 0) return prev;
            const maxId = fresh.reduce((m, x) => Math.max(m, x.id), sinceIdRef.current);
            sinceIdRef.current = maxId;

            const hasIncoming = fresh.some((m) => !m.mine && !m.system);
            if (hasIncoming) {
              playNotificationSound();
              const last = fresh[fresh.length - 1];
              if (!document.hasFocus()) {
                notifyDesktop(last.author.name, last.text || 'Новое сообщение');
              }
            }
            return [...prev, ...fresh];
          });
          requestAnimationFrame(() => scrollToBottom(true));
        }
      } catch {
        /* ignore transient poll errors */
      }
    }, 2500);

    return () => clearInterval(timer);
  }, [activeChatId, onUnreadChange, scrollToBottom]);

  const loadOlder = async () => {
    if (!activeChatId || !oldestId || !hasMore) return;
    const el = feedRef.current;
    const prevHeight = el?.scrollHeight || 0;
    const res = await api<{
      messages: ChatMessage[];
      has_more: boolean;
      oldest_id: number | null;
    }>(`/chats/${activeChatId}/messages?before=${oldestId}&limit=40`);
    setMessages((prev) => [...(res.messages || []), ...prev]);
    setHasMore(Boolean(res.has_more));
    setOldestId(res.oldest_id);
    requestAnimationFrame(() => {
      if (el) el.scrollTop = el.scrollHeight - prevHeight;
    });
  };

  const sendMessage = async () => {
    if (!activeChatId) return;
    const trimmed = text.trim();
    if (!trimmed && pendingFiles.length === 0) return;

    setSending(true);
    try {
      const fd = new FormData();
      if (trimmed) fd.append('message[text]', trimmed);
      if (replyTo) fd.append('message[parent_id]', String(replyTo.id));
      pendingFiles.forEach((f) => fd.append('message_files[]', f, f.name));

      const res = await api<{ message: ChatMessage }>(`/chats/${activeChatId}/messages`, {
        method: 'POST',
        formData: fd,
      });

      setText('');
      setReplyTo(null);
      setPendingFiles([]);
      setMessages((prev) => {
        if (prev.some((m) => m.id === res.message.id)) return prev;
        sinceIdRef.current = Math.max(sinceIdRef.current, res.message.id);
        return [...prev, res.message];
      });
      requestAnimationFrame(() => scrollToBottom(true));
    } catch (err: any) {
      alert(err?.message || 'Не удалось отправить сообщение');
    } finally {
      setSending(false);
    }
  };

  const handleTyping = (val: string) => {
    setText(val);
    if (!activeChatId) return;
    const now = Date.now();
    if (now - lastTypingSentRef.current > 3500) {
      lastTypingSentRef.current = now;
      void api(`/chats/${activeChatId}/typing`, { method: 'POST' }).catch(() => {});
    }
  };

  const toggleVoiceRecording = async () => {
    if (!activeChatId) return;
    if (recording && mediaRecRef.current) {
      setRecording(false);
      if (recordTimerRef.current) clearInterval(recordTimerRef.current);
      const rec = mediaRecRef.current;
      const blob = await new Promise<Blob>((resolve) => {
        rec.onstop = () => resolve(new Blob(recordChunksRef.current, { type: rec.mimeType || 'audio/webm' }));
        rec.stop();
      });
      rec.stream.getTracks().forEach((t) => t.stop());
      mediaRecRef.current = null;

      const ext = (blob.type || '').includes('mp4') || (blob.type || '').includes('aac') ? 'm4a' : 'webm';
      const fd = new FormData();
      fd.append('message_voice', blob, `voice-${Date.now()}.${ext}`);
      fd.append('message[voice_duration]', String(Math.max(1, recordSec)));
      if (replyTo) fd.append('message[parent_id]', String(replyTo.id));
      try {
        const res = await api<{ message: ChatMessage }>(`/chats/${activeChatId}/messages`, {
          method: 'POST',
          formData: fd,
        });
        setReplyTo(null);
        setMessages((prev) => [...prev, res.message]);
        sinceIdRef.current = Math.max(sinceIdRef.current, res.message.id);
        requestAnimationFrame(() => scrollToBottom(true));
      } catch (err: any) {
        alert(err?.message || 'Голосовое не отправлено');
      }
      return;
    }

    try {
      const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
      const rec = new MediaRecorder(stream);
      recordChunksRef.current = [];
      rec.ondataavailable = (e) => {
        if (e.data.size > 0) recordChunksRef.current.push(e.data);
      };
      rec.start(200);
      mediaRecRef.current = rec;
      setRecordSec(0);
      setRecording(true);
      recordTimerRef.current = window.setInterval(() => {
        setRecordSec((s) => s + 1);
      }, 1000);
    } catch {
      alert('Нет доступа к микрофону');
    }
  };

  const handleDeleteMessage = async (msg: ChatMessage, scope: 'me' | 'everyone') => {
    if (!activeChatId) return;
    await api(`/chats/${activeChatId}/messages/delete`, {
      method: 'POST',
      body: { message_ids: [msg.id], scope },
    });
    if (scope === 'me') {
      setMessages((prev) => prev.filter((m) => m.id !== msg.id));
    } else {
      setMessages((prev) =>
        prev.map((m) => (m.id === msg.id ? { ...m, deleted: true, text: 'Сообщение удалено', attachments: [] } : m)),
      );
    }
  };

  const handleForward = async (targetChatId: number) => {
    if (!activeChatId || !forwardMsg) return;
    await api(`/chats/${activeChatId}/messages/forward`, {
      method: 'POST',
      body: { message_ids: [forwardMsg.id], target_chat_id: targetChatId },
    });
    setForwardMsg(null);
  };

  const handlePinToggle = async () => {
    if (!activeChatId) return;
    const res = await api<{ pinned: boolean }>(`/chats/${activeChatId}/pin`, { method: 'POST' });
    setActiveChat((prev) => (prev ? { ...prev, pinned: res.pinned } : prev));
    setChats((prev) =>
      prev.map((c) => (c.id === activeChatId ? { ...c, pinned: res.pinned } : c)),
    );
  };

  const handleMuteToggle = async () => {
    if (!activeChatId) return;
    const res = await api<{ muted: boolean }>(`/chats/${activeChatId}/mute`, { method: 'POST' });
    setActiveChat((prev) => (prev ? { ...prev, muted: res.muted } : prev));
    setChats((prev) =>
      prev.map((c) => (c.id === activeChatId ? { ...c, muted: res.muted } : c)),
    );
  };

  const openNewGroupModal = async () => {
    setGroupTitle('');
    setGroupMembers([]);
    setShowNewGroup(true);
    const res = await api<{ users: Interlocutor[] }>('/chats/interlocutors');
    setInterlocutors(res.users || []);
  };

  const createGroupChat = async () => {
    if (!groupTitle.trim() || groupMembers.length === 0) return;
    try {
      const res = await api<{ chat: ChatSummary }>('/chats/group', {
        method: 'POST',
        body: { title: groupTitle.trim(), member_ids: groupMembers },
      });
      setShowNewGroup(false);
      await loadChats();
      void openChat(res.chat.id);
    } catch (err: any) {
      alert(err?.message || 'Не удалось создать группу');
    }
  };

  const startChatCall = async (video: boolean) => {
    if (!activeChatId || !activeChat) return;
    try {
      const conn = await api<CallConnection>(
        `/chats/${activeChatId}/calls/start?video=${video ? 1 : 0}`,
        { method: 'POST' },
      );
      onStartCall(conn, activeChat.title);
    } catch (err: any) {
      alert(err?.message || 'Не удалось начать звонок');
    }
  };

  const openNewDmModal = async () => {
    setShowNewDm(true);
    const res = await api<{ users: Interlocutor[] }>('/chats/interlocutors');
    setInterlocutors(res.users || []);
  };

  const createDirectChat = async (userId: number) => {
    const res = await api<{ chat: ChatSummary }>('/chats/direct', {
      method: 'POST',
      body: { user_id: userId },
    });
    setShowNewDm(false);
    await loadChats();
    void openChat(res.chat.id);
  };

  const filteredChats = useMemo(() => {
    const q = search.trim().toLowerCase();
    return chats.filter((c) => {
      if (filter === 'pinned' && !c.pinned) return false;
      if (filter === 'direct' && c.type !== 'direct') return false;
      if (q && !c.title.toLowerCase().includes(q) && !c.preview.toLowerCase().includes(q)) {
        return false;
      }
      return true;
    });
  }, [chats, filter, search]);

  return (
    <div className="workspace-pane">
      {/* Left Chat List */}
      <section className="list-sidebar">
        <div className="sidebar-head">
          <h2>Чаты</h2>
          <div style={{ display: 'flex', gap: 4 }}>
            {capabilities.can_start_direct && (
              <button
                type="button"
                className="icon-btn"
                onClick={openNewDmModal}
                title="Начать личный чат"
              >
                <UserPlus size={18} />
              </button>
            )}
            {capabilities.can_create_chat && (
              <button
                type="button"
                className="icon-btn"
                onClick={openNewGroupModal}
                title="Создать группу"
              >
                <Users size={18} />
              </button>
            )}
          </div>
        </div>

        <div className="search-box">
          <div className="search-input-wrap">
            <Search size={15} />
            <input
              className="search-input"
              placeholder="Поиск чатов..."
              value={search}
              onChange={(e) => setSearch(e.target.value)}
            />
          </div>
        </div>

        <div className="filter-tabs">
          <button
            type="button"
            className={`filter-pill ${filter === 'all' ? 'active' : ''}`}
            onClick={() => setFilter('all')}
          >
            Все
          </button>
          <button
            type="button"
            className={`filter-pill ${filter === 'pinned' ? 'active' : ''}`}
            onClick={() => setFilter('pinned')}
          >
            Закреплённые
          </button>
          <button
            type="button"
            className={`filter-pill ${filter === 'direct' ? 'active' : ''}`}
            onClick={() => setFilter('direct')}
          >
            Личные
          </button>
        </div>

        <div className="scroll-list">
          {filteredChats.map((c) => (
            <div
              key={c.id}
              className={`chat-row ${activeChatId === c.id ? 'active' : ''}`}
              onClick={() => openChat(c.id)}
            >
              <Avatar
                url={c.avatar.url}
                initials={c.avatar.initials}
                color={c.avatar.color}
                shape={c.avatar.shape}
                size={44}
              />
              <div className="chat-row-body">
                <div className="chat-row-top">
                  <span className="chat-row-title">
                    {c.pinned && <Pin size={11} style={{ marginRight: 4, color: 'var(--accent)' }} />}
                    {c.title}
                  </span>
                  <span className="chat-row-time">{c.updated_at || ''}</span>
                </div>
                <div className="chat-row-bottom">
                  <span className="chat-row-preview">{c.preview || 'Нет сообщений'}</span>
                  {c.unread > 0 && (
                    <span className={`unread-pill ${c.muted ? 'muted' : ''}`}>{c.unread}</span>
                  )}
                </div>
              </div>
            </div>
          ))}
        </div>
      </section>

      {/* Right Chat Stage */}
      <section
        className="chat-stage"
        onDragOver={(e) => e.preventDefault()}
        onDrop={(e) => {
          e.preventDefault();
          if (e.dataTransfer.files?.length) {
            setPendingFiles((prev) => [...prev, ...Array.from(e.dataTransfer.files)]);
          }
        }}
      >
        {!activeChat ? (
          <div className="empty-state">
            <div className="empty-icon">
              <Send size={28} />
            </div>
            <div style={{ fontSize: 17, fontWeight: 700, color: 'var(--text)' }}>
              Выберите чат для общения
            </div>
            <div style={{ fontSize: 13.5, maxWidth: 320 }}>
              Переписывайтесь с командой, отправляйте голосовые, файлы и запускайте видеозвонки.
            </div>
          </div>
        ) : (
          <>
            <header className="chat-header">
              <div className="chat-header-info">
                <Avatar
                  url={activeChat.avatar.url}
                  initials={activeChat.avatar.initials}
                  color={activeChat.avatar.color}
                  shape={activeChat.avatar.shape}
                  size={40}
                />
                <div style={{ minWidth: 0 }}>
                  <div className="chat-header-title">{activeChat.title}</div>
                  <div className="chat-header-sub">
                    {typingNames.length > 0 ? (
                      <span className="typing-text">{typingNames.join(', ')} печатает...</span>
                    ) : activeChat.type === 'direct' ? (
                      'Личный чат'
                    ) : (
                      'Групповой чат'
                    )}
                  </div>
                </div>
              </div>

              <div style={{ display: 'flex', alignItems: 'center', gap: 4 }}>
                <button
                  type="button"
                  className="icon-btn"
                  onClick={() => startChatCall(false)}
                  title="Аудиозвонок"
                >
                  <Phone size={18} />
                </button>
                <button
                  type="button"
                  className="icon-btn"
                  onClick={() => startChatCall(true)}
                  title="Видеозвонок"
                >
                  <Video size={18} />
                </button>
                <button
                  type="button"
                  className={`icon-btn ${activeChat.muted ? 'active' : ''}`}
                  onClick={handleMuteToggle}
                  title={activeChat.muted ? 'Включить уведомления' : 'Отключить уведомления'}
                >
                  {activeChat.muted ? <BellOff size={18} /> : <Bell size={18} />}
                </button>
                <button
                  type="button"
                  className={`icon-btn ${activeChat.pinned ? 'active' : ''}`}
                  onClick={handlePinToggle}
                  title={activeChat.pinned ? 'Открепить' : 'Закрепить'}
                >
                  <Pin size={18} />
                </button>
              </div>
            </header>

            <div
              className="messages-feed"
              ref={feedRef}
              onScroll={(e) => {
                const el = e.currentTarget;
                setShowScrollFab(el.scrollHeight - el.scrollTop - el.clientHeight > 240);
              }}
            >
              {hasMore && (
                <div style={{ textAlign: 'center', marginBottom: 10 }}>
                  <button type="button" className="btn btn-soft" onClick={loadOlder}>
                    Загрузить ранние сообщения
                  </button>
                </div>
              )}

              {loadingChat && messages.length === 0 && (
                <div style={{ textAlign: 'center', color: 'var(--text-muted)', padding: 24 }}>
                  Загрузка сообщений...
                </div>
              )}

              {messages.map((m) => {
                if (m.system) {
                  return (
                    <div key={m.id} className="msg-row system">
                      <div className="system-pill">{m.text}</div>
                    </div>
                  );
                }

                return (
                  <div key={m.id} className={`msg-row ${m.mine ? 'mine' : ''}`}>
                    {!m.mine && (
                      <Avatar
                        url={m.author.avatar_url}
                        initials={m.author.initials}
                        color={m.author.color}
                        size={32}
                      />
                    )}

                    <div className="msg-bubble">
                      {!m.mine && <div className="msg-author">{m.author.name}</div>}

                      {m.forwarded && (
                        <div style={{ fontSize: 11, opacity: 0.75, marginBottom: 4 }}>
                          Пересланное сообщение
                        </div>
                      )}

                      {m.parent && (
                        <div className="msg-reply">
                          <div style={{ fontWeight: 700 }}>{m.parent.author}</div>
                          <div style={{ opacity: 0.8 }}>{m.parent.preview}</div>
                        </div>
                      )}

                      {m.task && (
                        <div
                          onClick={() => onOpenTask?.(m.task!.id)}
                          style={{
                            padding: '5px 9px',
                            borderRadius: 8,
                            background: 'rgba(255,255,255,0.12)',
                            marginBottom: 6,
                            fontSize: 12.5,
                            cursor: 'pointer',
                            fontWeight: 600,
                          }}
                        >
                          Задача #{m.task.id}: {m.task.name}
                        </div>
                      )}

                      {m.attachments?.map((att) => {
                        if (att.kind === 'voice' || att.mime.startsWith('audio/')) {
                          return <VoicePlayer key={att.id} url={att.url} />;
                        }
                        if (att.kind === 'image' || att.mime.startsWith('image/')) {
                          const src = proxiedMediaUrl(att.url);
                          return (
                            <img
                              key={att.id}
                              src={src}
                              alt={att.name}
                              onClick={() => setLightboxUrl(src)}
                              style={{
                                maxWidth: 280,
                                maxHeight: 240,
                                borderRadius: 10,
                                marginTop: 4,
                                cursor: 'zoom-in',
                                display: 'block',
                              }}
                            />
                          );
                        }
                        return (
                          <div
                            key={att.id}
                            onClick={() => downloadAttachment(att.url, att.name)}
                            style={{
                              display: 'flex',
                              alignItems: 'center',
                              gap: 8,
                              padding: '6px 10px',
                              borderRadius: 9,
                              background: 'rgba(148,163,184,0.14)',
                              marginTop: 4,
                              cursor: 'pointer',
                              fontSize: 13,
                            }}
                          >
                            <FileText size={16} />
                            <span style={{ flex: 1, overflow: 'hidden', textOverflow: 'ellipsis' }}>
                              {att.name}
                            </span>
                            <Download size={14} />
                          </div>
                        );
                      })}

                      {m.text && (
                        <div
                          className="msg-text rich-html"
                          onClick={(e) => {
                            const target = e.target as HTMLElement;
                            if (target.tagName === 'IMG') {
                              setLightboxUrl((target as HTMLImageElement).src);
                            }
                          }}
                          dangerouslySetInnerHTML={{ __html: rewriteHtmlMedia(m.html || m.text) }}
                        />
                      )}

                      <div className="msg-meta">
                        <span>{m.created_label}</span>
                      </div>
                    </div>

                    {!m.deleted && (
                      <div className="msg-actions">
                        <button
                          type="button"
                          className="icon-btn"
                          onClick={() => setReplyTo(m)}
                          title="Ответить"
                        >
                          <Reply size={15} />
                        </button>
                        <button
                          type="button"
                          className="icon-btn"
                          onClick={() => setForwardMsg(m)}
                          title="Переслать"
                        >
                          <Forward size={15} />
                        </button>
                        <button
                          type="button"
                          className="icon-btn"
                          onClick={() => handleDeleteMessage(m, m.mine ? 'everyone' : 'me')}
                          title="Удалить"
                        >
                          <Trash2 size={15} />
                        </button>
                      </div>
                    )}
                  </div>
                );
              })}
            </div>

            {showScrollFab && (
              <button
                type="button"
                className="icon-btn"
                onClick={() => scrollToBottom(true)}
                style={{
                  position: 'absolute',
                  right: 22,
                  bottom: 84,
                  width: 40,
                  height: 40,
                  borderRadius: '50%',
                  background: 'var(--bg-sidebar)',
                  border: '1px solid var(--border-strong)',
                  boxShadow: 'var(--shadow-sm)',
                }}
              >
                <ArrowDown size={18} />
              </button>
            )}

            <div className="composer-wrap">
              {replyTo && (
                <div className="reply-banner">
                  <div style={{ minWidth: 0 }}>
                    <div style={{ fontWeight: 700, color: 'var(--accent)' }}>
                      Ответ: {replyTo.author.name}
                    </div>
                    <div
                      style={{
                        color: 'var(--text-secondary)',
                        whiteSpace: 'nowrap',
                        overflow: 'hidden',
                        textOverflow: 'ellipsis',
                      }}
                    >
                      {replyTo.text || 'Вложение'}
                    </div>
                  </div>
                  <button type="button" className="icon-btn" onClick={() => setReplyTo(null)}>
                    <X size={16} />
                  </button>
                </div>
              )}

              {pendingFiles.length > 0 && (
                <div style={{ display: 'flex', flexWrap: 'wrap', gap: 6, marginBottom: 8 }}>
                  {pendingFiles.map((f, i) => (
                    <span
                      key={i}
                      style={{
                        display: 'inline-flex',
                        alignItems: 'center',
                        gap: 6,
                        padding: '4px 10px',
                        borderRadius: 8,
                        background: 'var(--bg-surface)',
                        fontSize: 12,
                      }}
                    >
                      <ImageIcon size={13} />
                      {f.name}
                      <X
                        size={13}
                        style={{ cursor: 'pointer' }}
                        onClick={() => setPendingFiles((prev) => prev.filter((_, idx) => idx !== i))}
                      />
                    </span>
                  ))}
                </div>
              )}

              <div className="composer-row">
                <input
                  ref={fileInputRef}
                  type="file"
                  multiple
                  hidden
                  onChange={(e) => {
                    if (e.target.files?.length) {
                      setPendingFiles((prev) => [...prev, ...Array.from(e.target.files!)]);
                    }
                    e.target.value = '';
                  }}
                />
                <button
                  type="button"
                  className="icon-btn"
                  onClick={() => fileInputRef.current?.click()}
                  title="Прикрепить файл"
                >
                  <Paperclip size={19} />
                </button>

                {recording ? (
                  <div
                    style={{
                      flex: 1,
                      height: 40,
                      borderRadius: 12,
                      background: 'rgba(239, 68, 68, 0.14)',
                      color: 'var(--danger)',
                      display: 'flex',
                      alignItems: 'center',
                      padding: '0 14px',
                      fontWeight: 600,
                      fontSize: 13.5,
                    }}
                  >
                    Запись голосового... {Math.floor(recordSec / 60)}:
                    {String(recordSec % 60).padStart(2, '0')}
                  </div>
                ) : (
                  <textarea
                    className="composer-input"
                    rows={1}
                    placeholder={
                      mentionUsers.length
                        ? 'Напишите сообщение (@упоминание, Enter — отправить)...'
                        : 'Напишите сообщение (Enter — отправить)...'
                    }
                    value={text}
                    onChange={(e) => handleTyping(e.target.value)}
                    onKeyDown={(e) => {
                      if (e.key === 'Enter' && !e.shiftKey) {
                        e.preventDefault();
                        void sendMessage();
                      }
                    }}
                  />
                )}

                <button
                  type="button"
                  className={`icon-btn ${recording ? 'active' : ''}`}
                  onClick={toggleVoiceRecording}
                  title={recording ? 'Остановить и отправить' : 'Голосовое сообщение'}
                >
                  {recording ? <Square size={17} color="var(--danger)" /> : <Mic size={19} />}
                </button>

                {!recording && (
                  <button
                    type="button"
                    className="btn btn-primary"
                    style={{ height: 38, padding: '0 14px' }}
                    onClick={sendMessage}
                    disabled={sending || (!text.trim() && pendingFiles.length === 0)}
                  >
                    <Send size={16} />
                  </button>
                )}
              </div>
            </div>
          </>
        )}
      </section>

      {/* Lightbox */}
      {lightboxUrl && (
        <div className="modal-backdrop" onClick={() => setLightboxUrl(null)}>
          <img
            src={lightboxUrl}
            alt="Preview"
            style={{ maxWidth: '90vw', maxHeight: '90vh', borderRadius: 12 }}
          />
        </div>
      )}

      {/* Forward Modal */}
      {forwardMsg && (
        <div className="modal-backdrop" onClick={() => setForwardMsg(null)}>
          <div className="modal-card" onClick={(e) => e.stopPropagation()}>
            <div className="modal-head">
              <h3>Переслать сообщение</h3>
              <button type="button" className="icon-btn" onClick={() => setForwardMsg(null)}>
                <X size={18} />
              </button>
            </div>
            <div className="modal-body">
              {chats.map((c) => (
                <div key={c.id} className="chat-row" onClick={() => handleForward(c.id)}>
                  <Avatar
                    url={c.avatar.url}
                    initials={c.avatar.initials}
                    color={c.avatar.color}
                    size={36}
                  />
                  <div style={{ fontWeight: 600 }}>{c.title}</div>
                </div>
              ))}
            </div>
          </div>
        </div>
      )}

      {/* New Direct Chat Modal */}
      {showNewDm && (
        <div className="modal-backdrop" onClick={() => setShowNewDm(false)}>
          <div className="modal-card" onClick={(e) => e.stopPropagation()}>
            <div className="modal-head">
              <h3>Новый личный чат</h3>
              <button type="button" className="icon-btn" onClick={() => setShowNewDm(false)}>
                <X size={18} />
              </button>
            </div>
            <div className="modal-body">
              <input
                className="input"
                placeholder="Поиск сотрудника..."
                value={dmSearch}
                onChange={(e) => setDmSearch(e.target.value)}
                style={{ marginBottom: 12 }}
              />
              {interlocutors
                .filter((u) => u.label.toLowerCase().includes(dmSearch.toLowerCase()))
                .map((u) => (
                  <div key={u.id} className="chat-row" onClick={() => createDirectChat(u.id)}>
                    <Avatar url={u.avatar_url} initials={u.initials} color={u.color} size={38} />
                    <div style={{ flex: 1, fontWeight: 600 }}>{u.label}</div>
                    <Plus size={16} color="var(--accent)" />
                  </div>
                ))}
            </div>
          </div>
        </div>
      )}
      {/* New Group Modal */}
      {showNewGroup && (
        <div className="modal-backdrop" onClick={() => setShowNewGroup(false)}>
          <div className="modal-card" onClick={(e) => e.stopPropagation()}>
            <div className="modal-head">
              <h3>Создать групповой чат</h3>
              <button type="button" className="icon-btn" onClick={() => setShowNewGroup(false)}>
                <X size={18} />
              </button>
            </div>
            <div className="modal-body">
              <div className="field">
                <label>Название группы</label>
                <input
                  className="input"
                  placeholder="Например: Команда проекта"
                  value={groupTitle}
                  onChange={(e) => setGroupTitle(e.target.value)}
                />
              </div>
              <div style={{ fontSize: 12, fontWeight: 600, color: 'var(--text-secondary)', marginBottom: 8 }}>
                Участники ({groupMembers.length})
              </div>
              <div style={{ maxHeight: 240, overflowY: 'auto', marginBottom: 14 }}>
                {interlocutors.map((u) => {
                  const checked = groupMembers.includes(u.id);
                  return (
                    <div
                      key={u.id}
                      className={`chat-row ${checked ? 'active' : ''}`}
                      onClick={() =>
                        setGroupMembers((prev) =>
                          checked ? prev.filter((id) => id !== u.id) : [...prev, u.id],
                        )
                      }
                    >
                      <Avatar url={u.avatar_url} initials={u.initials} color={u.color} size={34} />
                      <div style={{ flex: 1, fontWeight: 600, fontSize: 13.5 }}>{u.label}</div>
                      <input type="checkbox" checked={checked} readOnly />
                    </div>
                  );
                })}
              </div>
              <button
                type="button"
                className="btn btn-primary btn-block"
                disabled={!groupTitle.trim() || groupMembers.length === 0}
                onClick={createGroupChat}
              >
                Создать группу
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};
