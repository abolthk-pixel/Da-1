import { useMemo, useState, type ReactNode } from 'react';
import clsx from 'clsx';
import { Icon } from '@/components/icons/Icon';
import type { MessengerConversation, PresenceEntry, SearchResult } from '@/api/messenger';
import { Skeleton } from '@/components/ui/Skeleton';
import { Button } from '@/components/ui/Button';
import { conversationSubtitle, conversationTitle, formatListTime, fullName, initials } from './utils';

type Folder = 'all' | 'private' | 'groups' | 'channels' | 'unread';

const FOLDERS: { key: Folder; label: string }[] = [
  { key: 'all', label: 'همه' },
  { key: 'private', label: 'شخصی' },
  { key: 'groups', label: 'گروه‌ها' },
  { key: 'channels', label: 'کانال‌ها' },
  { key: 'unread', label: 'خوانده‌نشده' },
];

function Avatar({ c, myId, presence, size = 50 }: { c: MessengerConversation; myId: number; presence?: PresenceEntry; size?: number }) {
  const other = c.other || c.participants.find((p) => p.id !== myId);
  const style = { width: size, height: size };
  if (c.avatarUrl) {
    return <span className="relative block shrink-0"><img src={c.avatarUrl} alt="" className="rounded-full object-cover" style={style} /></span>;
  }
  if (c.type === 'channel') {
    return <span className="relative flex shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-accent to-emerald-600 font-extrabold text-white" style={style}><Icon name="megaphone" size={size * 0.45} /></span>;
  }
  if (c.type === 'group') {
    return <span className="relative flex shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-secondary to-accent font-extrabold text-white" style={style}><Icon name="users" size={size * 0.45} /></span>;
  }
  if (c.type === 'saved') {
    return <span className="relative flex shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-primary to-secondary font-extrabold text-white" style={style}><Icon name="saved" size={size * 0.45} /></span>;
  }
  return (
    <span className="relative block shrink-0">
      <span className="flex items-center justify-center rounded-full bg-gradient-to-br from-primary to-secondary-light text-sm font-extrabold text-white" style={style}>{initials(other)}</span>
      {presence?.online && (
        <span className="absolute bottom-0 left-0 h-3 w-3 rounded-full border-2 border-white bg-emerald-500 dark:border-slate-900" title="آنلاین" />
      )}
    </span>
  );
}

function previewText(c: MessengerConversation, myId: number, drafts: Record<number, string>) {
  const draft = drafts[c.id];
  if (draft) return `پیش‌نویس: ${draft.slice(0, 60)}`;
  if (!c.lastMessage) return c.type === 'channel' ? 'کانال جدید' : 'گفتگوی جدید';
  const prefix = c.lastMessage.senderId === myId ? 'شما: ' : c.type === 'group' || c.type === 'channel' ? `${fullName(c.participants.find((p) => p.id === c.lastMessage?.senderId) || null)}: ` : '';
  return prefix + (c.lastMessage.preview || c.lastMessage.content || '');
}

interface SidebarProps {
  conversations: MessengerConversation[];
  loading: boolean;
  myId: number;
  activeId: number | null;
  presence: Record<string, PresenceEntry>;
  drafts: Record<number, string>;
  /** On mobile, hide the sidebar entirely while a conversation is open. */
  hideOnMobile?: boolean;
  onOpen: (id: number) => void;
  onNewChat: () => void;
  onSaved: () => void;
  searchQuery: string;
  searchResults: SearchResult | null;
  searching: boolean;
  onSearchChange: (q: string) => void;
  onSearchOpen: (conversationId: number) => void;
  /** Open (or create) a direct conversation with a user found in search. */
  onOpenUser: (userId: number) => void;
}

