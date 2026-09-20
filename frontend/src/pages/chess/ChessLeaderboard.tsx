import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { chessApi } from '@/api/chess';
import { Button } from '@/components/ui/Button';
import { Icon } from '@/components/icons/Icon';
import { useAppSelector } from '@/store/hooks';
import clsx from 'clsx';

const PERIODS = [
  { id: 'global', label: 'سراسری' },
  { id: 'week', label: 'هفته' },
  { id: 'month', label: 'ماه' },
  { id: 'class', label: 'کلاس' },
] as const;

export default function ChessLeaderboard() {
  const navigate = useNavigate();
  const me = useAppSelector((s) => s.auth.user);
  const [period, setPeriod] = useState<(typeof PERIODS)[number]['id']>('global');

  const { data, isLoading } = useQuery({
    queryKey: ['chess', 'leaderboard', period],
    queryFn: () => chessApi.leaderboard(period),
    staleTime: 30_000,
  });

  const rows = data?.data.rows ?? [];

  return (
    <div className="mx-auto max-w-4xl">
      <button onClick={() => navigate('/games')} className="mb-1 flex items-center gap-1 text-xs font-bold text-secondary hover:underline">
        <Icon name="chevronRight" size={14} /> بازگشت به مرکز بازی
      </button>
      <h1 className="mb-1 text-xl font-black sm:text-2xl">رتبه‌بندی شطرنج</h1>
      <p className="mb-5 text-sm text-slate-500 dark:text-slate-400">بر اساس بازی‌های واقعی ذخیره‌شده در پایگاه‌داده — هیچ دادهٔ ثابتی وجود ندارد.</p>

      <div className="mb-5 flex flex-wrap gap-2">
        {PERIODS.map((p) => (
          <button
            key={p.id}
            onClick={() => setPeriod(p.id)}
            className={clsx('rounded-full border px-4 py-1.5 text-xs font-bold transition', period === p.id ? 'border-secondary bg-secondary/10 text-secondary' : 'border-slate-200 text-slate-500 hover:border-secondary/40 dark:border-white/10 dark:text-slate-400')}
          >
            {p.label}
          </button>
        ))}
      </div>

      {data?.data.myRank != null && (
        <div className="mb-5 flex flex-wrap items-center gap-3 rounded-2xl border border-secondary/30 bg-secondary/5 px-4 py-3 text-sm">
          <span className="flex items-center gap-2 font-black text-secondary">
            <Icon name="crown" size={16} /> رتبه شما: {data.data.myRank}
          </span>
          <span className="text-xs text-slate-500">امتیاز: {data.data.myRating}</span>
        </div>
      )}

      {isLoading ? (
        <div className="py-16 text-center text-sm text-slate-400">در حال بارگذاری…</div>
      ) : rows.length === 0 ? (
        <div className="rounded-2xl border border-dashed border-slate-200 py-16 text-center text-sm text-slate-400 dark:border-white/10">
          هنوز بازی رتبه‌بندیشده‌ای ثبت نشده است.
        </div>
      ) : (
        <div className="overflow-hidden rounded-2xl border border-slate-200 dark:border-white/10">
          <table className="w-full text-sm">
            <thead className="bg-slate-50 text-[11px] text-slate-400 dark:bg-white/5">
              <tr>
                <th className="w-12 px-3 py-2.5 text-center font-black">#</th>
                <th className="px-4 py-2.5 text-right font-black">بازیکن</th>
                <th className="px-4 py-2.5 text-center font-black">امتیاز</th>
                <th className="px-4 py-2.5 text-center font-black">بازی</th>
                <th className="px-4 py-2.5 text-center font-black">برد</th>
                <th className="px-4 py-2.5 text-center font-black">باخت</th>
                <th className="px-4 py-2.5 text-center font-black">مساوی</th>
                {period !== 'global' && period !== 'class' && <th className="px-4 py-2.5 text-center font-black">بردِ دوره</th>}
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100 bg-white dark:divide-white/5 dark:bg-white/5">
              {rows.map((r, i) => {
                const mine = r.id === me?.id;
                return (
                  <tr key={r.id} className={clsx(mine ? 'bg-secondary/10' : '', 'hover:bg-slate-50 dark:hover:bg-white/10')}>
                    <td className="px-3 py-3 text-center">
                      {i === 0 ? (
                        <span className="text-lg">🥇</span>
                      ) : i === 1 ? (
                        <span className="text-lg">🥈</span>
                      ) : i === 2 ? (
                        <span className="text-lg">🥉</span>
                      ) : (
                        <span className="font-mono text-xs text-slate-400">{i + 1}</span>
                      )}
                    </td>
                    <td className="px-4 py-3">
                      <div className="flex items-center gap-2.5">
                        <span className={clsx('flex h-8 w-8 items-center justify-center rounded-full text-xs font-black', mine ? 'bg-secondary text-white' : 'bg-slate-100 text-slate-500 dark:bg-white/10 dark:text-slate-300')}>
                          {r.avatar ? <img src={r.avatar} alt="" className="h-full w-full rounded-full object-cover" /> : (r.name?.[0] ?? '؟')}
                        </span>
                        <span className="font-bold">{r.name}{mine && <span className="mr-1 text-[10px] text-secondary">(شما)</span>}</span>
                      </div>
                    </td>
                    <td className="px-4 py-3 text-center font-black text-secondary">{r.rating}</td>
                    <td className="px-4 py-3 text-center text-xs text-slate-500">{r.games}</td>
                    <td className="px-4 py-3 text-center text-xs font-bold text-emerald-500">{r.wins}</td>
                    <td className="px-4 py-3 text-center text-xs font-bold text-red-400">{r.losses}</td>
                    <td className="px-4 py-3 text-center text-xs text-slate-500">{r.draws}</td>
                    {period !== 'global' && period !== 'class' && (
                      <td className="px-4 py-3 text-center text-xs font-black text-amber-500">{r.periodWins ?? 0}</td>
                    )}
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      )}
    </div>
  );
}