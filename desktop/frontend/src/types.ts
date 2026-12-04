export type AppConfig = {
  server_url: string;
  token: string;
  user_json: string;
  theme: 'dark' | 'light';
  sound_enabled: boolean;
  notifications_enabled: boolean;
  minimize_to_tray: boolean;
};

export type User = {
  id: number;
  name: string;
  display_name: string;
  email: string;
  avatar_url?: string;
  initials: string;
  color: string;
  roles: string[];
};

export type Capabilities = {
  chats: boolean;
  my_tasks: boolean;
  calls: boolean;
  can_create_chat: boolean;
  can_start_direct: boolean;
  can_manage_invites: boolean;
  can_view_projects: boolean;
  can_create_tasks: boolean;
  is_guest_chat: boolean;
};

export type ProjectSummary = {
  id: number;
  name: string;
  code: string;
  description: string;
  total_tasks: number;
  active_tasks: number;
  completed_tasks: number;
};

export type UserInviteItem = {
  id: number;
  token: string;
  url: string;
  status: 'active' | 'used' | 'expired';
  expires_at?: string;
  expires_label?: string;
  used_at?: string;
  used_by_name?: string | null;
  creator_name?: string | null;
};

export type ChatSummary = {
  id: number;
  type: string;
  title: string;
  unread: number;
  muted: boolean;
  pinned: boolean;
  preview: string;
  last_id: number;
  updated_at?: string;
  avatar: { url: string; initials: string; color: string; shape: string };
};

export type ChatAttachment = {
  id: number;
  name: string;
  mime: string;
  kind: string;
  url: string;
};

export type ChatMessage = {
  id: number;
  chat_id: number;
  mine: boolean;
  system: boolean;
  deleted: boolean;
  text: string;
  html?: string;
  author: {
    id: number;
    name: string;
    initials: string;
    color: string;
    avatar_url?: string;
  };
  parent?: { id: number; author: string; preview: string } | null;
  task?: { id: number; name: string } | null;
  forwarded: boolean;
  attachments: ChatAttachment[];
  created_at?: string;
  created_label: string;
};

export type MentionUser = {
  id: number;
  name: string;
  aliases?: string[];
};

export type Interlocutor = {
  id: number;
  name: string;
  label: string;
  initials: string;
  color: string;
  avatar_url?: string;
};

export type TaskCard = {
  id: number;
  key?: string;
  name: string;
  status: string;
  status_label: string;
  status_color: string;
  priority?: string | number | null;
  project?: string | null;
  category?: string | null;
  queue?: string | null;
  executor?: string | null;
  role: string;
  end_datetime?: string | null;
  end_label?: string | null;
  description?: string;
  description_html?: string;
  creator?: string | null;
  estimation_hours?: number | null;
  hours_spent?: number | null;
  type_task?: string | null;
  attachments?: Array<{ id: number; name: string; url: string; mime: string }>;
  links?: Array<{
    id: number;
    type: string;
    related_id: number;
    related_key?: string;
    related_name?: string;
  }>;
  observers?: Array<{ id: number; name: string }>;
};

export type CommentCard = {
  id: number;
  text: string;
  html?: string;
  system: boolean;
  author: { id: number; name: string; initials: string; color: string };
  parent_id?: number | null;
  attachments: Array<{ id: number; name: string; url: string }>;
  created_at?: string;
  created_label: string;
};

export type StatusAction = {
  to: string;
  label: string;
  tone?: string;
  confirm?: string | null;
};

export type PipelineStep = {
  value: string;
  label: string;
  state: 'done' | 'current' | 'upcoming' | string;
};

export type CallConnection = {
  token: string;
  ws_url: string;
  room: string;
  call_id: number;
  video?: boolean;
  can_end?: boolean;
  me?: { id: number; name: string; avatar?: string; initials?: string; color?: string };
  roster?: Array<{ id: number; name: string; avatar?: string; initials?: string; color?: string }>;
};

export type PollResponse = {
  chats: ChatSummary[];
  messages: ChatMessage[];
  typing?: Array<{ id: number; name: string }>;
  presence?: Record<string, boolean>;
  active_call?: {
    id: number;
    chat_id: number;
    video: boolean;
    started_by?: string;
  } | null;
};
