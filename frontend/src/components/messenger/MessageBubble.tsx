import { useMemo, useRef, useState, type ReactNode } from 'react';
import clsx from 'clsx';
import { Icon } from '@/components/icons/Icon';
import type { MessengerAttachment, MessengerConversation, MessengerMessage, MessengerParticipant } from '@/api/messenger';
import { ContextMenu, type MenuItem } from './ContextMenu';
import { ReactionBar } from './EmojiPicker';
import { VoicePlayer } from './VoicePlayer';
import { formatBytes, formatClock, fullName, reactorNames } from './utils';

/* ------------------------- safe rich text ------------------------- */

interface TextPart {
  type: 'text' | 'bold' | 'italic' | 'code' | 'link' | 'mention' | 'hashtag' | 'spoiler';
  text: string;
}

/** Lightweight, injection-safe formatter for **bold**, *italic*, `code`,
 * ```blocks```, links, @mentions, #hashtags and ||spoilers||. Produces
 * React nodes only — never dangerouslySetInnerHTML. */
function parseFormatting(input: string): TextPart[] {
  const parts: TextPart[] = [];
  // tokenize with a combined regex
  const re = /(\*\*[^*]+\*\*|\*[^*]+\*|`{3}[\s\S]*?`{3}|`[^`]+`|https?:\/\/[^\s<]+|@[A-Za-z0-9_\u0600-\u06FF.]+|#[^\s#]+|\|\|[^|]+\|\|)/g;
  let last = 0;
  let m: RegExpExecArray | null;
  while ((m = re.exec(input)) !== null) {
    if (m.index > last) parts.push({ type: 'text', text: input.slice(last, m.index) });
    const tok = m[0];
    if (tok.startsWith('**') && tok.endsWith('**') && tok.length > 4) parts.push({ type: 'bold', text: tok.slice(2, -2) });
    else if (tok.startsWith('*') && tok.endsWith('*') && tok.length > 2) parts.push({ type: 'italic', text: tok.slice(1, -1) });
    else if (tok.startsWith('```')) parts.push({ type: 'code', text: tok.slice(3, -3) });
    else if (tok.startsWith('`')) parts.push({ type: 'code', text: tok.slice(1, -1) });
    else if (tok.startsWith('http')) parts.push({ type: 'link', text: tok });
    else if (tok.startsWith('@')) parts.push({ type: 'mention', text: tok });
    else if (tok.startsWith('#')) parts.push({ type: 'hashtag', text: tok });
    else if (tok.startsWith('||')) parts.push({ type: 'spoiler', text: tok.slice(2, -2) });
    else parts.push({ type: 'text', text: tok });
    last = m.index + tok.length;
  }
  if (last < input.length) parts.push({ type: 'text', text: input.slice(last) });
  return parts;
}

function RichText({ text, onHashtag, onMention }: { text: string; onHashtag?: (h: string) => void; onMention?: (m: string) => void }) {
  const parts = useMemo(() => parseFormatting(text), [text]);
  return (
    <>
      {parts.map((p, i) => {
        if (p.type === 'bold') return <strong key={i} className="font-black">{p.text}</strong>;
        if (p.type === 'italic') return <em key={i}>{p.text}</em>;
        if (p.type === 'code') return (
          <code key={i} className="block overflow-x-auto rounded-lg bg-black/5 px-2.5 py-1.5 text-[12px] leading-6 dark:bg-white/10" dir="ltr">{p.text}</code>
        );
        if (p.type === 'link') return (
          <a key={i} href={p.text} target="_blank" rel="noopener noreferrer" className="underline decoration-1 underline-offset-2 opacity-90 hover:opacity-100 break-all" dir="ltr">{p.text}</a>
        );
        if (p.type === 'mention') return (
          <button key={i} onClick={() => onMention?.(p.text)} className="font-extrabold text-secondary dark:text-secondary-light">{p.text}</button>
        );
        if (p.type === 'hashtag') return (
          <button key={i} onClick={() => onHashtag?.(p.text.slice(1))} className="font-bold text-secondary dark:text-secondary-light">{p.text}</button>
        );
        if (p.type === 'spoiler') return <Spoiler key={i} text={p.text} />;
        return <span key={i}>{p.text}</span>;
      })}
    </>
  );
}