export function Sidebar(props: SidebarProps) {
  const {
    conversations, loading, myId, activeId, presence, drafts, hideOnMobile, onOpen, onNewChat,
    onSaved, searchQuery, searchResults, searching, onSearchChange, onSearchOpen, onOpenUser,
  } = props;

  const [folder, setFolder] = useState<Folder>('all');

  const { pinned, archived, regular } = useMemo(() => {
    const p: MessengerConversation[] = [];
    const a: MessengerConversation[] = [];
    const r: MessengerConversation[] = [];
    for (const c of conversations) {
      if (c.myState?.isPinned) p.push(c);
      else if (c.myState?.isArchived) a.push(c);
      else r.push(c);
    }
    p.sort((x, y) => (y.myState?.pinOrder || 0) - (x.myState?.pinOrder || 0));
    return { pinned: p, archived: a, regular: r };
  }, [conversations]);

  const filtered = useMemo(() => {
    // pinned conversations are rendered in their own section above, so the
    // main list must not include them again (otherwise they appear twice).
    let list = [...regular];
    if (folder === 'private') list = list.filter((c) => c.type === 'direct');
    if (folder === 'groups') list = list.filter((c) => c.type === 'group');
    if (folder === 'channels') list = list.filter((c) => c.type === 'channel');
    if (folder === 'unread') list = list.filter((c) => c.unreadCount > 0);
    return list;
  }, [folder, pinned, regular]);

  const searchingActive = searchQuery.trim().length > 1;
  const totalUnread = conversations.reduce((n, c) => n + (c.unreadCount || 0), 0);

  const renderRow = (c: MessengerConversation) => (
    <button
      key={c.id}
      onClick={() => onOpen(c.id)}
      className={clsx(
        'chat-item conv-item-hover flex w-full items-center gap-3 px-3 py-2.5 text-right rounded-xl mx-1.5 my-[3px]',
        activeId === c.id && 'bg-secondary/8 dark:bg-secondary/12 shadow-sm'
      )}
    >
      <Avatar c={c} myId={myId} presence={c.type === 'direct' && c.other ? presence[c.other.id] : undefined} />
      <div className="min-w-0 flex-1">
        <div className="flex items-center justify-between gap-2">
          <p className="flex min-w-0 items-center gap-1.5 truncate text-sm font-extrabold">
            {conversationTitle(c, myId)}
            {c.myState?.isMuted && <Icon name="mute" size={12} className="shrink-0 text-slate-400" />}
            {c.type === 'saved' && <Icon name="saved" size={12} className="shrink-0 text-slate-400" />}
          </p>
          {c.lastMessage && (
            <span className="num flex shrink-0 items-center gap-1 text-[10px] text-slate-400">
              {c.unreadCount > 0 && <span className="h-1.5 w-1.5 rounded-full bg-secondary" />}
              {formatListTime(c.lastMessage.createdAt)}
            </span>
          )}
        </div>
        <div className="mt-0.5 flex items-center justify-between gap-2">
          <p className={clsx('truncate text-xs', c.unreadCount > 0 ? 'font-bold text-slate-700 dark:text-slate-200' : 'text-slate-400')}>
            {previewText(c, myId, drafts)}
          </p>
          {c.unreadCount > 0 && (
            <span className="num flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full bg-secondary px-1.5 text-[10px] font-extrabold text-white">
              {c.unreadCount.toLocaleString('fa-IR')}
            </span>
          )}
        </div>
      </div>
    </button>
  );

  return (
    <aside className={clsx(hideOnMobile ? 'hidden md:flex' : 'flex', 'w-full flex-col border-l border-slate-200/70 glass bg-white/80 dark:border-white/10 dark:bg-slate-900/60 md:w-80 md:shrink-0 lg:w-[340px]')}>
      {/* header — compact, Telegram-like: title on one side, new-chat pencil on the other */}
      <div className="flex items-center justify-between gap-2 border-b border-slate-200/70 px-4 py-3 dark:border-white/10">
        <h2 className="text-[17px] font-extrabold">پیام‌ها</h2>
        <div className="flex items-center gap-1">
          <button onClick={onSaved} title="پیام‌های ذخیره‌شده" aria-label="پیام‌های ذخیره‌شده" className="flex h-9 w-9 items-center justify-center rounded-full text-slate-400 hover:bg-secondary/10 hover:text-secondary dark:hover:bg-white/5 transition-all hover:scale-105"><Icon name="saved" size={17} /></button>
          <Button size="sm" onClick={onNewChat} className="!rounded-full !shadow-sm"><Icon name="plus" size={14} />گفتگوی جدید</Button>
        </div>
      </div>

      {/* search */}
      <div className="border-b border-slate-200/70 px-3 py-3 dark:border-white/10">
        <div className="relative">
          <Icon name="search" size={14} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 transition-colors peer-focus:text-secondary" />
          <input
            className="input !pr-9 !rounded-xl !border-slate-200/60 dark:!border-white/8 focus:!shadow-[0_0_0_3px_rgba(37,99,235,0.1)]"
            placeholder="جست‌وجو در پیام‌ها..."
            value={searchQuery}
            onChange={(e) => onSearchChange(e.target.value)}
            aria-label="جست‌وجو"
          />
        </div>
      </div>

      {/* folders */}
      {!searchingActive && (
        <div className="flex gap-1.5 overflow-x-auto border-b border-slate-200/70 px-3 py-2.5 dark:border-white/10 scrollbar-none">
          {FOLDERS.map((f) => (
            <button
              key={f.key}
              onClick={() => setFolder(f.key)}
              className={clsx(
                'shrink-0 rounded-full px-3.5 py-1.5 text-[11px] font-extrabold transition-all duration-200',
                folder === f.key
                  ? 'bg-gradient-to-r from-primary to-primary-light text-white shadow-sm shadow-primary/20'
                  : 'text-slate-500 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-white/8 dark:hover:text-slate-300'
              )}
            >
              {f.label}
              {f.key === 'unread' && totalUnread > 0 && (
                <span className="num mr-1 inline-flex h-4 min-w-4 items-center justify-center rounded-full bg-white/25 px-1 text-[9px] font-bold">{totalUnread.toLocaleString('fa-IR')}</span>
              )}
            </button>
          ))}
        </div>
      )}

      {/* list */}
      <div className="flex-1 overflow-y-auto pb-2">
        {searchingActive ? (
          <SearchResults results={searchResults} searching={searching} onOpen={onSearchOpen} onOpenUser={onOpenUser} myId={myId} />
        ) : loading ? (
          <div className="space-y-3 px-3 py-4">
            {Array.from({ length: 6 }).map((_, i) => (
              <div key={i} className="flex items-center gap-3">
                <div className="skeleton-shimmer h-12 w-12 shrink-0 rounded-full" />
                <div className="flex-1 space-y-2">
                  <div className="skeleton-shimmer h-3 w-3/4 rounded-full" />
                  <div className="skeleton-shimmer h-2.5 w-1/2 rounded-full" />
                </div>
              </div>
            ))}
          </div>
        ) : (
          <>
            {pinned.length > 0 && (
              <SectionLabel icon={<Icon name="pin" size={12} />} text={`سنجاق‌شده (${pinned.length.toLocaleString('fa-IR')})`} />
            )}
            {pinned.map(renderRow)}
            {filtered.length === 0 && pinned.length === 0 && (
              <div className="p-6 text-center">
                <Icon name="communications" size={30} className="mx-auto mb-2 text-slate-300 dark:text-slate-600" />
                <p className="text-sm font-extrabold text-slate-500 dark:text-slate-400">گفتگویی یافت نشد</p>
                <p className="mt-1 text-xs text-slate-400">با «گفتگوی جدید» شروع کنید یا از دسته‌های بالا استفاده کنید</p>
              </div>
            )}
            {filtered.map(renderRow)}
            {archived.length > 0 && (
              <>
                <SectionLabel icon={<Icon name="archive" size={12} />} text={`بایگانی‌شده (${archived.length.toLocaleString('fa-IR')})`} />
                {archived.slice(0, 3).map(renderRow)}
                {archived.length > 3 && (
                  <button onClick={() => setFolder('all')} className="w-full px-6 py-2 text-center text-[11px] font-bold text-secondary hover:underline">
                    نمایش همه‌ی بایگانی‌شده‌ها
                  </button>
                )}
              </>
            )}
          </>
        )}
      </div>
    </aside>
  );
}

