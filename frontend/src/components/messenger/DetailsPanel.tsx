import { useState } from 'react';
import clsx from 'clsx';
import { Icon } from '@/components/icons/Icon';
import type { MessengerConversation, PresenceEntry } from '@/api/messenger';
import { formatBytes, formatFullTime, fullName, initials, isAdminOf, lastSeenText, ROLE_LABEL } from './utils';

type Tab = 'info' | 'media' | 'files' | 'links';

interface SharedData {
  media: { id: number; createdAt: string; attachments: { url: string; name: string; type: string; sizeBytes: number }[] }[];
  files: { id: number; createdAt: string; attachments: { url: string; name: string; type: string; sizeBytes: number }[]; content: string }[];
  links: { id: number; createdAt: string; content: string }[];
}

interface DetailsPanelProps {
  conversation: MessengerConversation;
  myId: number;
  presence: Record<string, PresenceEntry>;
  shared: SharedData | null;
  onClose: () => void;
  onOpenMedia: (url: string) => void;
  onToggleMute: () => void;
  onToggleArchive: () => void;
  onTogglePin: () => void;
  onMarkUnread: () => void;
  onBlock: () => void;
  onReport: () => void;
  onLeave: () => void;
  onDeleteConversation: () => void;
  onSyncSchoolGroup: () => void;
  onPromote: (userId: number) => void;
  onDemote: (userId: number) => void;
  onRemoveMember: (userId: number) => void;
  onSearchInConversation: (q: string) => void;
}

