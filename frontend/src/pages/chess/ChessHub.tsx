import { useQuery } from '@tanstack/react-query';
import { useNavigate } from 'react-router-dom';
import { chessApi } from '@/api/chess';
import { Button } from '@/components/ui/Button';
import { Icon } from '@/components/icons/Icon';
import { useAppSelector } from '@/store/hooks';
import {
  DIFFICULTY_LABEL,
  GAME_MODE_LABEL,
  RESULT_LABEL,
  RESULT_REASON_LABEL,
  timeControlLabel,
  toJalaliTime,
} from '@/constants/chess';
import clsx from 'clsx';

/** "coming soon" future game slots — architecture allows adding real games */
const COMING_SOON = [
  { key: 'checkers', name: 'چکرز', icon: 'grid', desc: 'به‌زودی' },
  { key: 'backgammon', name: 'تخته‌نرد', icon: 'star', desc: 'به‌زودی' },
  { key: 'memory', name: 'بازی حافظه', icon: 'heart', desc: 'به‌زودی' },
];

export default function ChessHub() {
  const navigate = useNavigate();
  const me = useAppSelector((s) => s.auth.user);

  const hubQ = useQuery({ queryKey: ['chess', 'hub'], queryFn: chessApi.hub, staleTime: 15_000 });
  const hub = hubQ.data?.data;
  const activeGame = hub?.activeGame ?? null;

  const stats = hub?.stats;
  const winRate = stats && stats.gamesPlayed > 0 ? Math.round((stats.wins * 100) / stats.gamesPlayed) : 0;

  return (
    <div className="mx-auto max-w-6xl">
      <div className="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="text-xl font-black sm:text-2xl">سرگرمی و بازی‌ها</h1>
          <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">مرکز بازی‌های مدرسه — همه بازی‌ها زنده، رتبه‌بندیشده و واقعی.</p>
        </div>
        {me && (
          <Button variant="secondary" size="sm" onClick={() => navigate('/games/chess/profile')}>
            <Icon name="users" size={14} />
            {me.firstName} {me.lastName} — {stats?.rating ?? 1200}
          </Button>
        )}
      </div>

      {/* continue active game */}
      {activeGame && (
        <div className="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-secondary/40 bg-gradient-to-l from-secondary/15 to-transparent p-4">
          <div>
            <div className="flex items-center gap-2 text-sm font-black text-secondary">
              <span className="h-2 w-2 animate-pulse rounded-full bg-secondary" />
              بازی ناتمام شما
            </div>
            <div className="mt-0.5 text-xs text-slate-500">
              #{activeGame.id} · {activeGame.players.white.name} در برابر {activeGame.players.black.name} · {GAME_MODE_LABEL[activeGame.mode]} · {timeControlLabel(activeGame)}
            </div>
          </div>
          <Button onClick={() => navigate(`/games/chess?id=${activeGame.id}`)}>
            ادامه بازی <Icon name="play" size={14} />
          </Button>
        </div>
      )}

      {/* main chess card */}
      <div className="mb-8 grid gap-5 lg:grid-cols-[1.4fr_1fr]">
        <div className="relative overflow-hidden rounded-3xl border border-slate-200 bg-gradient-to-br from-slate-900 via-slate-800 to-primary-dark p-6 text-white dark:border-white/10">
          <div className="absolute -left-6 -top-6 h-40 w-40 rounded-full bg-white/5" aria-hidden="true" />
          <div className="absolute -bottom-10 right-10 h-52 w-52 rounded-full bg-white/5" aria-hidden="true" />
          <div className="relative">
            <div className="mb-2 flex items-center gap-2 text-[11px] font-black tracking-wide text-secondary">
              <span className="rounded-full bg-white/10 px-2 py-0.5">دسته: تخته‌ای</span>
            </div>
            <div className="mb-2 flex items-center gap-3">
              <span className="flex h-14 w-14 items-center justify-center rounded-2xl bg-white/10 text-4xl">♞</span>
              <div>
                <h2 className="text-2xl font-black">شطرنج</h2>
                <p className="text-xs text-slate-300">مقابل کامپیوتر یا دوستان · موتور واقعی با ۵ سطح دشواری</p>
              </div>
            </div>

            <div className="mt-4 grid grid-cols-3 gap-2">
              {([1, 3, 5] as const).map((lvl) => (
                <div key={lvl} className="rounded-xl bg-white/10 px-3 py-2 text-center">
                  <div className="text-sm font-black">{DIFFICULTY_LABEL[lvl]}</div>
                  <div className="text-[10px] text-slate-300">سطح {lvl}</div>
                </div>
              ))}
            </div>

            <div className="mt-5 flex flex-wrap gap-2">
              <Button onClick={() => navigate('/games/chess')}>
                <Icon name="chess" size={16} /> بازی با کامپیوتر
              </Button>
              <Button variant="secondary" className="!text-slate-800 dark:!text-white" onClick={() => navigate('/games/chess?tab=friend')}>
                <Icon name="users" size={16} /> بازی با دوستان
              </Button>
              <Button variant="secondary" className="!text-slate-800 dark:!text-white" onClick={() => navigate('/games/chess/history')}>
                <Icon name="clock" size={16} /> تاریخچه
              </Button>
            </div>
          </div>
        </div>

        {/* my stats snapshot */}
        <div className="rounded-3xl border border-slate-200 bg-white p-5 dark:border-white/10 dark:bg-white/5">
          <h3 className="mb-3 flex items-center gap-2 text-sm font-black">
            <Icon name="chart" size={16} /> آمار من
          </h3>
          {!stats ? (
            <p className="py-6 text-center text-xs text-slate-400">در حال بارگذاری…</p>
          ) : (
            <div className="space-y-3">
              <div className="grid grid-cols-3 gap-2 text-center">
                <div className="rounded-xl bg-slate-50 py-3 dark:bg-black/30">
                  <div className="text-xl font-black text-secondary">{stats.rating}</div>
                  <div className="text-[10px] text-slate-400">امتیاز</div>
                </div>
                <div className="rounded-xl bg-slate-50 py-3 dark:bg-black/30">
                  <div className="text-xl font-black">{stats.gamesPlayed}</div>
                  <div className="text-[10px] text-slate-400">بازی</div>
                </div>
                <div className="rounded-xl bg-slate-50 py-3 dark:bg-black/30">
                  <div className="text-xl font-black text-emerald-500">{winRate}٪</div>
                  <div className="text-[10px] text-slate-400">برد</div>
                </div>
              </div>
              <div className="flex items-center justify-between text-xs">
                <span className="text-slate-400">برد / باخت / مساوی</span>
                <span className="font-bold">{stats.wins} / {stats.losses} / {stats.draws}</span>
              </div>
              <div className="flex items-center justify-between text-xs">
                <span className="text-slate-400">بهترین رکورد متوالی</span>
                <span className="font-bold">{stats.bestStreak}</span>
              </div>
              <div className="flex items-center justify-between text-xs">
                <span className="text-slate-400">بازی با کامپیوتر</span>
                <span className="font-bold">{stats.gamesVsAi}</span>
              </div>
            </div>
          )}
          <div className="mt-4 grid grid-cols-2 gap-2">
            <Button variant="secondary" size="sm" onClick={() => navigate('/games/chess/leaderboard')}><Icon name="trophy" size={13} /> رتبه‌بندی</Button>
            <Button variant="secondary" size="sm" onClick={() => navigate('/games/chess/achievements')}><Icon name="award" size={13} /> دستاوردها</Button>
            <Button variant="secondary" size="sm" onClick={() => navigate('/games/chess/profile')}><Icon name="users" size={13} /> پروفایل شطرنج</Button>
            <Button variant="secondary" size="sm" onClick={() => navigate('/games/chess/history')}><Icon name="list" size={13} /> تاریخچه</Button>
          </div>
        </div>
      </div>

      {/* incoming invitations */}
      {hub?.incomingInvitations && hub.incomingInvitations.length > 0 && (
        <div className="mb-6 rounded-2xl border border-secondary/30 bg-secondary/5 p-4">
          <h3 className="mb-2 flex items-center gap-2 text-sm font-black text-secondary">
            <Icon name="bell" size={15} /> دعوت بازی برای شما ({hub.incomingInvitations.length})
          </h3>
          <p className="text-xs text-slate-500">برای پذیرش یا رد، وارد صفحه شطرنج شوید.</p>
          <Button size="sm" className="mt-2" onClick={() => navigate('/games/chess')}>
            مشاهده دعوت‌ها
          </Button>
        </div>
      )}

      {/* game registry (future games slot) */}
      <h3 className="mb-3 flex items-center gap-2 text-sm font-black">
        <Icon name="gamepad" size={16} /> بازی‌های موجود
      </h3>
      <div className="mb-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <button
          onClick={() => navigate('/games/chess')}
          className="group flex flex-col items-start gap-3 rounded-2xl border border-slate-200 bg-white p-5 text-right transition hover:-translate-y-0.5 hover:shadow-lg dark:border-white/10 dark:bg-white/5"
        >
          <span className="flex h-11 w-11 items-center justify-center rounded-xl bg-primary/10 text-2xl text-primary">♞</span>
          <div>
            <div className="text-sm font-black">شطرنج</div>
            <div className="mt-0.5 text-xs text-emerald-500">● فعال و زنده</div>
          </div>
        </button>
        {COMING_SOON.map((g) => (
          <div key={g.key} className="flex flex-col items-start gap-3 rounded-2xl border border-dashed border-slate-200 bg-white/50 p-5 dark:border-white/10 dark:bg-white/[0.03]">
            <span className="flex h-11 w-11 items-center justify-center rounded-xl bg-slate-100 text-slate-400 dark:bg-white/10">
              <Icon name={g.icon as 'grid'} size={22} />
            </span>
            <div>
              <div className="text-sm font-black text-slate-400">{g.name}</div>
              <div className="mt-0.5 text-xs text-slate-300 dark:text-slate-600">{g.desc}</div>
            </div>
          </div>
        ))}
      </div>

      {/* recent games */}
      {hub?.recentGames && hub.recentGames.length > 0 && (
        <>
          <h3 className="mb-3 flex items-center gap-2 text-sm font-black">
            <Icon name="clock" size={16} /> بازی‌های اخیر
          </h3>
          <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
            {hub.recentGames.map((g) => (
              <button
                key={g.id}
                onClick={() => navigate(`/games/chess/replay/${g.id}`)}
                className={clsx(
                  'flex items-center justify-between gap-2 rounded-xl border p-3 text-right transition hover:shadow-md dark:border-white/10',
                  g.result === 'draw'
                    ? 'border-slate-200 bg-white dark:bg-white/5'
                    : (g.players.white.id === me?.id ? g.result === 'white' : g.result === 'black')
                      ? 'border-emerald-300/40 bg-emerald-50/60 dark:bg-emerald-500/10'
                      : 'border-red-200/50 bg-red-50/40 dark:bg-red-500/5'
                )}
              >
                <div className="min-w-0">
                  <div className="truncate text-xs font-bold">{g.players.white.name} در برابر {g.players.black.name}</div>
                  <div className="mt-0.5 text-[10px] text-slate-400">{GAME_MODE_LABEL[g.mode]} · {timeControlLabel(g)} · {toJalaliTime(g.finishedAt)}</div>
                </div>
                <div className="shrink-0 text-center">
                  <div className="text-xs font-black">
                    {g.result === 'draw' ? RESULT_LABEL.draw : `${RESULT_LABEL[g.result ?? ''] ?? ''}`}
                  </div>
                  <div className="text-[9px] text-slate-400">{g.resultReason ? RESULT_REASON_LABEL[g.resultReason] ?? g.resultReason : ''}</div>
                </div>
              </button>
            ))}
          </div>
        </>
      )}

      <div className="mt-8 text-center text-[11px] text-slate-300 dark:text-slate-600">
        قوانین شطرنج، ساعت و نتایج به‌صورت سرورمحور محاسبه می‌شوند — هیچ حرکتی بدون تأیید سرور ثبت نمی‌شود.
      </div>
    </div>
  );
}