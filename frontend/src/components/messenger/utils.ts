import type { MessengerConversation, MessengerParticipant } from '@/api/messenger';

export const ROLE_LABEL: Record<string, string> = {
  admin: 'مدیر',
  teacher: 'معلم',
  student: 'دانش‌آموز',
  parent: 'والدین',
};

let tempCounter = -1;
/** Negative temp ids for optimistic messages — replaced by the server id. */
export function nextTempId() {
  return tempCounter--;
}

export function formatBytes(bytes?: number | null) {
  if (!bytes) return '۰';
  const units = ['بایت', 'KB', 'MB', 'GB'];
  let i = 0;
  let v = bytes;
  while (v >= 1024 && i < units.length - 1) { v /= 1024; i++; }
  return `${Number(v.toFixed(v >= 100 ? 0 : 1)).toLocaleString('fa-IR')} ${units[i]}`;
}

export function formatClock(iso?: string | null) {
  if (!iso) return '';
  return new Date(iso).toLocaleTimeString('fa-IR', { hour: '2-digit', minute: '2-digit' });
}

/** Short label for list rows: امروز → time, otherwise day+time. */
export function formatListTime(iso?: string | null) {
  if (!iso) return '';
  const d = new Date(iso);
  const now = new Date();
  const sameDay = d.toDateString() === now.toDateString();
  if (sameDay) return formatClock(iso);
  const yesterday = new Date(now);
  yesterday.setDate(now.getDate() - 1);
  if (d.toDateString() === yesterday.toDateString()) return 'دیروز';
  return d.toLocaleDateString('fa-IR', { day: 'numeric', month: 'short' });
}

/** Date separator inside a conversation: امروز / دیروز / full Persian date. */
export function formatDateLabel(iso: string) {
  const d = new Date(iso);
  const now = new Date();
  if (d.toDateString() === now.toDateString()) return 'امروز';
  const yesterday = new Date(now);
  yesterday.setDate(now.getDate() - 1);
  if (d.toDateString() === yesterday.toDateString()) return 'دیروز';
  return d.toLocaleDateString('fa-IR', { day: 'numeric', month: 'long', year: 'numeric' });
}

export function formatFullTime(iso?: string | null) {
  if (!iso) return '';
  return new Date(iso).toLocaleString('fa-IR', { day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit' });
}

export function fullName(p?: Pick<MessengerParticipant, 'firstName' | 'lastName'> | null) {
  if (!p) return '';
  return `${p.firstName} ${p.lastName}`;
}

export function conversationTitle(c: MessengerConversation, myId: number) {
  if (c.type === 'group' || c.type === 'channel') return c.name || (c.type === 'channel' ? 'کانال' : 'گروه');
  if (c.type === 'saved') return 'پیام‌های ذخیره‌شده';
  const other = c.other || c.participants.find((p) => p.id !== myId);
  return other ? fullName(other) : 'گفتگو';
}

export function conversationSubtitle(c: MessengerConversation, myId: number): string {
  if (c.type === 'channel') return `${c.memberCount.toLocaleString('fa-IR')} عضو`;
  if (c.type === 'group') {
    const count = c.participants.filter((p) => p.id !== myId).length;
    return `${count.toLocaleString('fa-IR')} عضو`;
  }
  if (c.type === 'saved') return 'فقط برای شما';
  const other = c.other || c.participants.find((p) => p.id !== myId);
  return other ? ROLE_LABEL[other.role] || '' : '';
}

export function initials(p?: Pick<MessengerParticipant, 'firstName' | 'lastName'> | null) {
  if (!p) return '؟';
  return (p.firstName || '؟').charAt(0);
}

/** ISO → "آخرین بازدید ..." respecting the user's last-seen privacy flag
 * (the backend already hides the value when privacy requires it). */
export function lastSeenText(presence?: { online?: boolean; lastSeen?: string | null } | null) {
  if (!presence) return 'آفلاین';
  if (presence.online) return 'آنلاین';
  if (presence.lastSeen) {
    const d = new Date(presence.lastSeen);
    const now = new Date();
    const sameDay = d.toDateString() === now.toDateString();
    return `آخرین بازدید ${sameDay ? formatClock(presence.lastSeen) : d.toLocaleDateString('fa-IR', { day: 'numeric', month: 'short' })}`;
  }
  return 'آفلاین';
}

export function isAdminOf(myRole?: string | null) {
  return myRole === 'owner' || myRole === 'admin';
}

/** Rough "who reacted" label for reaction chips. */
export function reactorNames(message: { reactionCounts?: Record<string, number[]> }, emoji: string, myId: number, participants: MessengerParticipant[]) {
  const ids = message.reactionCounts?.[emoji] || [];
  const names = ids
    .filter((id) => id !== myId)
    .map((id) => {
      const p = participants.find((x) => x.id === id);
      return p ? fullName(p) : '';
    })
    .filter(Boolean);
  const mine = ids.includes(myId);
  if (!names.length) return mine ? 'شما' : '';
  return mine ? `شما، ${names.slice(0, 2).join('، ')}${names.length > 2 ? ' و دیگران' : ''}` : `${names.slice(0, 2).join('، ')}${names.length > 2 ? ' و دیگران' : ''}`;
}

export function isSameDay(a?: string | null, b?: string | null) {
  if (!a || !b) return false;
  return new Date(a).toDateString() === new Date(b).toDateString();
}
