import { Icon } from '@/components/icons/Icon';

/** The built-in webp sticker pack — rendered straight from /public/stickers. */
export const STICKER_PACK = [
  'hi.webp',
  'love.webp',
  'thanks.webp',
  'congrats.webp',
  'well-done.webp',
  'good-luck.webp',
  'amazing.webp',
  'ok.webp',
  'see-you.webp',
  'tired.webp',
].map((f) => `/stickers/${f}`);

interface StickerPanelProps {
  onPick: (url: string) => void;
  onClose: () => void;
}

export function StickerPanel({ onPick, onClose }: StickerPanelProps) {
  return (
    <div className="flex flex-col">
      <div className="border-b border-slate-100 px-3 py-2 dark:border-white/5">
        <p className="flex items-center gap-1.5 text-[11px] font-extrabold text-slate-500 dark:text-slate-300">
          <Icon name="sticker" size={14} className="text-secondary" />
          استیکرهای گفتگو
        </p>
      </div>
      <div className="grid max-h-56 grid-cols-4 gap-1 overflow-y-auto p-2">
        {STICKER_PACK.map((url) => (
          <button
            key={url}
            onClick={() => onPick(url)}
            aria-label="ارسال استیکر"
            title="ارسال استیکر"
            className="group flex aspect-square items-center justify-center rounded-xl transition-all hover:bg-secondary/10 hover:scale-105 active:scale-95"
          >
            <img
              src={url}
              alt="استیکر"
              loading="lazy"
              draggable={false}
              className="h-full w-full object-contain p-1 drop-shadow-sm transition-transform duration-200 group-hover:scale-110"
            />
          </button>
        ))}
      </div>
      <div className="flex justify-end border-t border-slate-100 p-1.5 dark:border-white/5">
        <button onClick={onClose} className="rounded-lg px-3 py-1 text-[11px] font-bold text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">
          بستن
        </button>
      </div>
    </div>
  );
}
