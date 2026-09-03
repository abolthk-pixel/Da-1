import type { ReactNode } from 'react';
import { Card } from './Card';
import { Skeleton } from './Skeleton';

interface StatCardProps {
  label: string;
  value: ReactNode;
  icon?: ReactNode;
  hint?: string;
  loading?: boolean;
  tone?: 'default' | 'green' | 'red' | 'blue' | 'amber';
}

const TONES = {
  default: 'text-primary dark:text-secondary',
  green: 'text-emerald-600 dark:text-emerald-400',
  red: 'text-red-600 dark:text-red-400',
  blue: 'text-secondary',
  amber: 'text-amber-600 dark:text-amber-400',
};

/** Dashboard KPI card — used on every module landing page. */
export function StatCard({ label, value, icon, hint, loading, tone = 'default' }: StatCardProps) {
  return (
    <Card className="p-4">
      <div className="flex items-start justify-between">
        <div className="min-w-0">
          <p className="text-[11px] font-bold uppercase tracking-wide text-slate-400">{label}</p>
          {loading ? (
            <Skeleton className="mt-2 h-6 w-20" />
          ) : (
            <p className={`num mt-1.5 max-w-full break-words text-xl font-extrabold leading-tight ${TONES[tone]}`}>{value}</p>
          )}
          {hint && <p className="mt-1 text-[11px] text-slate-400">{hint}</p>}
        </div>
        {icon && <span className={`${TONES[tone]} opacity-70`}>{icon}</span>}
      </div>
    </Card>
  );
}