export function DetailsPanel(props: DetailsPanelProps) {
  const {
    conversation: c, myId, presence, shared, onClose, onOpenMedia,
    onToggleMute, onToggleArchive, onTogglePin, onMarkUnread, onBlock,
    onReport, onLeave, onDeleteConversation, onSyncSchoolGroup, onPromote,
    onDemote, onRemoveMember, onSearchInConversation,
  } = props;
  const [tab, setTab] = useState<Tab>('info');
  const [q, setQ] = useState('');
  const canAdmin = isAdminOf(c.myRole) || myId === c.createdBy;
  const isChannel = c.type === 'channel';
  const isSaved = c.type === 'saved';

  const other = c.other;
  const myState = c.myState || { isMuted: false, isArchived: false, isPinned: false };

  const actionBtn = (label: string, icon: Parameters<typeof Icon>[0]['name'], onClick: () => void, active?: boolean, danger?: boolean) => (
    <button
      key={label}
      onClick={onClick}
      className={clsx(
        'flex flex-col items-center gap-1.5 rounded-xl px-2.5 py-3 text-[10px] font-bold transition-all hover:scale-105 active:scale-95',
        danger ? 'text-red-500 hover:bg-red-50 dark:hover:bg-red-500/10'
          : active ? 'bg-secondary/10 text-secondary shadow-sm shadow-secondary/10' : 'text-slate-500 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-white/5'
      )}
    >
      <Icon name={icon} size={18} />
      <span>{label}</span>
    </button>
  );

  const tabs: { key: Tab; label: string }[] = [
    { key: 'info', label: 'اطلاعات' },
    { key: 'media', label: 'رسانه' },
    { key: 'files', label: 'فایل‌ها' },
    { key: 'links', label: 'لینک‌ها' },
  ];

  return (
    <aside className="flex w-full flex-col border-r border-slate-200/70 glass bg-white/80 dark:border-white/10 dark:bg-slate-900/60 md:w-80 md:shrink-0 lg:w-[320px]">
      {/* header */}
      <div className="flex items-center justify-between border-b border-slate-200/70 px-4 py-4 dark:border-white/10">
        <h3 className="text-base font-extrabold">جزئیات</h3>
        <button onClick={onClose} aria-label="بستن جزئیات" className="rounded-xl p-2 text-slate-400 hover:bg-secondary/10 hover:text-secondary dark:hover:bg-white/5 transition-all hover:scale-110"><Icon name="x" size={18} /></button>
      </div>

      <div className="flex-1 overflow-y-auto">
        {tab === 'info' && (
          <div className="space-y-4 p-4">
            {/* identity */}
            <div className="flex flex-col items-center pt-2 text-center">
              {c.avatarUrl ? (
                <img src={c.avatarUrl} alt="" className="h-20 w-20 rounded-full object-cover shadow-lg shadow-primary/20" />
              ) : isChannel ? (
                <span className="flex h-20 w-20 items-center justify-center rounded-full bg-gradient-to-br from-accent to-emerald-600 text-white shadow-lg shadow-accent/30"><Icon name="megaphone" size={34} /></span>
              ) : isSaved ? (
                <span className="flex h-20 w-20 items-center justify-center rounded-full bg-gradient-to-br from-primary to-secondary text-white shadow-lg shadow-primary/30"><Icon name="saved" size={34} /></span>
              ) : c.type === 'group' ? (
                <span className="flex h-20 w-20 items-center justify-center rounded-full bg-gradient-to-br from-secondary to-accent text-white shadow-lg shadow-secondary/30"><Icon name="users" size={34} /></span>
              ) : (
                <span className="flex h-20 w-20 items-center justify-center rounded-full bg-gradient-to-br from-primary to-secondary-light text-2xl font-extrabold text-white shadow-lg shadow-primary/30">{initials(other)}</span>
              )}
              <p className="mt-3 text-base font-extrabold">{c.type === 'direct' ? fullName(other) : c.name}</p>
              {other && (
                <p className="mt-1 text-xs text-slate-400">
                  {ROLE_LABEL[other.role] || ''}
                  {other.username ? ` • @${other.username}` : ''}
                </p>
              )}
              {c.type === 'direct' && other && (
                <p className={clsx('mt-1 text-[11px] font-bold', presence[other.id]?.online ? 'text-emerald-500' : 'text-slate-400')}>
                  {lastSeenText(presence[other.id])}
                </p>
              )}
              {c.description && <p className="mt-2 max-w-[240px] text-center text-xs leading-6 text-slate-500 dark:text-slate-400">{c.description}</p>}
            </div>

            {/* conversation search */}
            <div className="relative">
              <Icon name="search" size={14} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400" />
              <input
                className="input !pr-9"
                placeholder="جست‌وجو در گفتگو..."
                value={q}
                onChange={(e) => setQ(e.target.value)}
                onKeyDown={(e) => { if (e.key === 'Enter' && q.trim()) onSearchInConversation(q.trim()); }}
              />
            </div>

            {/* actions grid */}
            <div className="grid grid-cols-4 gap-1.5 rounded-2xl border border-slate-200/60 bg-white/50 p-2 dark:border-white/10 dark:bg-white/5">
              {actionBtn(myState.isMuted ? 'صدا' : 'بی‌صدا', myState.isMuted ? 'volume' : 'volumeOff', onToggleMute, myState.isMuted)}
              {actionBtn(myState.isArchived ? 'خروج از بایگانی' : 'بایگانی', 'archive', onToggleArchive, myState.isArchived)}
              {actionBtn(myState.isPinned ? 'سنجاق شده' : 'سنجاق', 'pin', onTogglePin, myState.isPinned)}
              {actionBtn('نخوانده', 'eye', onMarkUnread)}
            </div>

            {/* members */}
            {!isSaved && (c.type === 'group' || c.type === 'channel') && (
              <div>
                <div className="mb-2 flex items-center justify-between">
                  <h4 className="text-xs font-extrabold text-slate-400">
                    {isChannel ? 'مدیران و اعضا' : 'اعضا'} ({c.memberCount.toLocaleString('fa-IR')})
                  </h4>
                  {c.sourceType && (
                    <button onClick={onSyncSchoolGroup} className="flex items-center gap-1 text-[10px] font-bold text-secondary hover:underline">
                      <Icon name="refresh" size={11} /> همگام‌سازی با مدرسه
                    </button>
                  )}
                </div>
                <div className="space-y-1.5">
                  {c.participants.map((p) => (
                    <MemberRow
                      key={p.id}
                      p={{ ...p, role: c.memberRoles?.[p.id] || 'member' }}
                      presence={presence[p.id]}
                      myId={myId}
                      canAdmin={canAdmin}
                      onPromote={() => onPromote(p.id)}
                      onDemote={() => onDemote(p.id)}
                      onRemove={() => onRemoveMember(p.id)}
                    />
                  ))}
                </div>
              </div>
            )}

            {/* danger zone */}
            {!isSaved && (
              <div className="grid grid-cols-3 gap-1 rounded-2xl border border-red-200/50 p-2 dark:border-red-500/20">
                {other && actionBtn('گزارش', 'flag', onReport)}
                {other && actionBtn('مسدودسازی', 'ban', onBlock, false, true)}
                {actionBtn('خروج', 'logout2', onLeave, false, true)}
                {isChannel && canAdmin && actionBtn('حذف کانال', 'trash', onDeleteConversation, false, true)}
                {c.type === 'group' && canAdmin && actionBtn('حذف گروه', 'trash', onDeleteConversation, false, true)}
              </div>
            )}
          </div>
        )}

        {tab === 'media' && (
          <div className="p-3">
            {!shared ? (
              <p className="p-4 text-center text-xs text-slate-400">در حال بارگذاری...</p>
            ) : shared.media.length === 0 ? (
              <p className="p-6 text-center text-xs text-slate-400">رسانه‌ای به اشتراک گذاشته نشده است</p>
            ) : (
              <div className="grid grid-cols-3 gap-1.5">
                {shared.media.flatMap((m) => m.attachments.filter((a) => a.type === 'image' || a.type === 'video').map((a, i) => (
                  <button key={`${m.id}-${i}`} onClick={() => onOpenMedia(a.url)} className="group relative block aspect-square overflow-hidden rounded-lg bg-slate-100 dark:bg-white/5">
                    {a.type === 'video' ? (
                      <>
                        <video src={a.url} className="h-full w-full object-cover" muted preload="metadata" />
                        <span className="absolute inset-0 flex items-center justify-center bg-black/25 text-white"><Icon name="play" size={20} /></span>
                      </>
                    ) : (
                      <img src={a.url} alt={a.name} loading="lazy" className="h-full w-full object-cover transition-transform group-hover:scale-105" />
                    )}
                  </button>
                )))}
              </div>
            )}
          </div>
        )}

        {tab === 'files' && (
          <div className="space-y-1.5 p-3">
            {!shared ? (
              <p className="p-4 text-center text-xs text-slate-400">در حال بارگذاری...</p>
            ) : shared.files.length === 0 ? (
              <p className="p-6 text-center text-xs text-slate-400">فایلی به اشتراک گذاشته نشده است</p>
            ) : (
              shared.files.map((f) =>
                f.attachments.map((a, i) => (
                  <a key={`${f.id}-${i}`} href={a.url} download className="flex items-center gap-2.5 rounded-xl border border-slate-200 px-3 py-2.5 dark:border-white/10 hover:bg-slate-50 dark:hover:bg-white/5">
                    <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-secondary/10 text-secondary"><Icon name="file" size={16} /></span>
                    <span className="min-w-0 flex-1">
                      <span className="block truncate text-xs font-bold">{a.name}</span>
                      <span className="num text-[10px] text-slate-400">{formatBytes(a.sizeBytes)} • {formatFullTime(f.createdAt)}</span>
                    </span>
                    <Icon name="download" size={14} className="shrink-0 text-slate-400" />
                  </a>
                ))
              )
            )}
          </div>
        )}

        {tab === 'links' && (
          <div className="space-y-1.5 p-3">
            {!shared ? (
              <p className="p-4 text-center text-xs text-slate-400">در حال بارگذاری...</p>
            ) : shared.links.length === 0 ? (
              <p className="p-6 text-center text-xs text-slate-400">لینکی به اشتراک گذاشته نشده است</p>
            ) : (
              shared.links.map((l) => (
                <div key={l.id} className="rounded-xl border border-slate-200 px-3 py-2.5 dark:border-white/10">
                  <p className="mb-1 text-[10px] text-slate-400">{formatFullTime(l.createdAt)}</p>
                  {l.content.split(/\s+/).filter((w) => w.startsWith('http')).map((url, i) => (
                    <a key={i} href={url} target="_blank" rel="noopener noreferrer" className="block truncate text-xs font-bold text-secondary hover:underline" dir="ltr">{url}</a>
                  ))}
                </div>
              ))
            )}
          </div>
        )}
      </div>

      {/* tabs */}
      <div className="flex border-t border-slate-200/70 dark:border-white/10">
        {tabs.map((t) => (
          <button
            key={t.key}
            onClick={() => setTab(t.key)}
            className={clsx('flex-1 py-3 text-[11px] font-extrabold transition-all', tab === t.key ? 'border-b-2 border-secondary text-secondary' : 'text-slate-400 hover:text-slate-600 hover:bg-slate-50 dark:hover:text-slate-300 dark:hover:bg-white/5')}
          >
            {t.label}
          </button>
        ))}
      </div>
    </aside>
  );
}

