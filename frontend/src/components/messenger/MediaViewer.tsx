import { useCallback, useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { Icon } from '@/components/icons/Icon';
import type { MessengerAttachment } from '@/api/messenger';
import { formatBytes } from './utils';

interface MediaViewerProps {
  items: { id: number; url: string; name: string; sizeBytes?: number; mimeType?: string; type?: string }[];
  index: number;
  onClose: () => void;
  onNavigate?: (index: number) => void;
}

const MIN_SCALE = 1;
const MAX_SCALE = 8;

/**
 * Image viewer with a real zoom/pan model:
 *  - wheel / pinch → zoom around the cursor (or center)
 *  - holding RIGHT mouse button and dragging → pan (desktop)
 *  - touch drag → pan when zoomed, swipe to next image when not
 *  - zoom-out button is "−" (never an X — X only closes)
 */
export function MediaViewer({ items, index, onClose, onNavigate }: MediaViewerProps) {
  const [scale, setScale] = useState(1);
  const [offset, setOffset] = useState({ x: 0, y: 0 });
  const drag = useRef<{ mode: 'pan' | 'swipe'; startX: number; startY: number; ox: number; oy: number; lastX: number; lastY: number } | null>(null);
  const pinch = useRef<{ dist: number; scale: number } | null>(null);
  const imgRef = useRef<HTMLImageElement>(null);
  const item = items[index];

  const reset = useCallback(() => {
    setScale(1);
    setOffset({ x: 0, y: 0 });
  }, []);

  useEffect(() => {
    reset();
  }, [index, reset]);

  const clampOffset = useCallback((s: number, o: { x: number; y: number }) => {
    const el = imgRef.current;
    if (!el) return o;
    const w = (el.naturalWidth * s - window.innerWidth) / 2;
    const h = (el.naturalHeight * s - window.innerHeight) / 2;
    return {
      x: s > 1 ? Math.min(Math.max(o.x, -w), w) : 0,
      y: s > 1 ? Math.min(Math.max(o.y, -h), h) : 0,
    };
  }, []);

  const zoomAt = useCallback((factor: number, cx?: number, cy?: number) => {
    setScale((prev) => {
      const next = Math.min(Math.max(prev * factor, MIN_SCALE), MAX_SCALE);
      const el = imgRef.current;
      if (!el || next === prev) return prev;
      const rect = el.getBoundingClientRect();
      const px = cx !== undefined ? cx - rect.left : rect.width / 2;
      const py = cy !== undefined ? cy - rect.top : rect.height / 2;
      const ratio = next / prev;
      setOffset((o) => clampOffset(next, { x: (px - ratio * (px - o.x)), y: (py - ratio * (py - o.y)) }));
      return next;
    });
  }, [clampOffset]);

  const onWheel = useCallback((e: React.WheelEvent) => {
    e.preventDefault();
    zoomAt(e.deltaY < 0 ? 1.2 : 1 / 1.2, e.clientX, e.clientY);
  }, [zoomAt]);

  const onMouseDown = useCallback((e: React.MouseEvent) => {
    // Right mouse button → pan (Telegram-style), left button also pans when zoomed.
    if (e.button !== 0 && e.button !== 2) return;
    e.preventDefault();
    drag.current = { mode: 'pan', startX: e.clientX, startY: e.clientY, ox: offset.x, oy: offset.y, lastX: e.clientX, lastY: e.clientY };
  }, [offset]);

  const onMouseMove = useCallback((e: React.MouseEvent) => {
    if (!drag.current || drag.current.mode !== 'pan') return;
    const dx = e.clientX - drag.current.startX;
    const dy = e.clientY - drag.current.startY;
    setOffset((o) => clampOffset(scale, { x: drag.current!.ox + dx, y: drag.current!.oy + dy }));
  }, [scale, clampOffset]);

  const onMouseUp = useCallback(() => { drag.current = null; }, []);

  const onTouchStart = useCallback((e: React.TouchEvent) => {
    if (e.touches.length === 2) {
      pinch.current = { dist: Math.hypot(e.touches[0].clientX - e.touches[1].clientX, e.touches[0].clientY - e.touches[1].clientY), scale };
      return;
    }
    const t = e.touches[0];
    drag.current = { mode: scale > 1 ? 'pan' : 'swipe', startX: t.clientX, startY: t.clientY, ox: offset.x, oy: offset.y, lastX: t.clientX, lastY: t.clientY };
  }, [scale, offset]);

  const onTouchMove = useCallback((e: React.TouchEvent) => {
    if (pinch.current && e.touches.length === 2) {
      const dist = Math.hypot(e.touches[0].clientX - e.touches[1].clientX, e.touches[0].clientY - e.touches[1].clientY);
      const factor = dist / pinch.current.dist;
      const next = Math.min(Math.max(pinch.current.scale * factor, MIN_SCALE), MAX_SCALE);
      setScale(next);
      if (next === 1) setOffset({ x: 0, y: 0 });
      return;
    }
    if (!drag.current || !e.touches[0]) return;
    const t = e.touches[0];
    drag.current.lastX = t.clientX;
    drag.current.lastY = t.clientY;
    if (drag.current.mode === 'pan') {
      const dx = t.clientX - drag.current.startX;
      const dy = t.clientY - drag.current.startY;
      setOffset((o) => clampOffset(scale, { x: drag.current!.ox + dx, y: drag.current!.oy + dy }));
    }
  }, [scale, clampOffset]);

  const onTouchEnd = useCallback(() => {
    // Swipe (not zoomed) left/right advances the album.
    if (drag.current?.mode === 'swipe' && onNavigate) {
      const dx = drag.current.lastX - drag.current.startX;
      const dy = drag.current.lastY - drag.current.startY;
      if (Math.abs(dx) > 60 && Math.abs(dx) > Math.abs(dy) * 1.5) {
        if (dx < 0 && index < items.length - 1) onNavigate(index + 1);
        if (dx > 0 && index > 0) onNavigate(index - 1);
      }
    }
    drag.current = null;
    pinch.current = null;
  }, [onNavigate, index, items.length]);

  const prev = () => { if (index > 0 && onNavigate) { onNavigate(index - 1); reset(); } };
  const next = () => { if (index < items.length - 1 && onNavigate) { onNavigate(index + 1); reset(); } };

  const isImage = (item?.mimeType || '').startsWith('image/') || item?.type === 'image';

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onClose();
      if (e.key === 'ArrowRight') next();
      if (e.key === 'ArrowLeft') prev();
      if (e.key === '+' || e.key === '=') zoomAt(1.25);
      if (e.key === '-') zoomAt(1 / 1.25);
    };
    document.addEventListener('keydown', onKey);
    document.body.style.overflow = 'hidden';
    return () => {
      document.removeEventListener('keydown', onKey);
      document.body.style.overflow = '';
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [index, items.length, onClose]);

  if (!item) return null;

  return createPortal(
    <div
      className="fixed inset-0 z-[130] flex flex-col bg-slate-950/95 backdrop-blur-sm"
      onContextMenu={(e) => e.preventDefault()}
      onMouseMove={onMouseMove}
      onMouseUp={onMouseUp}
      onMouseLeave={onMouseUp}
      onTouchStart={onTouchStart}
      onTouchMove={onTouchMove}
      onTouchEnd={onTouchEnd}
    >
      {/* top bar */}
      <div className="flex items-center justify-between px-4 py-3 text-white">
        <div className="min-w-0">
          <p className="truncate text-sm font-extrabold">{item.name}</p>
          {item.sizeBytes ? <p className="num text-[11px] text-white/50">{formatBytes(item.sizeBytes)}</p> : null}
        </div>
        <div className="flex items-center gap-1">
          <span className="num text-xs text-white/60">{(index + 1).toLocaleString('fa-IR')} / {items.length.toLocaleString('fa-IR')}</span>
          <button onClick={onClose} aria-label="بستن" className="ml-2 flex h-10 w-10 items-center justify-center rounded-full text-white/70 hover:bg-white/10"><Icon name="x" size={20} /></button>
        </div>
      </div>

      {/* stage */}
      <div className="relative flex-1 overflow-hidden" onWheel={onWheel}>
        <div
          className="absolute inset-0 flex items-center justify-center"
          onMouseDown={onMouseDown}
        >
          {isImage ? (
            <img
              ref={imgRef}
              src={item.url}
              alt={item.name}
              draggable={false}
              className="max-h-full max-w-full select-none"
              style={{
                transform: `translate(${offset.x}px, ${offset.y}px) scale(${scale})`,
                transition: drag.current ? 'none' : 'transform .12s ease-out',
                cursor: scale > 1 ? 'grab' : 'default',
                touchAction: 'none',
              }}
            />
          ) : (
            <video src={item.url} controls className="max-h-full max-w-full" />
          )}
        </div>

        {/* zoom hint */}
        {scale === 1 && (
          <p className="pointer-events-none absolute bottom-4 left-1/2 -translate-x-1/2 rounded-full bg-white/10 px-3 py-1 text-[11px] text-white/60">
            چرخ ماوس برای زوم • کلیک راست برای جابه‌جایی
          </p>
        )}

        {/* nav arrows */}
        {index > 0 && (
          <button onClick={prev} aria-label="قبلی" className="absolute right-3 top-1/2 flex h-11 w-11 -translate-y-1/2 items-center justify-center rounded-full bg-white/10 text-white hover:bg-white/20"><Icon name="chevronRight" size={20} /></button>
        )}
        {index < items.length - 1 && (
          <button onClick={next} aria-label="بعدی" className="absolute left-3 top-1/2 flex h-11 w-11 -translate-y-1/2 items-center justify-center rounded-full bg-white/10 text-white hover:bg-white/20"><Icon name="chevronLeft" size={20} /></button>
        )}
      </div>

      {/* bottom controls */}
      <div className="flex items-center justify-center gap-3 px-4 py-4 text-white">
        <button
          onClick={() => zoomAt(1 / 1.25)}
          aria-label="کوچک‌کردن"
          className="flex h-11 w-11 items-center justify-center rounded-full bg-white/10 text-xl font-black leading-none hover:bg-white/20"
          title="کوچک‌کردن"
        >
          −
        </button>
        <span className="num w-14 text-center text-sm text-white/80">{Math.round(scale * 100)}٪</span>
        <button onClick={() => zoomAt(1.25)} aria-label="بزرگ‌کردن" className="flex h-11 w-11 items-center justify-center rounded-full bg-white/10 text-xl font-black hover:bg-white/20">+</button>
        <button onClick={reset} aria-label="بازنشانی" className="flex h-11 w-11 items-center justify-center rounded-full bg-white/10 hover:bg-white/20"><Icon name="refresh" size={18} /></button>
        <a href={item.url} download={item.name} aria-label="دانلود" className="flex h-11 w-11 items-center justify-center rounded-full bg-white/10 hover:bg-white/20"><Icon name="download" size={18} /></a>
      </div>
    </div>,
    document.body
  );
}