function Spoiler({ text }: { text: string }) {
  const [shown, setShown] = useState(false);
  return (
    <button
      onClick={() => setShown((s) => !s)}
      className={clsx('rounded px-1 transition-colors', shown ? 'bg-transparent' : 'bg-black/60 text-transparent select-none dark:bg-white/25 hover:bg-black/40')}
      title={shown ? '' : 'برای نمایش کلیک کنید'}
    >
      {text}
    </button>
  );
}

/* ------------------------- attachments ------------------------- */

function AttachmentGrid({ attachments, mine, onOpen }: { attachments: MessengerAttachment[]; mine: boolean; onOpen: (i: number) => void }) {
  const images = attachments.filter((a) => a.type === 'image');
  const videos = attachments.filter((a) => a.type === 'video');
  const docs = attachments.filter((a) => a.type !== 'image' && a.type !== 'video');
  const total = images.length + videos.length + docs.length;
  const gridClass = total === 1 ? '' : total === 2 ? 'grid-cols-2' : 'grid-cols-2 sm:grid-cols-3';

  return (
    <div className="mt-1.5 space-y-1.5">
      {(images.length > 0 || videos.length > 0) && (
        <div className={clsx('grid gap-1 overflow-hidden rounded-xl', gridClass)}>
          {images.map((a, i) => (
            <button key={i} onClick={() => onOpen(i)} className="group relative block aspect-square overflow-hidden bg-black/10 dark:bg-white/10">
              <img src={a.url} alt={a.name} loading="lazy" className="h-full w-full object-cover transition-transform duration-200 group-hover:scale-105" />
              {total > 1 && <span className="absolute inset-0 ring-1 ring-inset ring-white/10" />}
            </button>
          ))}
          {videos.map((a, i) => (
            <button key={`v${i}`} onClick={() => onOpen(images.length + i)} className="group relative flex aspect-square items-center justify-center overflow-hidden bg-black/20 dark:bg-white/10">
              <video src={a.url} className="h-full w-full object-cover" muted preload="metadata" />
              <span className="absolute inset-0 flex items-center justify-center bg-black/25"><span className="flex h-10 w-10 items-center justify-center rounded-full bg-white/90 text-primary"><Icon name="play" size={18} /></span></span>
            </button>
          ))}
        </div>
      )}
      {docs.map((a, i) => (
        <a key={`d${i}`} href={a.url} download className={clsx('flex items-center gap-2.5 rounded-xl border px-3 py-2.5', mine ? 'border-secondary/15 bg-white/40 dark:bg-white/10' : 'border-slate-200 dark:border-white/10')}>
          <span className={clsx('flex h-9 w-9 shrink-0 items-center justify-center rounded-lg', mine ? 'bg-secondary/15 text-secondary' : 'bg-secondary/10 text-secondary')}><Icon name="file" size={16} /></span>
          <span className="min-w-0 flex-1">
            <span className="block truncate text-xs font-bold">{a.name}</span>
            <span className="num text-[10px] opacity-60">{formatBytes(a.sizeBytes)}</span>
          </span>
          <Icon name="download" size={14} className="shrink-0 opacity-60" />
        </a>
      ))}
    </div>
  );
}

/* ------------------------- poll card ------------------------- */

