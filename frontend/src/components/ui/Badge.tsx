import type { ReactNode } from 'react';
import clsx from 'clsx';

const COLORS = {
  green: 'bg-emerald-50 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-400',
  red: 'bg-red-50 dark:bg-red-500/10 text-red-700 dark:text-red-400',
  amber: 'bg-amber-50 dark:bg-amber-500/10 text-amber-700 dark:text-amber-400',
  blue: 'bg-secondary/10 text-secondary',
  navy: 'bg-primary/10 text-primary dark:text-primary-light',
  gray: 'bg-slate-100 dark:bg-white/5 text-slate-600 dark:text-slate-300',
} as const;

export function Badge({ color = 'blue', children }: { color?: keyof typeof COLORS; children: ReactNode }) {
  return (
    <span className={clsx('inline-flex items-center gap-1 rounded-md px-2.5 py-1 text-[11px] font-bold', COLORS[color])}>
      {children}
    </span>
  );
}
