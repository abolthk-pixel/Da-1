import { useEffect, useRef, useState } from 'react';
import clsx from 'clsx';
import { Icon } from '@/components/icons/Icon';
import { EmojiPicker } from './EmojiPicker';
import { VoiceRecorder } from './VoiceRecorder';
import { formatBytes } from './utils';

export interface PendingFile {
  name: string;
  sizeBytes: number;
  type: string;
  preview?: string;
  blob?: File;
}

export interface ComposerReply {
  id: number;
  content: string;
  senderName: string;
}

interface ComposerProps {
  value: string;
  onChange: (v: string) => void;
  onSend: () => void;
  onSendVoice: (blob: Blob) => void;
  onSendSticker: (url: string) => void;
  onAttach: (files: File[]) => void;
  onSchedule: () => void;
  onToggleSilent: () => void;
  silent: boolean;
  canSchedule: boolean;
  replyTo: ComposerReply | null;
  editing: ComposerReply | null;
  onCancelReplyEdit: () => void;
  pendingFiles: PendingFile[];
  onRemoveFile: (i: number) => void;
  sending: boolean;
  canSend: boolean;
  onTypingChange: (isTyping: boolean) => void;
  disabled?: boolean;
}

export function Composer(props: ComposerProps) {
  const {
    value, onChange, onSend, onSendVoice, onSendSticker, onAttach, onSchedule, onToggleSilent,
    silent, canSchedule, replyTo, editing, onCancelReplyEdit, pendingFiles,
    onRemoveFile, sending, canSend, onTypingChange, disabled,
  } = props;

  const [emojiOpen, setEmojiOpen] = useState(false);
  const [voiceOpen, setVoiceOpen] = useState(false);
  const fileRef = useRef<HTMLInputElement>(null);
  const taRef = useRef<HTMLTextAreaElement>(null);
  const typingSent = useRef<{ last: number; timer: ReturnType<typeof setTimeout> | null }>({ last: 0, timer: null });

  // auto-resize
  useEffect(() => {
    const ta = taRef.current;
    if (!ta) return;
    ta.style.height = 'auto';
    ta.style.height = `${Math.min(ta.scrollHeight, 160)}px`;
  }, [value]);

  const emitTyping = () => {
    const now = Date.now();
    if (now - typingSent.current.last > 2500) {
      typingSent.current.last = now;
      onTypingChange(true);
    }
    if (typingSent.current.timer) clearTimeout(typingSent.current.timer);
    typingSent.current.timer = setTimeout(() => onTypingChange(false), 3000);
  };

  useEffect(() => () => {
    if (typingSent.current.timer) clearTimeout(typingSent.current.timer);
  }, []);

  const handleKey = (e: React.KeyboardEvent<HTMLTextAreaElement>) => {
    if (e.key === 'Enter' && !e.shiftKey) {
      e.preventDefault();
      if (canSend && value.trim()) onSend();
    }
  };

  const onPickEmoji = (e: string) => {
    onChange(value + e);
    taRef.current?.focus();
  };

  if (voiceOpen) {
    return <VoiceRecorder onSend={onSendVoice} onCancel={() => setVoiceOpen(false)} />;
  }

  return (
    <div className="border-t border-slate-200/70 dark:border-white/10">
      {/* reply / edit banner */}
      {(replyTo || editing) && (
        <div className="flex items-center justify-between gap-2 border-b border-slate-200/70 bg-secondary/5 px-4 py-2 dark:border-white/10">
          <div className="min-w-0 flex-1">
            <p className="text-[11px] font-extrabold text-secondary">
              {editing ? 'ویرایش پیام' : `در حال پاسخ به ${replyTo?.senderName || ''}`}
            </p>
            <p className="truncate text-xs text-slate-500 dark:text-slate-400">{editing?.content || replyTo?.content || 'پیوست'}</p>
          </div>
          <button onClick={onCancelReplyEdit} aria-label="انصراف" className="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-red-500 dark:hover:bg-white/5"><Icon name="x" size={14} /></button>
        </div>
      )}

      {/* pending attachments */}
      {pendingFiles.length > 0 && (
        <div className="flex flex-wrap gap-2 border-b border-slate-200/70 px-4 py-2 dark:border-white/10">
          {pendingFiles.map((f, i) => (
            <div key={i} className="relative">
              {f.preview && f.type.startsWith('image/') ? (
                <img src={f.preview} alt={f.name} className="h-16 w-16 rounded-lg object-cover" />
              ) : (
                <div className="flex h-16 w-16 items-center justify-center rounded-lg bg-slate-100 text-slate-400 dark:bg-white/5">
                  <Icon name="file" size={20} />
                </div>
              )}
              <button
                onClick={() => onRemoveFile(i)}
                aria-label={`حذف ${f.name}`}
                className="absolute -left-1.5 -top-1.5 flex h-5 w-5 items-center justify-center rounded-full bg-slate-800 text-white shadow hover:bg-red-500"
              >
                <Icon name="x" size={10} />
              </button>
              <span className="absolute bottom-0 right-0 left-0 truncate rounded-b-lg bg-black/50 px-1 text-[9px] font-bold text-white">{f.name.length > 14 ? f.name.slice(0, 14) + '…' : f.name}</span>
            </div>
          ))}
        </div>
      )}

      {/* main row — Telegram-style key positioning: attach & emoji on the
          start (right in RTL), input in the middle, send/mic at the end. */}
      <div className="flex items-center gap-1.5 px-3 py-2.5">
        <input
          ref={fileRef}
          type="file"
          multiple
          className="hidden"
          onChange={(e) => {
            if (e.target.files?.length) onAttach(Array.from(e.target.files));
            e.target.value = '';
          }}
        />
        <button onClick={() => fileRef.current?.click()} disabled={disabled} aria-label="پیوست" className="shrink-0 rounded-full p-2 text-slate-400 transition-all hover:bg-secondary/10 hover:text-secondary hover:scale-110 active:scale-95 disabled:opacity-40 dark:hover:bg-white/5"><Icon name="plus" size={20} /></button>
        <button
          onClick={() => setEmojiOpen((o) => !o)}
          disabled={disabled}
          aria-label="ایموجی"
          className={clsx('shrink-0 rounded-full p-2 transition-all hover:scale-110 active:scale-95', emojiOpen ? 'bg-secondary/10 text-secondary' : 'text-slate-400 hover:bg-secondary/10 hover:text-secondary dark:hover:bg-white/5')}
        >
          <Icon name="sticker" size={19} />
        </button>

        <div className="relative min-w-0 flex-1">
          <textarea
            ref={taRef}
            rows={1}
            dir="auto"
            value={value}
            disabled={disabled}
            onChange={(e) => { onChange(e.target.value); emitTyping(); }}
            onKeyDown={handleKey}
            placeholder="پیام خود را بنویسید..."
            className="input min-h-[44px] resize-none !py-2.5 !pr-3.5 !rounded-2xl"
            aria-label="متن پیام"
          />
          {emojiOpen && <EmojiPicker onPick={onPickEmoji} onPickSticker={onSendSticker} onClose={() => setEmojiOpen(false)} />}
        </div>

        {canSchedule && (
          <button onClick={onSchedule} disabled={disabled} aria-label="زمان‌بندی ارسال" title="زمان‌بندی ارسال" className="hidden shrink-0 rounded-full p-2 text-slate-400 transition-all hover:bg-secondary/10 hover:text-secondary hover:scale-110 active:scale-95 disabled:opacity-40 sm:flex dark:hover:bg-white/5"><Icon name="schedule" size={18} /></button>
        )}
        <button
          onClick={onToggleSilent}
          disabled={disabled}
          aria-label="ارسال بی‌صدا"
          title="ارسال بی‌صدا"
          className={clsx('hidden shrink-0 rounded-full p-2 transition-all hover:scale-110 active:scale-95 sm:flex', silent ? 'bg-amber-50 text-amber-500' : 'text-slate-400 hover:bg-amber-50 hover:text-amber-500 dark:hover:bg-white/5')}
        >
          <Icon name={silent ? 'volumeOff' : 'volume'} size={18} />
        </button>

        {/* single round button: mic when empty → send when there is text (like Telegram) */}
        {!canSend ? (
          <button
            onClick={() => setVoiceOpen(true)}
            disabled={disabled}
            aria-label="پیام صوتی"
            className="flex h-11 w-11 shrink-0 items-center justify-center rounded-full text-slate-400 transition-all hover:bg-slate-100 hover:text-slate-600 active:scale-90 disabled:opacity-40 dark:hover:bg-white/10 dark:hover:text-slate-200"
          >
            <Icon name="mic" size={20} />
          </button>
        ) : (
          <button
            onClick={onSend}
            disabled={sending}
            aria-label="ارسال"
            className={clsx(
              'flex h-11 w-11 shrink-0 items-center justify-center rounded-full text-white transition-all duration-200',
              'bg-gradient-to-br from-secondary to-secondary-light shadow-lg shadow-secondary/30 hover:shadow-xl hover:shadow-secondary/40 active:scale-90',
              sending && 'animate-pulse'
            )}
          >
            {sending ? (
              <span className="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white" />
            ) : (
              <Icon name="send" size={17} className="-scale-x-100" />
            )}
          </button>
        )}
      </div>
    </div>
  );
}

export { formatBytes };