function PollCard({ poll, myId, canVote, onVote, onClosePoll }: {
  poll: NonNullable<MessengerMessage['poll']>;
  myId: number;
  canVote: boolean;
  onVote: (optionId: number) => void;
  onClosePoll: () => void;
}) {
  const myVotes = poll.options.filter((o) => o.voters.includes(myId)).map((o) => o.id);
  const closed = poll.isClosed || (poll.closesAt ? new Date(poll.closesAt) <= new Date() : false);
  const total = poll.totalVotes || 1;
  const voted = myVotes.length > 0;

  return (
    <div className="mt-1.5 min-w-[230px] rounded-xl border border-slate-200/60 bg-white/60 p-2.5 dark:border-white/10 dark:bg-white/5">
      <p className="mb-2 text-xs font-extrabold">{poll.question}</p>
      <div className="space-y-1.5">
        {poll.options.map((o) => {
          const pct = Math.round((o.votes / total) * 100);
          const mine = myVotes.includes(o.id);
          const showResults = closed || voted || !canVote;
          return (
            <button
              key={o.id}
              disabled={!canVote || closed || voted}
              onClick={() => onVote(o.id)}
              className={clsx('relative block w-full overflow-hidden rounded-lg border px-2.5 py-1.5 text-right text-[11px] font-bold transition-colors',
                mine ? 'border-secondary bg-secondary/10' : 'border-slate-200 dark:border-white/10',
                (canVote && !closed && !voted) && 'hover:border-secondary')}
            >
              {showResults && (
                <span className="absolute inset-y-0 right-0 bg-secondary/10 transition-all" style={{ width: `${pct}%` }} />
              )}
              <span className="relative z-10 flex items-center justify-between gap-2">
                <span className="flex items-center gap-1.5">
                  {mine && <Icon name="check" size={12} className="text-secondary" />}
                  {o.text}
                </span>
                {showResults && <span className="num text-[10px] opacity-70">{pct.toLocaleString('fa-IR')}٪ ({o.votes.toLocaleString('fa-IR')})</span>}
              </span>
            </button>
          );
        })}
      </div>
      <div className="mt-1.5 flex items-center justify-between">
        <span className="num text-[10px] opacity-60">{poll.totalVotes.toLocaleString('fa-IR')} رأی{poll.isAnonymous ? ' • ناشناس' : ''}</span>
        {canVote && !closed && !voted && <span className="text-[10px] font-bold text-secondary">رأی دهید</span>}
        {voted && <span className="text-[10px] font-bold text-emerald-500">رأی شما ثبت شد</span>}
        {closed && <span className="text-[10px] font-bold text-slate-400">بسته شد</span>}
      </div>
    </div>
  );
}

/* ------------------------- bubble ------------------------- */

interface MessageBubbleProps {
  message: MessengerMessage;
  mine: boolean;
  myId: number;
  conversation: MessengerConversation;
  showSender: boolean;
  selectMode: boolean;
  selected: boolean;
  canAdmin: boolean;
  canVote: boolean;
  isPinned: boolean;
  onReply: (m: MessengerMessage) => void;
  onForward: (m: MessengerMessage) => void;
  onEdit: (m: MessengerMessage) => void;
  onDelete: (m: MessengerMessage, scope: 'me' | 'everyone') => void;
  onReact: (m: MessengerMessage, emoji: string) => void;
  onPin: (m: MessengerMessage) => void;
  onUnpin: (m: MessengerMessage) => void;
  onReport: (m: MessengerMessage) => void;
  onCopy: (m: MessengerMessage) => void;
  onSelectToggle: (m: MessengerMessage) => void;
  onOpenMedia: (m: MessengerMessage, index: number) => void;
  onScrollToMessage: (id: number) => void;
  onHashtag: (tag: string) => void;
  onVote: (m: MessengerMessage, optionId: number) => void;
  onClosePoll: (m: MessengerMessage) => void;
  onRetry: (m: MessengerMessage) => void;
  onShowReadBy?: (m: MessengerMessage) => void;
}

