import type { ReactNode } from 'react';

export function EmptyState({ icon, title, description }: { icon?: ReactNode; title: string; description?: string }) {
  return (
    <div className="flex flex-col items-center justify-center py-16 px-4 text-center text-slate-400">
      {icon && <div className="mb-3 opacity-60">{icon}</div>}
      <p className="font-bold text-slate-500 dark:text-slate-300">{title}</p>
      {description && <p className="mt-1 text-xs">{description}</p>}
    </div>
  );
}
