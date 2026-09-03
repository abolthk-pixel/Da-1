import { useAppDispatch, useAppSelector } from '@/store/hooks';
import { toggleTheme, setSidebarOpen, setCommandPaletteOpen } from '@/store/uiSlice';
import { logout } from '@/store/authSlice';
import { ROLE_LABEL } from '@/constants/roles';
import { useNavigate } from 'react-router-dom';
import { Icon } from '@/components/icons/Icon';
import { NotificationCenter } from '@/components/NotificationCenter';

export function Topbar() {
  const dispatch = useAppDispatch();
  const navigate = useNavigate();
  const theme = useAppSelector((s) => s.ui.theme);
  const user = useAppSelector((s) => s.auth.user);

  const initials = user ? `${user.firstName[0]}${user.lastName[0]}` : '';

  return (
    <header className="sticky top-0 z-20 flex items-center gap-3 border-b border-slate-200 dark:border-white/10 bg-white/90 dark:bg-[#0B1120]/90 backdrop-blur px-4 sm:px-6 py-3">
      <button
        onClick={() => dispatch(setSidebarOpen(true))}
        className="md:hidden h-10 w-10 rounded-lg border border-slate-200 dark:border-white/10 flex items-center justify-center text-slate-500"
        aria-label="باز کردن منو"
      >
        <Icon name="menu" />
      </button>

      <button
        onClick={() => dispatch(setCommandPaletteOpen(true))}
        className="hidden sm:flex flex-1 max-w-xs items-center gap-2 rounded-lg border border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 px-3.5 py-2.5 text-xs text-slate-400"
      >
        <Icon name="search" size={16} />
        جست‌وجوی سراسری…
        <kbd className="mr-auto rounded-md border border-slate-300 dark:border-white/10 px-1.5 py-0.5 text-[10px] num">Ctrl K</kbd>
      </button>

      <div className="flex-1" />

      <button
        onClick={() => dispatch(toggleTheme())}
        aria-label="تغییر حالت روشن/تاریک"
        className="h-10 w-10 rounded-lg border border-slate-200 dark:border-white/10 flex items-center justify-center text-slate-500"
      >
        <Icon name={theme === 'light' ? 'moon' : 'sun'} />
      </button>

      <NotificationCenter />

      <div className="flex items-center gap-2.5 rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 py-1.5 pl-3 pr-1.5">
        <div className="flex h-8 w-8 items-center justify-center rounded-md bg-primary text-[11px] font-bold text-white">
          {initials}
        </div>
        <div className="hidden sm:block leading-tight">
          <b className="block text-xs text-slate-800 dark:text-white">{user ? `${user.firstName} ${user.lastName}` : ''}</b>
          <span className="text-[10px] text-slate-400">{user ? ROLE_LABEL[user.role] : ''}</span>
        </div>
        <button
          onClick={() => { dispatch(logout()); navigate('/login'); }}
          aria-label="خروج از حساب"
          className="mr-1 h-8 w-8 rounded-md text-red-500 hover:bg-red-50 dark:hover:bg-red-500/10 flex items-center justify-center"
        >
          <Icon name="logout" size={16} />
        </button>
      </div>
    </header>
  );
}