export function MessageBubble(props: MessageBubbleProps) {
  const {
    message, mine, myId, conversation, showSender, selectMode, selected, canAdmin,
    canVote, isPinned,
    onReply, onForward, onEdit, onDelete, onReact, onPin, onUnpin, onReport,
    onCopy, onSelectToggle, onOpenMedia, onScrollToMessage, onHashtag, onVote,
    onClosePoll, onRetry, onShowReadBy,
  } = props;

  const [menu, setMenu] = useState<{ x: number; y: number } | null>(null);
  const [quickReact, setQuickReact] = useState(false);
  const longPress = useRef<{ timer: ReturnType<typeof setTimeout> | null; moved: boolean; x: number; y: number }>({ timer: null, moved: false, x: 0, y: 0 });
  const failed = message.status === 'failed';

  const imageIndex = (i: number) => {
    const imgs = (message.attachments || []).filter((a) => a.type === 'image');
    const vids = (message.attachments || []).filter((a) => a.type === 'video');
    if (i < imgs.length) return i;
    return imgs.length + (i - imgs.length);
  };

  const menuItems = (): MenuItem[] => {
    const items: MenuItem[] = [];
    if (!selectMode) {
      items.push({ label: 'پاسخ', icon: <Icon name="reply" size={15} />, onClick: () => onReply(message) });
      items.push({ label: 'ارسال مجدد', icon: <Icon name="forward" size={15} />, onClick: () => onForward(message) });
      items.push({ label: 'کپی متن', icon: <Icon name="copy" size={15} />, onClick: () => onCopy(message) });
      if (mine && message.kind === 'text') items.push({ label: 'ویرایش', icon: <Icon name="edit" size={15} />, onClick: () => onEdit(message) });
      if (mine && (message.recipientCount ?? 0) > 0 && onShowReadBy) items.push({ label: 'وضعیت خواندن', icon: <Icon name="checks" size={15} />, onClick: () => onShowReadBy(message) });
      if (isPinned) {
        if (canAdmin) items.push({ label: 'خروج از سنجاق', icon: <Icon name="pin" size={15} />, onClick: () => onUnpin(message) });
      } else if (canAdmin) {
        items.push({ label: 'سنجاق پیام', icon: <Icon name="pin" size={15} />, onClick: () => onPin(message) });
      }
      if (mine || canAdmin) {
        items.push({ label: 'حذف برای من', icon: <Icon name="trash" size={15} />, onClick: () => onDelete(message, 'me') });
        items.push({ label: 'حذف برای همه', icon: <Icon name="trash" size={15} />, danger: true, onClick: () => onDelete(message, 'everyone') });
      }
      if (!mine) items.push({ label: 'گزارش', icon: <Icon name="flag" size={15} />, onClick: () => onReport(message) });
    }
    items.push({ label: selected ? 'لغو انتخاب' : 'انتخاب', icon: <Icon name="check" size={15} />, onClick: () => onSelectToggle(message) });
    return items;
  };

  const openMenu = (e: React.MouseEvent) => {
    e.preventDefault();
    setQuickReact(false);
    setMenu({ x: e.clientX, y: e.clientY });
  };

  const onTouchStart = (e: React.TouchEvent) => {
    const t = e.touches[0];
    longPress.current = { timer: null, moved: false, x: t.clientX, y: t.clientY };
    longPress.current.timer = setTimeout(() => {
      if (!longPress.current.moved) setMenu({ x: longPress.current.x, y: longPress.current.y });
    }, 450);
  };
  const onTouchMove = (e: React.TouchEvent) => {
    const t = e.touches[0];
    if (Math.abs(t.clientX - longPress.current.x) > 10 || Math.abs(t.clientY - longPress.current.y) > 10) {
      longPress.current.moved = true;
      if (longPress.current.timer) clearTimeout(longPress.current.timer);
    }
  };
  const onTouchEnd = () => {
    if (longPress.current.timer) clearTimeout(longPress.current.timer);
  };

  const mediaAttachments = (message.attachments || []).filter((a) => a.type === 'image' || a.type === 'video');
  const sender = message.sender as MessengerParticipant | undefined;
  const isVoice = message.kind === 'voice';
  const isSticker = message.kind === 'sticker';
  const isGif = message.kind === 'gif';
  // Read receipt: single blue check until every recipient has read the
  // message (recipientCount 0 = saved/self chat, always read).
  const isRead = !message.recipientCount || (message.readCount ?? 0) >= message.recipientCount;

  return (
    <div
      className={clsx('group relative flex w-full msg-enter', mine ? 'justify-start flex-row-reverse' : 'justify-end', selectMode && 'cursor-pointer')}
      onContextMenu={openMenu}
      onTouchStart={onTouchStart}
      onTouchMove={onTouchMove}
      onTouchEnd={onTouchEnd}
      onClick={() => { if (selectMode) onSelectToggle(message); }}
    >
      {/* selection check */}
      {selectMode && (
        <span className={clsx('flex h-5 w-5 shrink-0 items-center justify-center self-end rounded-full border-2 mb-1.5', mine ? 'ml-2' : 'mr-2', selected ? 'border-secondary bg-secondary text-white' : 'border-slate-300 dark:border-white/20')}>
          {selected && <Icon name="check" size={11} />}
        </span>
      )}

      <div
        className={clsx(
          'relative max-w-[85%] rounded-2xl px-3.5 py-2 text-sm leading-6 transition-all sm:max-w-[72%]',
          isSticker && '!rounded-none !border-0 !bg-transparent !p-0 !shadow-none',
          !isSticker && (mine
            ? 'rounded-bl-md border border-secondary/10 bg-[#EAF2FF] text-slate-800 dark:border-white/10 dark:bg-primary-light dark:text-slate-100 bubble-mine'
            : 'rounded-br-md border border-slate-200/60 bg-white text-slate-700 dark:border-white/10 dark:bg-slate-800/90 dark:text-slate-200 bubble-other'),
          failed && 'opacity-70',
          selected && (mine ? 'ring-2 ring-secondary ring-offset-2 ring-offset-[#eef1f6] dark:ring-offset-slate-900' : 'ring-2 ring-secondary ring-offset-2 ring-offset-[#eef1f6] dark:ring-offset-slate-900')
        )}
      >
        {/* status for sending */}
        {message.status === 'sending' && (
          <span className="absolute -top-3 left-3 flex items-center gap-1.5 rounded-full bg-secondary/20 backdrop-blur-sm px-2.5 py-1 text-[9px] font-bold text-secondary shadow-sm">
            <span className="relative flex h-2 w-2">
              <span className="absolute inline-flex h-full w-full animate-ping rounded-full bg-secondary opacity-75"></span>
              <span className="relative inline-flex h-2 w-2 rounded-full bg-secondary"></span>
            </span>
            در حال ارسال
          </span>
        )}
        {failed && (
          <button onClick={() => onRetry(message)} className="absolute -top-3 left-3 flex items-center gap-1.5 rounded-full bg-red-500/15 backdrop-blur-sm px-2.5 py-1 text-[9px] font-bold text-red-500 hover:bg-red-500/25 shadow-sm transition-all hover:scale-105">
            <Icon name="refresh" size={10} className="animate-spin" /> ارسال ناموفق — تلاش دوباره
          </button>
        )}

        {isPinned && (
          <div className={clsx('mb-1 flex items-center gap-1 text-[10px] font-extrabold', mine ? 'text-secondary/80' : 'text-secondary')}>
            <Icon name="pin" size={11} /> سنجاق‌شده
          </div>
        )}

        {/* forwarded banner */}
        {message.forwardedFrom && (
          <div className={clsx('mb-1 flex items-center gap-1.5 text-[11px] font-extrabold', mine ? 'text-secondary' : 'text-secondary')}>
            <Icon name="forward" size={12} />
            <span>ارسال مجدد از {message.forwardedFrom.senderName || 'پیام'}</span>
          </div>
        )}

        {/* reply quote */}
        {message.replyTo && (
          <button
            onClick={() => onScrollToMessage(message.replyTo!.id)}
            className={clsx('mb-1.5 flex w-full items-center gap-2 rounded-lg border-r-4 px-2.5 py-1.5 text-right text-xs', mine ? 'border-secondary/40 bg-secondary/10' : 'border-secondary/40 bg-secondary/5')}
          >
            <span className="min-w-0 flex-1">
              <span className={clsx('block font-extrabold opacity-90', mine ? 'text-secondary' : 'text-secondary')}>
                {message.replyTo.sender ? fullName(message.replyTo.sender) : 'پاسخ به'}
              </span>
              <span className="block truncate opacity-70">{message.replyTo.preview || 'پیوست'}</span>
            </span>
          </button>
        )}

        {/* sender name in groups */}
        {showSender && !mine && sender && (
          <p className="mb-0.5 text-[11px] font-extrabold text-secondary">{fullName(sender)}</p>
        )}

        {/* voice — custom Telegram-style player */}
        {isVoice && (message.attachments || [])[0] && (
          <VoicePlayer src={(message.attachments || [])[0].url} mine={mine} />
        )}

        {/* sticker / gif */}
        {isSticker && mediaAttachments[0] && (
          <img
            src={mediaAttachments[0].url}
            alt="استیکر"
            draggable={false}
            loading="lazy"
            className="block h-32 w-32 select-none object-contain drop-shadow-sm sm:h-36 sm:w-36"
          />
        )}
        {isGif && mediaAttachments[0] && (
          <button onClick={() => onOpenMedia(message, 0)} className="block overflow-hidden rounded-xl"><img src={mediaAttachments[0].url} alt="GIF" className="max-h-48 w-auto object-contain" loading="lazy" /></button>
        )}

        {/* text */}
        {message.content && !isSticker && (
          <p className="whitespace-pre-wrap break-words">
            <RichText text={message.content} onHashtag={onHashtag} />
          </p>
        )}

        {/* poll */}
        {message.poll && (
          <PollCard
            poll={message.poll}
            myId={myId}
            canVote={canVote}
            onVote={(oid) => onVote(message, oid)}
            onClosePoll={() => onClosePoll(message)}
          />
        )}

        {/* attachments — AttachmentGrid renders images, videos AND document chips, so gate on any attachment, not just media */}
        {(message.attachments?.length ?? 0) > 0 && !isVoice && !isSticker && !isGif && (
          <AttachmentGrid attachments={message.attachments} mine={mine} onOpen={(i) => onOpenMedia(message, imageIndex(i))} />
        )}

        {/* footer: time + edited + status — Telegram-style blue checkmarks */}
        <div className={clsx('mt-0.5 flex items-center justify-end gap-1 text-[10px]', isSticker && 'justify-start px-0.5 pt-1 text-slate-400/80', mine ? 'text-slate-400/90 dark:text-white/60' : 'text-slate-400')}>
          {message.isEdited && <span className="font-bold">ویرایش‌شده</span>}
          {message.silent && <Icon name="volumeOff" size={11} />}
          <span className="num">{formatClock(message.createdAt)}</span>
          {mine && (message.status === 'sent' || !message.status) && onShowReadBy && (message.recipientCount ?? 0) > 0 && (
            <button
              onClick={(e) => { e.stopPropagation(); onShowReadBy(message); }}
              title="خوانده‌شده توسط چه کسانی؟"
              aria-label="وضعیت خواندن پیام"
              className="-m-1 flex items-center rounded-md p-1 transition-transform hover:scale-125 active:scale-95"
            >
              {isRead
                ? <Icon name="checks" size={13} className="text-secondary" />
                : <Icon name="check" size={13} className="text-secondary" />}
            </button>
          )}
          {mine && (message.status === 'sent' || !message.status) && !(onShowReadBy && (message.recipientCount ?? 0) > 0) && (
            isRead
              ? <Icon name="checks" size={13} className="text-secondary" />
              : <Icon name="check" size={13} className="text-secondary" />
          )}
          {mine && message.status === 'sending' && <span className="text-[9px]">…</span>}
        </div>

        {/* reactions */}
        {message.reactionCounts && Object.keys(message.reactionCounts).length > 0 && (
          <div className={clsx('mt-1.5 flex flex-wrap items-center gap-1')}>
            {Object.entries(message.reactionCounts).map(([emoji, userIds]) => (
              <button
                key={emoji}
                onClick={() => onReact(message, emoji)}
                title={reactorNames(message, emoji, myId, conversation.participants)}
                className={clsx(
                  'reaction-pop flex items-center gap-1 rounded-full border px-2.5 py-1 text-xs transition-all hover:scale-110 active:scale-95',
                  userIds.includes(myId)
                    ? 'border-secondary/40 bg-secondary/10 shadow-sm shadow-secondary/10'
                    : 'border-slate-200/80 bg-white/90 dark:border-white/15 dark:bg-white/5 hover:border-secondary/30'
                )}
              >
                <span className="text-sm">{emoji}</span>
                <span className="num text-[10px] font-bold opacity-80">{userIds.length.toLocaleString('fa-IR')}</span>
              </button>
            ))}
          </div>
        )}

        {/* hover quick actions (desktop) */}
        {!selectMode && !failed && (
          <div className={clsx('absolute -top-3 hidden gap-0.5 rounded-full border border-slate-200/60 bg-white/95 p-0.5 shadow-e3 opacity-0 backdrop-blur-md transition-all duration-150 group-hover:opacity-100 group-hover:flex dark:border-white/10 dark:bg-slate-700/95', mine ? 'right-2' : 'left-2')}>
            <button onClick={() => setQuickReact((q) => !q)} aria-label="واکنش" className="flex h-7 w-7 items-center justify-center rounded-full text-slate-500 hover:bg-secondary/10 hover:text-secondary dark:text-slate-300 dark:hover:bg-secondary/20 transition-all hover:scale-110"><Icon name="heart" size={13} /></button>
            <button onClick={() => onReply(message)} aria-label="پاسخ" className="flex h-7 w-7 items-center justify-center rounded-full text-slate-500 hover:bg-secondary/10 hover:text-secondary dark:text-slate-300 dark:hover:bg-secondary/20 transition-all hover:scale-110"><Icon name="reply" size={13} /></button>
            <button onClick={() => onForward(message)} aria-label="ارسال مجدد" className="flex h-7 w-7 items-center justify-center rounded-full text-slate-500 hover:bg-secondary/10 hover:text-secondary dark:text-slate-300 dark:hover:bg-secondary/20 transition-all hover:scale-110"><Icon name="forward" size={13} /></button>
            <button onClick={openMenu} aria-label="بیشتر" className="flex h-7 w-7 items-center justify-center rounded-full text-slate-500 hover:bg-secondary/10 hover:text-secondary dark:text-slate-300 dark:hover:bg-secondary/20 transition-all hover:scale-110"><Icon name="dots" size={13} /></button>
          </div>
        )}

        {quickReact && (
          <ReactionBar
            className="absolute -top-12 left-0 z-20"
            onPick={(e) => onReact(message, e)}
            onClose={() => setQuickReact(false)}
          />
        )}
      </div>

      {menu && <ContextMenu x={menu.x} y={menu.y} items={menuItems()} onClose={() => setMenu(null)} />}
    </div>
  );
}

/** Renders a "deleted" placeholder bubble. */
export function DeletedBubble({ mine }: { mine: boolean }) {
  return (
    <div className={clsx('flex', mine ? 'justify-start flex-row-reverse' : 'justify-end')}>
      <div className={clsx('rounded-2xl px-3.5 py-1.5 text-xs italic opacity-60', mine ? 'bg-secondary/10 text-secondary/70' : 'bg-slate-100 text-slate-400 dark:bg-white/5 dark:text-slate-500')}>
        پیام حذف شد
      </div>
    </div>
  );
}
