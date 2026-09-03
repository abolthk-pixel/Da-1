import type { ReactNode } from 'react';
import { TableSkeleton } from './Skeleton';
import { EmptyState } from './EmptyState';

export interface Column<T> {
  key: string;
  header: string;
  render: (row: T) => ReactNode;
  numeric?: boolean; // applies the Persian-aware tabular-number font
}

interface DataTableProps<T> {
  columns: Column<T>[];
  rows: T[];
  keyExtractor: (row: T) => string | number;
  loading?: boolean;
  emptyTitle?: string;
  page?: number;
  totalPages?: number;
  onPageChange?: (page: number) => void;
}

/**
 * One accessible, paginated table implementation reused by every list page
 * (Students, Teachers, ...) — proper <table>/<th scope="col"> semantics for
 * screen readers, a real loading skeleton instead of a spinner-over-blank-
 * table (avoids layout shift), and pagination that's keyboard operable.
 */
export function DataTable<T>({ columns, rows, keyExtractor, loading, emptyTitle = 'داده‌ای یافت نشد', page = 1, totalPages = 1, onPageChange }: DataTableProps<T>) {
  return (
    <div className="overflow-hidden rounded-2xl border border-slate-200/70 dark:border-white/10 bg-white/70 dark:bg-slate-900/50 backdrop-blur-md">
      <div className="overflow-x-auto">
        <table className="w-full border-collapse text-right">
          <thead>
            <tr>
              {columns.map((c) => (
                <th key={c.key} scope="col" className="whitespace-nowrap border-b border-slate-200 dark:border-white/10 px-4 py-3 text-[11px] font-bold uppercase tracking-wide text-slate-400">
                  {c.header}
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {!loading && rows.map((row) => (
              <tr key={keyExtractor(row)} className="border-b border-slate-100 dark:border-white/5 last:border-none hover:bg-slate-50 dark:hover:bg-white/5 transition-colors">
                {columns.map((c) => (
                  <td key={c.key} className={`px-4 py-3 text-sm align-middle ${c.numeric ? 'num' : ''}`}>
                    {c.render(row)}
                  </td>
                ))}
              </tr>
            ))}
          </tbody>
        </table>
        {loading && <TableSkeleton cols={columns.length} />}
      </div>

      {!loading && rows.length === 0 && <EmptyState title={emptyTitle} />}

      {!loading && totalPages > 1 && onPageChange && (
        <div className="flex items-center justify-between border-t border-slate-200 dark:border-white/10 px-4 py-3 text-xs text-slate-400">
          <span className="num">صفحه {page.toLocaleString('fa-IR')} از {totalPages.toLocaleString('fa-IR')}</span>
          <div className="flex gap-1">
            <button
              onClick={() => onPageChange(Math.max(1, page - 1))}
              disabled={page <= 1}
              aria-label="صفحه قبل"
              className="h-8 w-8 rounded-lg border border-slate-200 dark:border-white/10 disabled:opacity-40"
            >
              ›
            </button>
            <button
              onClick={() => onPageChange(Math.min(totalPages, page + 1))}
              disabled={page >= totalPages}
              aria-label="صفحه بعد"
              className="h-8 w-8 rounded-lg border border-slate-200 dark:border-white/10 disabled:opacity-40"
            >
              ‹
            </button>
          </div>
        </div>
      )}
    </div>
  );
}
