import type { HTMLAttributes } from 'react';
import clsx from 'clsx';

/**
 * The glass-card look, centralized. Blur is intentionally moderate
 * (12px, not 20-30px) — heavy backdrop-filter is one of the most common
 * causes of scroll jank on mid-range Android phones, so we keep it light
 * and never stack multiple blurred layers on top of each other.
 */
export function Card({ className, children, ...rest }: HTMLAttributes<HTMLDivElement>) {
  return (
    <div
      className={clsx(
        'rounded-2xl border border-slate-200/70 dark:border-white/10',
        'bg-white/70 dark:bg-slate-900/50 backdrop-blur-md',
        'shadow-[0_8px_30px_-8px_rgba(99,102,241,0.15)]',
        className
      )}
      {...rest}
    >
      {children}
    </div>
  );
}
