import { useMemo, useState } from 'react';
import clsx from 'clsx';
import { Icon } from '@/components/icons/Icon';
import { StickerPanel } from './StickerPanel';

const EMOJI_GROUPS: { name: string; emojis: string[] }[] = [
  {
    name: 'متداول',
    emojis: ['👍', '👎', '❤️', '😂', '😮', '😢', '🎉', '🔥', '🙏', '💯', '👏', '😊', '😍', '🤔', '😴', '🥳', '😅', '🤝'],
  },
  {
    name: 'چهره‌ها',
    emojis: ['😀', '😃', '😄', '😁', '😆', '😅', '🤣', '😂', '🙂', '😉', '😊', '😇', '🥰', '😍', '🤩', '😘', '😗', '😚', '😙', '😋', '😛', '😜', '🤪', '😝', '🤑', '🤗', '🤭', '🤫', '🤔', '😐', '😑', '😶', '😏', '😒', '🙄', '😬', '😌', '😔', '😪', '🤤', '😷', '🤒', '🤕', '🤢', '🤮', '🥵', '🥶', '😵', '🤯', '😎', '🥸', '🤠', '😳', '🥺', '😢', '😭', '😤', '😠', '😡', '🤬', '😱', '😨', '😰', '😥', '😓', '🤗', '🤔', '🤭', '🤫', '🤥', '😶', '😐', '😑', '😬', '🙄', '😯', '😦', '😧', '😮', '😲', '🥱', '😴', '🤤', '😪', '😵', '🤐', '🥴', '🤢', '🤮', '🤧', '😷', '🤒', '🤕', '🤑', '🤠', '😈', '👿', '🤡', '💩', '👻', '💀', '👽', '🤖', '🎃', '😺', '😸', '😹', '😻', '😼', '😽', '🙀', '😿', '😾'],
  },
  {
    name: 'اشارات',
    emojis: ['👋', '🤚', '✋', '🖖', '👌', '🤌', '🤏', '✌️', '🤞', '🤟', '🤘', '🤙', '👈', '👉', '👆', '👇', '☝️', '✍️', '👏', '🙏', '🤝', '💪', '🦾', '👍', '👎', '👊', '✊', '🤛', '🤜', '👐', '🤲', '🙌', '👏', '🤳', '💅', '🤳'],
  },
  {
    name: 'طبیعت',
    emojis: ['🐶', '🐱', '🐭', '🐹', '🐰', '🦊', '🐻', '🐼', '🐨', '🐯', '🦁', '🐮', '🐷', '🐸', '🐵', '🐔', '🐧', '🐦', '🐤', '🦆', '🦅', '🦉', '🐴', '🦄', '🐝', '🦋', '🐌', '🐞', '🐢', '🐍', '🦎', '🐙', '🦑', '🦀', '🐬', '🐳', '🐋', '🦈', '🐊', '🌵', '🌲', '🌳', '🌴', '🌱', '🌿', '☘️', '🍀', '🍁', '🍂', '🌸', '🌺', '🌻', '🌹', '🥀', '🌷', '🌾', '💐', '🌍', '🌎', '🌏', '🌕', '🌙', '⭐', '🌟', '💫', '☀️', '⛅', '☁️', '❄️', '🌈'],
  },
  {
    name: 'غذا',
    emojis: ['🍏', '🍎', '🍐', '🍊', '🍋', '🍌', '🍉', '🍇', '🍓', '🍈', '🍒', '🍑', '🥭', '🍍', '🥥', '🥝', '🍅', '🥑', '🥦', '🥬', '🥒', '🌽', '🥕', '🧄', '🧅', '🥔', '🍠', '🥐', '🥯', '🍞', '🥖', '🥨', '🧀', '🥚', '🍳', '🧈', '🥞', '🧇', '🥓', '🥩', '🍗', '🍖', '🌭', '🍔', '🍟', '🍕', '🥪', '🌮', '🌯', '🍣', '🍱', '🍜', '🍲', '🍛', '🍝', '🍤', '🍙', '🍚', '🍘', '🍥', '🥠', '🍢', '🍡', '🍧', '🍨', '🍦', '🥧', '🍰', '🎂', '🍮', '🍭', '🍬', '🍫', '🍿', '🍩', '🍪', '🍯', '🍎', '☕', '🍵', '🧃', '🥤', '🧋', '🍺', '🍻', '🥂', '🍷'],
  },
  {
    name: 'اشیاء',
    emojis: ['⌚', '📱', '💻', '⌨️', '🖥️', '🖨️', '🖱️', '💽', '💾', '💿', '📀', '📷', '📸', '📹', '🎥', '📽️', '🎞️', '📞', '☎️', '📟', '📠', '📺', '📻', '🎙️', '🎚️', '📻', '🔋', '🔌', '💡', '🔦', '🕯️', '🧯', '🪔', '🗑️', '🛢️', '💸', '💵', '💴', '💶', '💷', '💰', '💳', '🧾', '✉️', '📧', '📨', '📩', '📤', '📥', '📦', '📫', '📪', '📬', '📭', '📮', '📝', '📄', '📃', '📑', '📊', '📈', '📉', '🗒️', '📋', '📌', '📍', '📎', '🖇️', '📏', '📐', '✂️', '🗃️', '🗄️', '🗑️', '🔒', '🔓', '🔏', '🔐', '🔑', '🔨', '🪓', '⛏️', '⚒️', '🛠️', '🔧', '🔩', '⚙️', '🧰', '🔪', '🗡️', '⚔️', '🛡️'],
  },
  {
    name: 'نمادها',
    emojis: ['❤️', '🧡', '💛', '💚', '💙', '💜', '🖤', '🤍', '🤎', '💔', '❣️', '💕', '💞', '💓', '💗', '💖', '💘', '💝', '💟', '♥️', '💯', '✅', '❌', '❓', '❗', '💢', '💬', '💭', '🗨️', '🔴', '🟠', '🟡', '🟢', '🔵', '🟣', '⚫', '⚪', '🟤', '🔺', '🔻', '🔸', '🔹', '🔶', '🔷', '🏁', '🚩', '🎌', '🏴', '🇮🇷'],
  },
];

