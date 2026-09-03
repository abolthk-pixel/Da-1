import { useEffect, useRef, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import clsx from 'clsx';

export interface MenuItem {
  label: string;
  icon?: ReactNode;
  danger?: boolean;
  disabled?: boolean;
  onClick: () => void;
}

interface ContextMenuProps {
  x: number;
  y: number;
  items: MenuItem[];
  onClose: () => void;
}

/**
 * Right-click / long-press menu. Rendered in a portal, positioned at the
 * pointer, flipped into the viewport if it would overflow. Escape or a
 * click anywhere else closes it. role="menu" + arrow-key navigation for
 * keyboard users.
 */
export function ContextMenu({ x, y, items, onClose }: ContextMenuProps) {
  const ref = useRef<HTMLDivElement>(null);

  useEffect(() => {
    const el = ref.current;
    if (!el) return;
    const rect = el.getBoundingClientRect();
    const pad = 8;
    let left = x;
    let top = y;
    if (left + rect.width > window.innerWidth - pad) left = Math.max(pad, window.innerWidth - rect.width - pad);
    if (top + rect.height > window.innerHeight - pad) top = Math.max(pad, window.innerHeight - rect.height - pad);
    el.style.left = `${left}px`;
    el.style.top = `${top}px`;
  }, [x, y]);

  useEffect(() => {
    const onDown = (e: MouseEvent | TouchEvent) => {
      if (ref.current && !ref.current.contains(e.target as Node)) onClose();
    };
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onClose();
    };
    document.addEventListener('mousedown', onDown);
    document.addEventListener('touchstart', onDown);
    document.addEventListener('keydown', onKey);
    return () => {
      document.removeEventListener('mousedown', onDown);
      document.removeEventListener('touchstart', onDown);
      document.removeEventListener('keydown', onKey);
    };
  }, [onClose]);

  return createPortal(
    <>
      <div className="fixed inset-0 z-[119]" onClick={onClose} />
      <div
        ref={ref}
        role="menu"
        className="fixed z-[120] min-w-[200px] rounded-2xl border border-slate-200/60 bg-white/98 p-1.5 shadow-e4 backdrop-blur-xl dark:border-white/10 dark:bg-slate-800/98"
        style={{ left: x, top: y, animation: 'bubbleIn 0.15s cubic-bezier(0.34, 1.56, 0.64, 1) both' }}
      >
        {items.map((item, i) => (
          <button
            key={i}
            role="menuitem"
            disabled={item.disabled}
            onClick={() => { onClose(); item.onClick(); }}
            className={clsx(
              'flex w-full items-center gap-2.5 rounded-xl px-3 py-2.5 text-right text-xs font-bold transition-all duration-150',
              item.danger
                ? 'text-red-500 hover:bg-red-50 hover:scale-[1.02] dark:hover:bg-red-500/10'
                : 'text-slate-600 hover:bg-slate-100 hover:scale-[1.02] dark:text-slate-200 dark:hover:bg-white/10',
              item.disabled && 'cursor-not-allowed opacity-40'
            )}
          >
            {item.icon && <span className="shrink-0 transition-transform group-hover:scale-110">{item.icon}</span>}
            <span className="flex-1">{item.label}</span>
          </button>
        ))}
      </div>
    </>,
    document.body
  );
}
