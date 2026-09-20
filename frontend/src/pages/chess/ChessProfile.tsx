import { useNavigate } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { chessApi } from '@/api/chess';
import { Button } from '@/components/ui/Button';
import { Icon } from '@/components/icons/Icon';
import { useAppSelector } from '@/store/hooks';
import { GAME_MODE_LABEL, RESULT_LABEL, timeControlLabel, toJalaliTime } from '@/constants/chess';
import clsx from 'clsx';

export default function ChessProfile() {
  const navigate = useNavigate();
  const me = useAppSelector((s) => s.auth.user);
  const { data, isLoading } = useQuery({ queryKey: ['chess', 'stats'], queryFn: chessApi.statsMe });

  const s = data?.data;

  return (
    <div className="mx-auto max-w-5xl">
      <button onClick={() => navigate('/games')} className="mb-1 flex items-center gap-1 text-xs font-bold text-secondary hover:underline">
        <Icon name="chevronRight" size={14} /> بازگشت به مرکز بازی
      </button>
      <h1 className="mb-6 text-xl font-black sm:text-2xl">پروفایل شطرنج</h1>

      {isLoading || !s ? (
        <div className="py-16 text-center text-sm text-slate-400">در حال بارگذاری…</div>
      ) : (
        <>
          {/* header card */}
          <div className="mb-6 flex flex-wrap items-center gap-4 rounded-3xl border border-slate-200 bg-white p-5 dark:border-white/10 dark:bg-white/5">
            <div className="flex h-16 w-16 items-center justify-center rounded-2xl bg-secondary/15 text-2xl font-black text-secondary">
              {me?.firstName?.[0] ?? '؟'}
            </div>
            <div>
              <div className="text-lg font-black">{me?.firstName} {me?.lastName}</div>
              <div className="text-xs text-slate-400">
                رتبه {s.rank} از {s.totalPlayers} بازیکن · رکورد امتیاز: {s.stats.highestRating}
              </div>
            </div>
            <div className="mr-auto flex items-center gap-2">
              <Button variant="secondary" size="sm" onClick={() => navigate('/games/chess/history')}><Icon name="clock" size={13} /> تاریخچه</Button>
              <Button variant="secondary" size="sm" onClick={() => navigate('/games/chess/leaderboard')}><Icon name="trophy" size={13} /> رتبه‌بندی</Button>
            </div>
          </div>

          {/* stat tiles */}
          <div className="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
            {[
              { label: 'امتیاز فعلی', value: String(s.stats.rating), accent: 'text-secondary' },
              { label: 'بازی‌ها', value: String(s.stats.gamesPlayed) },
              { label: 'بردها', value: String(s.stats.wins), accent: 'text-emerald-500' },
              { label: 'باخت‌ها', value: String(s.stats.losses), accent: 'text-red-400' },
              { label: 'مساوی‌ها', value: String(s.stats.draws) },
              { label: 'برد متوالی فعلی', value: String(s.stats.winStreak) },
              { label: 'بهترین رکورد متوالی', value: String(s.stats.bestStreak) },
              { label: 'مات‌ها', value: String(s.stats.checkmates) },
              { label: 'بازی با کامپیوتر', value: String(s.stats.gamesVsAi) },
              { label: 'بازی با بازیکنان', value: String(s.stats.gamesVsPlayers) },
              { label: 'برد مقابل کامپیوتر', value: String(s.stats.aiWins) },
              { label: 'بازی رتبه‌بندی‌شده', value: String(s.stats.ratedGames) },
            ].map((t) => (
              <div key={t.label} className="rounded-2xl border border-slate-200 bg-white p-4 text-center dark:border-white/10 dark:bg-white/5">
                <div className={clsx('text-2xl font-black', t.accent ?? '')}>{t.value}</div>
                <div className="mt-1 text-[11px] text-slate-400">{t.label}</div>
              </div>
            ))}
          </div>

          <div className="grid gap-5 lg:grid-cols-2">
            {/* rating history */}
            <div className="rounded-2xl border border-slate-200 bg-white p-5 dark:border-white/10 dark:bg-white/5">
              <h3 className="mb-3 flex items-center gap-2 text-sm font-black">
                <Icon name="chart" size={15} /> تغییرات امتیاز (۱۵ بازی اخیر رتبه‌بندی)
              </h3>
              {s.ratingHistory.length === 0 ? (
                <p className="py-8 text-center text-xs text-slate-400">هنوز بازی رتبه‌بندیشده‌ای انجام نداده‌اید.</p>
              ) : (
                <div className="space-y-1.5">
                  {s.ratingHistory.map((h) => (
                    <div key={h.id} className="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-2 text-xs dark:bg-black/20">
                      <span className="text-slate-500">{toJalaliTime(h.createdAt ?? h.game?.createdAt)}</span>
                      <span className="font-bold text-slate-600 dark:text-slate-300">{h.ratingBefore} ← {h.ratingAfter}</span>
                      <span className={clsx('font-black', h.delta >= 0 ? 'text-emerald-500' : 'text-red-500')}>
                        {h.delta >= 0 ? `+${h.delta}` : h.delta}
                      </span>
                    </div>
                  ))}
                </div>
              )}
            </div>

            {/* recent games */}
            <div className="rounded-2xl border border-slate-200 bg-white p-5 dark:border-white/10 dark:bg-white/5">
              <h3 className="mb-3 flex items-center gap-2 text-sm font-black">
                <Icon name="clock" size={15} /> بازی‌های اخیر
              </h3>
              {s.recentGames.length === 0 ? (
                <p className="py-8 text-center text-xs text-slate-400">هنوز بازی‌ای ثبت نشده است.</p>
              ) : (
                <div className="space-y-1.5">
                  {s.recentGames.map((g) => {
                    const won = g.result === 'draw' ? null : g.result;
                    return (
                      <button
                        key={g.id}
                        onClick={() => navigate(`/games/chess/replay/${g.id}`)}
                        className="flex w-full items-center justify-between rounded-lg bg-slate-50 px-3 py-2 text-left text-xs hover:bg-slate-100 dark:bg-black/20 dark:hover:bg-white/5"
                      >
                        <span className="min-w-0">
                          <span className="block truncate font-bold text-slate-600 dark:text-slate-300">
                            {g.players.white.name} — {g.players.black.name}
                          </span>
                          <span className="text-[10px] text-slate-400">
                            {GAME_MODE_LABEL[g.mode]} · {timeControlLabel(g)} · {g.movesCount} حرکت · {toJalaliTime(g.finishedAt)}
                          </span>
                        </span>
                        <span className={clsx('mr-2 shrink-0 rounded-full px-2 py-0.5 text-[10px] font-black', won === null ? 'bg-slate-100 text-slate-500 dark:bg-white/10' : won ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300' : 'bg-red-100 text-red-600 dark:bg-red-500/15 dark:text-red-300')}>
                          {RESULT_LABEL[g.result ?? 'draw']}
                        </span>
                      </button>
                    );
                  })}
                </div>
              )}
            </div>
          </div>
        </>
      )}
    </div>
  );
}