function MemberRow({ p, presence, myId, canAdmin, onPromote, onDemote, onRemove }: {
  p: { id: number; firstName: string; lastName: string; role: string; avatarUrl?: string | null };
  presence?: PresenceEntry;
  myId: number;
  canAdmin: boolean;
  onPromote: () => void;
  onDemote: () => void;
  onRemove: () => void;
}) {
  const isMe = p.id === myId;
  const roleLabel = p.role === 'owner' ? 'مدیر اصلی' : p.role === 'admin' ? 'مدیر' : 'عضو';
  return (
    <div className="flex items-center gap-2.5 rounded-xl bg-slate-50/80 px-3 py-2.5 dark:bg-white/5 transition-all hover:bg-slate-100/80 dark:hover:bg-white/8">
      <span className="relative shrink-0">
        <span className="flex h-9 w-9 items-center justify-center rounded-full bg-gradient-to-br from-primary to-secondary-light text-xs font-bold text-white shadow-sm shadow-primary/15">{initials(p)}</span>
        {presence?.online && <span className="absolute bottom-0 left-0 h-2.5 w-2.5 rounded-full border-2 border-white bg-emerald-500 shadow-sm" />}
      </span>
      <div className="min-w-0 flex-1">
        <p className="flex items-center gap-1.5 truncate text-sm font-bold">
          {fullName(p)}
          {isMe && <span className="text-[9px] font-bold text-slate-400">(شما)</span>}
        </p>
        <p className="text-[10px] text-slate-400">
          {roleLabel}
          {p.role === 'owner' && ' 👑'}
        </p>
      </div>
      {canAdmin && !isMe && (
        <div className="flex items-center gap-0.5">
          {p.role !== 'owner' && (
            <button onClick={onPromote} title="ارتقا به مدیر" className="rounded-lg p-1.5 text-slate-400 hover:bg-secondary/10 hover:text-secondary transition-all hover:scale-110"><Icon name="crown" size={13} /></button>
          )}
          {p.role === 'admin' && (
            <button onClick={onDemote} title="حذف مدیر" className="rounded-lg p-1.5 text-slate-400 hover:bg-amber-50 hover:text-amber-500 transition-all hover:scale-110"><Icon name="users" size={13} /></button>
          )}
          <button onClick={onRemove} title="حذف از گفتگو" className="rounded-lg p-1.5 text-slate-400 hover:bg-red-50 hover:text-red-500 transition-all hover:scale-110"><Icon name="x" size={13} /></button>
        </div>
      )}
    </div>
  );
}
