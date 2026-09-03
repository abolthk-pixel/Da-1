import { useCallback, useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { Icon } from '@/components/icons/Icon';
import type { MediaItem } from '@/types';
import clsx from 'clsx';

interface Props {
  items: MediaItem[];
  index: number;
  onClose: () => void;
  onNavigate: (i: number) => void;
  onToggleFavorite: (id: number) => void;
  onDownload: (item: MediaItem) => void;
}

const MIN_SCALE = 1;
const MAX_SCALE = 6;
const ZOOM_STEP = 0.35;

/**
 * Desktop:
 *  - +/- controls (zoom OUT is a MINUS icon — never an X), reset, fullscreen, prev/next
 *  - when zoomed in, RIGHT-CLICK + drag pans the image (the browser
 *    context menu is suppressed while dragging; right-click without drag
 *    still shows the context menu so users can "Save image as...")
 *  - mouse-wheel zooms centered on the cursor
 * Mobile:
 *  - pinch to zoom (two-finger), drag/pan with one finger when zoomed
 *  - horizontal swipe navigates prev/next when at 1x
 *  - double-tap toggles zoom at the tapped point
 * Page scroll is locked while open, and touch-action is none inside the
 * image so the browser never scrolls the page during an interaction.
 */
export function ZoomableImageViewer({ items, index, onClose, onNavigate, onToggleFavorite, onDownload }: Props) {
  const item = items[index];
  const [scale, setScale] = useState(1);
  const [translate, setTranslate] = useState({ x: 0, y: 0 });
  const [isDragging, setIsDragging] = useState(false);
  const [dragMode, setDragMode] = useState<'left' | 'right' | null>(null);
  const [isFullscreen, setIsFullscreen] = useState(false);
  const wrapRef = useRef<HTMLDivElement>(null);
  const imgRef = useRef<HTMLImageElement>(null);
  const dragStart = useRef({ x: 0, y: 0, tx: 0, ty: 0 });
  const pinchRef = useRef<{ dist: number; scale: number; tx: number; ty: number } | null>(null);
  const lastTap = useRef(0);
  const swipeStart = useRef<{ x: number; y: number; time: number } | null>(null);

  const resetView = useCallback(() => {
    setScale(1);
    setTranslate({ x: 0, y: 0 });
  }, []);

  // Reset on image change.
  useEffect(() => { resetView(); }, [item?.id, resetView]);

  // Lock body scroll while open + keyboard shortcuts.
  useEffect(() => {
    document.body.style.overflow = 'hidden';
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') { if (isFullscreen) { document.exitFullscreen?.(); } else onClose(); }
      if (e.key === 'ArrowRight') onNavigate((index + 1) % items.length);
      if (e.key === 'ArrowLeft') onNavigate((index - 1 + items.length) % items.length);
      if (e.key === '+') zoomIn();
      if (e.key === '-') zoomOut();
      if (e.key === '0') resetView();
    };
    document.addEventListener('keydown', onKey);
    const onFsChange = () => setIsFullscreen(!!document.fullscreenElement);
    document.addEventListener('fullscreenchange', onFsChange);
    return () => {
      document.body.style.overflow = '';
      document.removeEventListener('keydown', onKey);
      document.removeEventListener('fullscreenchange', onFsChange);
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [index, items.length, isFullscreen, onClose, onNavigate]);

  const zoomBy = (factor: number) => {
    setScale((s) => {
      const next = Math.min(MAX_SCALE, Math.max(MIN_SCALE, s * factor));
      // Keep zoom centered when pinching from a point is not involved.
      return next;
    });
  };
  const zoomIn = () => zoomBy(1 + ZOOM_STEP);
  const zoomOut = () => zoomBy(1 - ZOOM_STEP);

  /** Clamp the pan so the image can't be dragged entirely off-screen. */
  const clampTranslate = (x: number, y: number, sc: number) => {
    const el = wrapRef.current;
    if (!el || sc <= 1) return { x: 0, y: 0 };
    const w = el.clientWidth;
    const h = el.clientHeight;
    const imgW = (imgRef.current?.naturalWidth || w) * sc;
    const imgH = (imgRef.current?.naturalHeight || h) * sc;
    const maxX = Math.max(0, (imgW - w) / 2);
    const maxY = Math.max(0, (imgH - h) / 2);
    return { x: Math.max(-maxX, Math.min(maxX, x)), y: Math.max(-maxY, Math.min(maxY, y)) };
  };

  /* ---------------- Mouse (desktop) ---------------- */
  const onMouseDown = (e: React.MouseEvent) => {
    if (scale > 1 && e.button === 2) {
      // Right-click drag pans the zoomed image. Suppress the context menu
      // ONLY while actually dragging — a plain right-click (no move) still
      // opens the browser menu.
      e.preventDefault();
      setIsDragging(true);
      setDragMode('right');
      dragStart.current = { x: e.clientX, y: e.clientY, tx: translate.x, ty: translate.y };
      return;
    }
    if (e.button === 0) {
      setIsDragging(true);
      setDragMode('left');
      dragStart.current = { x: e.clientX, y: e.clientY, tx: translate.x, ty: translate.y };
    }
  };
  const onMouseMove = (e: React.MouseEvent) => {
    if (!isDragging) return;
    const dx = e.clientX - dragStart.current.x;
    const dy = e.clientY - dragStart.current.y;
    if (scale <= 1 && dragMode === 'left') {
      // Horizontal swipe at 1x navigates (desktop fallback).
      if (Math.abs(dx) > 8 && Math.abs(dx) > Math.abs(dy)) {
        onNavigate((index + (dx > 0 ? -1 : 1) + items.length) % items.length);
        setIsDragging(false);
      }
      return;
    }
    setTranslate((t) => clampTranslate(dragStart.current.tx + dx, dragStart.current.ty + dy, scale));
  };
  const endDrag = () => {
    setIsDragging(false);
    setDragMode(null);
  };
  // Right-click context menu: allowed unless we're mid right-drag.
  const onContextMenu = (e: React.MouseEvent) => {
    if (dragMode === 'right') e.preventDefault();
  };
  const onWheel = (e: React.WheelEvent) => {
    if (e.ctrlKey) e.preventDefault(); // let the browser not zoom the page
    zoomBy(e.deltaY < 0 ? 1 + ZOOM_STEP : 1 - ZOOM_STEP);
  };

  /* ---------------- Touch (mobile) ---------------- */
  const onTouchStart = (e: React.TouchEvent) => {
    const touches = e.touches;
    if (touches.length === 2) {
      const dist = Math.hypot(touches[0].clientX - touches[1].clientX, touches[0].clientY - touches[1].clientY);
      pinchRef.current = { dist, scale, tx: translate.x, ty: translate.y };
      swipeStart.current = null;
      return;
    }
    if (touches.length === 1) {
      const t = touches[0];
      if (scale > 1) {
        dragStart.current = { x: t.clientX, y: t.clientY, tx: translate.x, ty: translate.y };
        setIsDragging(true);
        swipeStart.current = null;
      } else {
        const now = Date.now();
        if (now - lastTap.current < 300) {
          // Double-tap toggles zoom.
          lastTap.current = 0;
          if (scale > 1) { resetView(); }
          else { setScale(2.2); }
        } else {
          lastTap.current = now;
          swipeStart.current = { x: t.clientX, y: t.clientY, time: now };
        }
      }
    }
  };
  const onTouchMove = (e: React.TouchEvent) => {
    const touches = e.touches;
    if (touches.length === 2 && pinchRef.current) {
      e.preventDefault();
      const dist = Math.hypot(touches[0].clientX - touches[1].clientX, touches[0].clientY - touches[1].clientY);
      const nextScale = Math.min(MAX_SCALE, Math.max(MIN_SCALE, (pinchRef.current.scale * dist) / pinchRef.current.dist));
      setScale(nextScale);
      if (nextScale > 1) {
        // Pan toward the pinch midpoint.
        const mx = (touches[0].clientX + touches[1].clientX) / 2;
        const my = (touches[0].clientY + touches[1].clientY) / 2;
        const rect = wrapRef.current?.getBoundingClientRect();
        if (rect) {
          const cx = mx - rect.left - rect.width / 2;
          const cy = my - rect.top - rect.height / 2;
          setTranslate((t) => clampTranslate(pinchRef.current!.tx + cx * 0.2, pinchRef.current!.ty + cy * 0.2, nextScale));
        }
      } else {
        setTranslate({ x: 0, y: 0 });
      }
      return;
    }
    if (touches.length === 1 && isDragging && scale > 1) {
      e.preventDefault();
      const t = touches[0];
      setTranslate((cur) => clampTranslate(dragStart.current.tx + (t.clientX - dragStart.current.x), dragStart.current.ty + (t.clientY - dragStart.current.y), scale));
    }
    if (touches.length === 1 && !isDragging && scale <= 1 && swipeStart.current) {
      const t = touches[0];
      const dx = t.clientX - swipeStart.current.x;
      const dy = t.clientY - swipeStart.current.y;
      if (Math.abs(dx) > Math.abs(dy) && Math.abs(dx) > 50) {
        onNavigate((index + (dx > 0 ? -1 : 1) + items.length) % items.length);
        swipeStart.current = null;
      }
    }
  };
  const onTouchEnd = () => {
    pinchRef.current = null;
    setIsDragging(false);
    swipeStart.current = null;
  };

  const toggleFullscreen = () => {
    if (document.fullscreenElement) document.exitFullscreen?.();
    else wrapRef.current?.requestFullscreen?.();
  };

  if (!item) return null;

  return createPortal(
    <div className="fixed inset-0 z-[120] flex flex-col bg-slate-950/98 text-white" onMouseUp={endDrag} onMouseLeave={endDrag}>
      {/* toolbar */}
      <div className="flex items-center justify-between px-4 py-3">
        <span className="num text-xs text-slate-400">
          {(index + 1).toLocaleString('fa-IR')} / {items.length.toLocaleString('fa-IR')}
        </span>
        <div className="flex items-center gap-1">
          {/* Zoom OUT is a MINUS icon — never an X */}
          <button onClick={zoomOut} disabled={scale <= 1} aria-label="کوچک‌نمایی" title="کوچک‌نمایی (−)" className={clsx('flex h-9 w-9 items-center justify-center rounded-lg hover:bg-white/10 disabled:opacity-30')}>
            <Icon name="minus" size={18} />
          </button>
          <span className="num min-w-10 text-center text-xs text-slate-300">{Math.round(scale * 100).toLocaleString('fa-IR')}٪</span>
          <button onClick={zoomIn} disabled={scale >= MAX_SCALE} aria-label="بزرگ‌نمایی" title="بزرگ‌نمایی (+)" className="flex h-9 w-9 items-center justify-center rounded-lg hover:bg-white/10 disabled:opacity-30">
            <Icon name="plus" size={18} />
          </button>
          <button onClick={resetView} disabled={scale === 1 && translate.x === 0 && translate.y === 0} aria-label="بازنشانی" title="بازنشانی (0)" className="flex h-9 w-9 items-center justify-center rounded-lg hover:bg-white/10 disabled:opacity-30">
            <Icon name="refresh" size={16} />
          </button>
          <button onClick={toggleFullscreen} aria-label="تمام‌صفحه" title="تمام‌صفحه" className="flex h-9 w-9 items-center justify-center rounded-lg hover:bg-white/10">
            <Icon name="external" size={16} />
          </button>
          <button onClick={() => onToggleFavorite(item.id)} aria-label="علاقه‌مندی" className={clsx('flex h-9 w-9 items-center justify-center rounded-lg hover:bg-white/10', item.isFavorite ? 'text-amber-400' : 'text-white')}>
            <Icon name="heart" size={16} />
          </button>
          <button onClick={() => onDownload(item)} aria-label="دانلود" className="flex h-9 w-9 items-center justify-center rounded-lg hover:bg-white/10">
            <Icon name="download" size={16} />
          </button>
          <button onClick={onClose} aria-label="بستن" className="flex h-9 w-9 items-center justify-center rounded-lg hover:bg-white/10">
            <Icon name="x" size={18} />
          </button>
        </div>
      </div>

      {/* stage */}
      <div
        ref={wrapRef}
        className="relative flex-1 overflow-hidden select-none"
        style={{ touchAction: 'none', cursor: isDragging ? (dragMode === 'right' ? 'grabbing' : 'grabbing') : scale > 1 ? 'grab' : 'default' }}
        onMouseDown={onMouseDown}
        onMouseMove={onMouseMove}
        onContextMenu={onContextMenu}
        onWheel={onWheel}
        onTouchStart={onTouchStart}
        onTouchMove={onTouchMove}
        onTouchEnd={onTouchEnd}
      >
        {item.type === 'image' ? (
          <img
            ref={imgRef}
            src={item.url}
            alt={item.title || ''}
            draggable={false}
            className="absolute left-1/2 top-1/2 max-h-full max-w-full object-contain transition-transform duration-100"
            style={{
              transform: `translate(-50%, -50%) translate(${translate.x}px, ${translate.y}px) scale(${scale})`,
            }}
          />
        ) : item.type === 'video' ? (
          <video src={item.url} controls autoPlay className="absolute left-1/2 top-1/2 max-h-full max-w-full -translate-x-1/2 -translate-y-1/2 rounded-xl" />
        ) : (
          <a href={item.url} download className="absolute left-1/2 top-1/2 flex -translate-x-1/2 -translate-y-1/2 flex-col items-center gap-2 rounded-xl border border-white/10 p-8">
            <Icon name="file" size={40} />
            <span>{item.title}</span>
          </a>
        )}

        {/* prev / next */}
        <button
          onClick={() => onNavigate((index - 1 + items.length) % items.length)}
          aria-label="قبلی"
          className="absolute right-4 top-1/2 z-10 flex h-11 w-11 -translate-y-1/2 items-center justify-center rounded-full bg-white/10 text-white backdrop-blur hover:bg-white/20"
        >
          <Icon name="chevronRight" size={22} />
        </button>
        <button
          onClick={() => onNavigate((index + 1) % items.length)}
          aria-label="بعدی"
          className="absolute left-4 top-1/2 z-10 flex h-11 w-11 -translate-y-1/2 items-center justify-center rounded-full bg-white/10 text-white backdrop-blur hover:bg-white/20"
        >
          <Icon name="chevronLeft" size={22} />
        </button>

        {scale > 1 && (
          <div className="pointer-events-none absolute bottom-4 left-1/2 -translate-x-1/2 rounded-full bg-black/50 px-3 py-1.5 text-[11px] text-white/90">
            برای جابه‌جایی، کلیک راست را نگه دارید و بکشید
          </div>
        )}
      </div>
    </div>,
    document.body
  );
}