function SectionLabel({ icon, text }: { icon: ReactNode; text: string }) {
  return (
    <div className="flex items-center gap-1.5 px-4 pb-1 pt-3 text-[10px] font-extrabold uppercase tracking-wide text-slate-400">
      {icon}
      <span>{text}</span>
    </div>
  );
}

function SearchResults({ results, searching, onOpen, onOpenUser, myId }: {
  results: SearchResult | null;
  searching: boolean;
  onOpen: (id: number) => void;
  onOpenUser: (userId: number) => void;
  myId: number;
}) {
  if (searching) return <div className="space-y-2 p-3">{Array.from({ length: 3 }).map((_, i) => <Skeleton key={i} className="h-12 rounded-xl" />)}</div>;
  if (!results) return <p className="p-4 text-center text-xs text-slate-400">در حال جست‌وجو…</p>;
  const hasAny = results.conversations.length || results.messages.length || results.users.length;
  if (!hasAny) return <p className="p-6 text-center text-xs text-slate-400">نتیجه‌ای یافت نشد</p>;

  return (
    <>
      {results.users.length > 0 && (
        <>
          <SectionLabel icon={<Icon name="users" size={12} />} text="کاربران" />
          {results.users.map((u) => (
            <button key={`u${u.id}`} onClick={() => onOpenUser(u.id)} className="flex w-full items-center gap-3 px-3 py-2.5 text-right hover:bg-slate-50 dark:hover:bg-white/5">
              <span className="flex h-10 w-10 items-center justify-center rounded-full bg-secondary/15 text-secondary"><Icon name="mail" size={15} /></span>
              <div className="min-w-0">
                <p className="truncate text-sm font-extrabold">{fullName(u)}</p>
                <p className="text-[10px] text-slate-400">@{u.username}</p>
              </div>
            </button>
          ))}
        </>
      )}
      {results.conversations.length > 0 && (
        <>
          <SectionLabel icon={<Icon name="communications" size={12} />} text="گفتگوها" />
          {results.conversations.map((c) => (
            <button key={`c${c.id}`} onClick={() => onOpen(c.id)} className="flex w-full items-center gap-3 px-3 py-2.5 text-right hover:bg-slate-50 dark:hover:bg-white/5">
              <Avatar c={c} myId={myId} size={38} />
              <div className="min-w-0 flex-1">
                <p className="truncate text-sm font-extrabold">{conversationTitle(c, myId)}</p>
                <p className="truncate text-xs text-slate-400">{conversationSubtitle(c, myId)}</p>
              </div>
            </button>
          ))}
        </>
      )}
      {results.messages.length > 0 && (
        <>
          <SectionLabel icon={<Icon name="mail" size={12} />} text="پیام‌ها" />
          {results.messages.map((m) => (
            <button key={`m${m.id}`} onClick={() => onOpen(m.conversationId)} className="flex w-full items-center gap-3 px-3 py-2.5 text-right hover:bg-slate-50 dark:hover:bg-white/5">
              <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-secondary/15 text-secondary"><Icon name="mail" size={14} /></span>
              <div className="min-w-0 flex-1">
                <p className="truncate text-sm font-bold">{m.Conversation?.name || (m.sender ? fullName(m.sender) : 'پیام')}</p>
                <p className="truncate text-xs text-slate-400">{m.content || 'پیوست'}</p>
              </div>
              <span className="num shrink-0 text-[10px] text-slate-400">{formatListTime(m.createdAt)}</span>
            </button>
          ))}
        </>
      )}
    </>
  );
}