const RECENT_KEY = 'messenger.recentEmojis';

function loadRecent(): string[] {
  try {
    const raw = localStorage.getItem(RECENT_KEY);
    const arr = raw ? JSON.parse(raw) : [];
    return Array.isArray(arr) ? arr.slice(0, 24) : [];
  } catch {
    return [];
  }
}

function saveRecent(list: string[]) {
  try {
    localStorage.setItem(RECENT_KEY, JSON.stringify(list.slice(0, 24)));
  } catch {
    /* ignore */
  }
}

interface EmojiPickerProps {
  onPick: (emoji: string) => void;
  onPickSticker: (url: string) => void;
  onClose: () => void;
}

export function EmojiPicker({ onPick, onPickSticker, onClose }: EmojiPickerProps) {
  const [tab, setTab] = useState<'emoji' | 'sticker'>('emoji');
  const [q, setQ] = useState('');
  const [recent, setRecent] = useState<string[]>(loadRecent);

  const groups = useMemo(() => {
    const all = [{ name: 'اخیر', emojis: recent }, ...EMOJI_GROUPS];
    if (!q.trim()) return all;
    const needle = q.trim();
    return all
      .map((g) => ({ ...g, emojis: g.emojis.filter((e) => e.includes(needle)) }))
      .filter((g) => g.emojis.length);
  }, [q, recent]);

  const pick = (emoji: string) => {
    const next = [emoji, ...recent.filter((e) => e !== emoji)];
    saveRecent(next);
    setRecent(next);
    onPick(emoji);
  };

  const pickSticker = (url: string) => {
    onPickSticker(url);
    onClose();
  };

  return (
    <div className="absolute bottom-full right-0 z-30 mb-2 w-[300px] max-w-[calc(100vw-2rem)] rounded-2xl border border-slate-200/70 bg-white/98 shadow-e4 backdrop-blur-md dark:border-white/10 dark:bg-slate-900/98">
      {/* tab bar — emoji / stickers like Telegram */}
      <div className="flex gap-1 border-b border-slate-100 p-1.5 dark:border-white/5">
        <button
          onClick={() => setTab('emoji')}
          className={clsx('flex flex-1 items-center justify-center gap-1.5 rounded-lg py-1.5 text-[11px] font-extrabold transition-colors', tab === 'emoji' ? 'bg-secondary/10 text-secondary' : 'text-slate-400 hover:bg-slate-100 dark:hover:bg-white/5')}
        >
          <span className="text-sm leading-none">🙂</span>
          ایموجی
        </button>
        <button
          onClick={() => setTab('sticker')}
          className={clsx('flex flex-1 items-center justify-center gap-1.5 rounded-lg py-1.5 text-[11px] font-extrabold transition-colors', tab === 'sticker' ? 'bg-secondary/10 text-secondary' : 'text-slate-400 hover:bg-slate-100 dark:hover:bg-white/5')}
        >
          <Icon name="sticker" size={14} />
          استیکر
        </button>
      </div>

      {tab === 'emoji' ? (
        <>
          <div className="border-b border-slate-100 p-2 dark:border-white/5">
            <input
              autoFocus
              value={q}
              onChange={(e) => setQ(e.target.value)}
              placeholder="جست‌وجوی ایموجی..."
              className="w-full rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs outline-none focus:border-secondary dark:border-white/10 dark:bg-white/5"
            />
          </div>
          <div className="max-h-56 overflow-y-auto p-2">
        {groups.length === 0 && <p className="p-3 text-center text-xs text-slate-400">ایموجی‌ای یافت نشد</p>}
        {groups.map((g) => (
          <div key={g.name} className="mb-1.5">
            <p className="mb-1 px-1 text-[10px] font-extrabold text-slate-400">{g.name}</p>
            <div className="flex flex-wrap">
              {g.emojis.map((e) => (
                <button
                  key={e}
                  onClick={() => pick(e)}
                  className="flex h-8 w-8 items-center justify-center rounded-lg text-lg transition-colors hover:bg-slate-100 dark:hover:bg-white/10"
                  aria-label={e}
                >
                  {e}
                </button>
              ))}
            </div>
          </div>
        ))}
      </div>
      <div className="flex justify-end border-t border-slate-100 p-1.5 dark:border-white/5">
        <button onClick={onClose} className="rounded-lg px-3 py-1 text-[11px] font-bold text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">
          بستن
        </button>
      </div>
        </>
      ) : (
        <StickerPanel onPick={pickSticker} onClose={onClose} />
      )}
    </div>
  );
}

export const QUICK_REACTIONS = ['👍', '❤️', '😂', '😮', '😢', '🎉', '🔥'];

export function ReactionBar({ onPick, onClose, className }: { onPick: (e: string) => void; onClose: () => void; className?: string }) {
  return (
    <div className={clsx('flex items-center gap-0.5 rounded-full border border-slate-200/70 bg-white/98 px-1.5 py-1 shadow-e3 dark:border-white/10 dark:bg-slate-800', className)}>
      {QUICK_REACTIONS.map((e) => (
        <button
          key={e}
          onClick={() => { onPick(e); onClose(); }}
          className="flex h-8 w-8 items-center justify-center rounded-full text-lg transition-transform hover:scale-125"
          aria-label={`واکنش ${e}`}
        >
          {e}
        </button>
      ))}
    </div>
  );
}
