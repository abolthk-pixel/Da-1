import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { chessApi } from '@/api/chess';
import { Button } from '@/components/ui/Button';
import { Icon } from '@/components/icons/Icon';
import {
  GAME_MODE_LABEL,
  RESULT_REASON_LABEL,
  timeControlLabel,
  toJalaliTime,
} from '@/constants/chess';
import clsx from 'clsx';

const PER_PAGE = 12;

export default function ChessHistory() {
  const navigate = useNavigate();
  const [type, setType] = useState<'all' | 'ai' | 'friend'>('all');
  const [result, setResult] = useState<'all' | 'win' | 'loss' | 'draw'>('all');
  const [mode, setMode] = useState<'all' | 'casual' | 'ranked'>('all');
  const [page, setPage] = useState(1);

  const { data, isLoading } = useQuery({
    queryKey: ['chess', 'history', type, result, mode, page],
    queryFn: () =>
      chessApi.history({
        type: type === 'all' ? undefined : type,
        result: result === 'all' ? undefined : result,
        mode: mode === 'all' ? undefined : mode,
        page,
        perPage: PER_PAGE,
      }),
  });

  const items = data?.data.items ?? [];
  const hasMore = data?.data.hasMore ?? false;

  return (
    <div className="mx-auto max-w-5xl">
      <button onClick={() => navigate('/games')} className="mb-1 flex items-center gap-1 text-xs font-bold text-secondary hover:underline">
        <Icon name="chevronRight" size={14} /> بازگشت به مرکز بازی
      </button>
      <h1 className="mb-1 text-xl font-black sm:text-2xl">تاریخچه بازی‌ها</h1>
      <p className="mb-5 text-sm text-slate-500 dark:text-slate-400">همه بازی‌های شما — با کلیک روی هر بازی می‌توانید آن را دوباره تماشا کنید.</p>

      {/* filters */}
      <div className="mb-5 flex flex-wrap gap-2">
        {([['all', 'همه'], ['ai', 'کامپیوتر'], ['friend', 'دوستان']] as const).map(([k, label]) => (
          <button
            key={k}
            onClick={() => { setType(k); setPage(1); }}
            className={clsx('rounded-full border px-3 py-1.5 text-xs font-bold transition', type === k ? 'border-secondary bg-secondary/10 text-secondary' : 'border-slate-200 text-slate-500 hover:border-secondary/40 dark:border-white/10 dark:text-slate-400')}
          >
            {label}
          </button>
        ))}
        <span className="mx-1 w-px bg-slate-200 dark:bg-white/10" />
        {([['all', 'همه'], ['win', 'برد'], ['loss', 'باخت'], ['draw', 'مساوی']] as const).map(([k, label]) => (
          <button
            key={k}
            onClick={() => { setResult(k); setPage(1); }}
            className={clsx('rounded-full border px-3 py-1.5 text-xs font-bold transition', result === k ? 'border-secondary bg-secondary/10 text-secondary' : 'border-slate-200 text-slate-500 hover:border-secondary/40 dark:border-white/10 dark:text-slate-400')}
          >
            {label}
          </button>
        ))}
        <span className="mx-1 w-px bg-slate-200 dark:bg-white/10" />
        {([['all', 'همه'], ['casual', 'آزاد'], ['ranked', 'رتبه‌بندی']] as const).map(([k, label]) => (
          <button
            key={k}
            onClick={() => { setMode(k); setPage(1); }}
            className={clsx('rounded-full border px-3 py-1.5 text-xs font-bold transition', mode === k ? 'border-secondary bg-secondary/10 text-secondary' : 'border-slate-200 text-slate-500 hover:border-secondary/40 dark:border-white/10 dark:text-slate-400')}
          >
            {label}
          </button>
        ))}
      </div>

      {isLoading ? (
        <div className="py-16 text-center text-sm text-slate-400">در حال بارگذاری…</div>
      ) : items.length === 0 ? (
        <div className="rounded-2xl border border-dashed border-slate-200 py-16 text-center text-sm text-slate-400 dark:border-white/10">
          بازی‌ای با این فیلترها پیدا نشد.
        </div>
      ) : (
        <div className="overflow-hidden rounded-2xl border border-slate-200 dark:border-white/10">
          <table className="w-full text-sm">
            <thead className="bg-slate-50 text-[11px] text-slate-400 dark:bg-white/5">
              <tr>
                <th className="px-4 py-2.5 text-right font-black">حریف</th>
                <th className="px-4 py-2.5 text-right font-black">نتیجه</th>
                <th className="px-4 py-2.5 text-right font-black">نحوه پایان</th>
                <th className="px-4 py-2.5 text-right font-black">حالت</th>
                <th className="px-4 py-2.5 text-right font-black">زمان</th>
                <th className="px-4 py-2.5 text-right font-black">حرکت</th>
                <th className="px-4 py-2.5 text-right font-black">تغییر امتیاز</th>
                <th className="px-4 py-2.5 text-right font-black">تاریخ</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100 dark:divide-white/5">
              {items.map((row) => (
                <tr
                  key={row.id}
                  onClick={() => navigate(`/games/chess/replay/${row.id}`)}
                  className="cursor-pointer bg-white transition hover:bg-slate-50 dark:bg-white/5 dark:hover:bg-white/10"
                >
                  <td className="px-4 py-3">
                    <div className="flex items-center gap-2">
                      <span className="flex h-8 w-8 items-center justify-center rounded-full bg-secondary/15 text-xs font-black text-secondary">
                        {row.opponent.isAi ? 'AI' : row.opponent.name?.[0] ?? '؟'}
                      </span>
                      <span className="font-bold">{row.opponent.name}</span>
                      {row.opponent.isAi && <span className="text-[10px] text-slate-400">(کامپیوتر)</span>}
                    </div>
                  </td>
                  <td className="px-4 py-3">
                    <span className={clsx('rounded-full px-2.5 py-0.5 text-[11px] font-black', row.result === 'win' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300' : row.result === 'loss' ? 'bg-red-100 text-red-600 dark:bg-red-500/15 dark:text-red-300' : 'bg-slate-100 text-slate-600 dark:bg-white/10 dark:text-slate-300')}>
                      {row.result === 'win' ? 'برد' : row.result === 'loss' ? 'باخت' : 'مساوی'}
                    </span>
                  </td>
                  <td className="px-4 py-3 text-xs text-slate-500">
                    {row.resultReason ? RESULT_REASON_LABEL[row.resultReason] ?? row.resultReason : '—'}
                  </td>
                  <td className="px-4 py-3 text-xs text-slate-500">{GAME_MODE_LABEL[row.mode]}</td>
                  <td className="px-4 py-3 text-xs font-mono text-slate-500">{timeControlLabel(row)}</td>
                  <td className="px-4 py-3 text-xs text-slate-500">{row.movesCount}</td>
                  <td className="px-4 py-3 text-xs">
                    {row.ratingDelta == null ? (
                      <span className="text-slate-300">—</span>
                    ) : (
                      <span className={clsx('font-black', row.ratingDelta >= 0 ? 'text-emerald-500' : 'text-red-500')}>
                        {row.ratingDelta >= 0 ? `+${row.ratingDelta}` : row.ratingDelta}
                      </span>
                    )}
                  </td>
                  <td className="whitespace-nowrap px-4 py-3 text-[11px] text-slate-400">{toJalaliTime(row.createdAt)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {(hasMore || page > 1) && (
        <div className="mt-4 flex items-center justify-center gap-2">
          <Button variant="secondary" size="sm" disabled={page <= 1} onClick={() => setPage((p) => p - 1)}>
            قبلی
          </Button>
          <span className="text-xs font-bold text-slate-400">صفحه {page}</span>
          <Button variant="secondary" size="sm" disabled={!hasMore} onClick={() => setPage((p) => p + 1)}>
            بعدی
          </Button>
        </div>
      )}
    </div>
  );
}