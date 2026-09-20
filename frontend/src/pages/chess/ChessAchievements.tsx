import { useNavigate } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { chessApi } from '@/api/chess';
import { Icon, type IconName } from '@/components/icons/Icon';
import { toJalali } from '@/constants/chess';
import clsx from 'clsx';

const ICON_MAP: Record<string, IconName> = {
  chess: 'chess',
  trophy: 'trophy',
  award: 'award',
  gamepad: 'gamepad',
  flame: 'star',
  crosshair: 'target',
  sword: 'ban',
  cpu: 'database',
  chart: 'chart',
  crown: 'crown',
  shield: 'shield',
};

export default function ChessAchievements() {
  const navigate = useNavigate();
  const { data, isLoading } = useQuery({ queryKey: ['chess', 'achievements'], queryFn: chessApi.achievements });

  const items = data?.data.items ?? [];

  return (
    <div className="mx-auto max-w-4xl">
      <button onClick={() => navigate('/games')} className="mb-1 flex items-center gap-1 text-xs font-bold text-secondary hover:underline">
        <Icon name="chevronRight" size={14} /> بازگشت به مرکز بازی
      </button>
      <h1 className="mb-1 text-xl font-black sm:text-2xl">دستاوردهای شطرنج</h1>
      <p className="mb-5 text-sm text-slate-500 dark:text-slate-400">
        از روی دادهٔ واقعی بازی‌های شما محاسبه می‌شود.
        {data && <span className="font-bold text-secondary"> {data.data.unlockedCount} از {data.data.totalCount} باز شده</span>}
      </p>

      <div className="mb-6 h-2.5 overflow-hidden rounded-full bg-slate-100 dark:bg-white/10">
        <div
          className="h-full rounded-full bg-gradient-to-l from-secondary to-primary transition-all duration-500"
          style={{ width: data ? `${(data.data.unlockedCount / Math.max(1, data.data.totalCount)) * 100}%` : '0%' }}
        />
      </div>

      {isLoading ? (
        <div className="py-16 text-center text-sm text-slate-400">در حال بارگذاری…</div>
      ) : (
        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
          {items.map((a) => (
            <div
              key={a.id}
              className={clsx(
                'flex items-start gap-3 rounded-2xl border p-4 transition',
                a.unlocked
                  ? 'border-amber-300/50 bg-gradient-to-br from-amber-50 to-white dark:from-amber-500/10 dark:to-white/5'
                  : 'border-slate-200 bg-white opacity-70 grayscale dark:border-white/10 dark:bg-white/5'
              )}
            >
              <span className={clsx('flex h-11 w-11 shrink-0 items-center justify-center rounded-xl', a.unlocked ? 'bg-amber-100 text-amber-600 dark:bg-amber-500/20 dark:text-amber-300' : 'bg-slate-100 text-slate-400 dark:bg-white/10')}>
                <Icon name={ICON_MAP[a.icon] ?? 'award'} size={22} />
              </span>
              <div className="min-w-0">
                <div className="flex items-center gap-1.5 text-sm font-black">
                  {a.title}
                  {a.unlocked && <Icon name="check" size={14} className="text-emerald-500" />}
                </div>
                <p className="mt-0.5 text-xs leading-5 text-slate-500 dark:text-slate-400">{a.description}</p>
                <div className="mt-1.5 text-[10px] text-slate-400">
                  {a.unlocked ? `باز شده در ${toJalali(a.unlockedAt)}` : 'هنوز باز نشده'}
                </div>
              </div>
            </div>
          ))}
        </div>
      )}
    </div>
  );
}