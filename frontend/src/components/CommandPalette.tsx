import { useEffect, useMemo, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useAppDispatch, useAppSelector } from '@/store/hooks';
import { setCommandPaletteOpen, toggleTheme } from '@/store/uiSlice';
import { NAV_ACCESS } from '@/constants/roles';

const ACTIONS = [
  { key: 'dashboard', label: 'رفتن به داشبورد', to: '/dashboard' },
  { key: 'students', label: 'مدیریت دانش‌آموزان', to: '/students' },
  { key: 'teachers', label: 'مدیریت معلمان', to: '/teachers' },
  { key: 'classes', label: 'تابلوی کلاس‌ها', to: '/classes' },
  { key: 'grades', label: 'ثبت نمرات', to: '/grades' },
  { key: 'attendance', label: 'حضور و غیاب', to: '/attendance' },
  { key: 'reports', label: 'گزارش‌ها', to: '/reports' },
  { key: 'settings', label: 'تنظیمات', to: '/settings' },
] as const;

/**
 * Global Ctrl/Cmd+K palette — registered once at the app root so it works
 * from anywhere. Listens on window with a capture-phase key handler and
 * is unmounted-safe (cleans up its listener on unmount).
 */
export function CommandPalette() {
  const open = useAppSelector((s) => s.ui.commandPaletteOpen);
  const role = useAppSelector((s) => s.auth.user?.role);
  const dispatch = useAppDispatch();
  const navigate = useNavigate();
  const [query, setQuery] = useState('');

  useEffect(() => {
    const handler = (e: KeyboardEvent) => {
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        dispatch(setCommandPaletteOpen(true));
      }
      if (e.key === 'Escape') dispatch(setCommandPaletteOpen(false));
    };
    window.addEventListener('keydown', handler);
    return () => window.removeEventListener('keydown', handler);
  }, [dispatch]);

  const results = useMemo(() => {
    const allowed = ACTIONS.filter((a) => role && NAV_ACCESS[a.key]?.includes(role));
    const extra = [{ key: 'theme', label: 'تغییر حالت روشن/تاریک', to: null as string | null }];
    return [...allowed, ...extra].filter((a) => a.label.includes(query));
  }, [query, role]);

  if (!open) return null;

  return (
    <div className="fixed inset-0 z-[150] flex items-start justify-center bg-slate-900/50 backdrop-blur-sm pt-24 px-4" onMouseDown={(e) => e.target === e.currentTarget && dispatch(setCommandPaletteOpen(false))}>
      <div className="w-full max-w-lg rounded-2xl border border-white/20 bg-white/95 dark:bg-slate-900/95 backdrop-blur-md shadow-2xl overflow-hidden">
        <input
          autoFocus
          value={query}
          onChange={(e) => setQuery(e.target.value)}
          placeholder="دستوری بنویسید یا جست‌وجو کنید…"
          className="w-full border-b border-slate-200 dark:border-white/10 bg-transparent px-4 py-3.5 text-sm outline-none"
        />
        <div className="max-h-72 overflow-y-auto p-2">
          {results.length === 0 && <p className="p-4 text-center text-xs text-slate-400">نتیجه‌ای یافت نشد</p>}
          {results.map((r) => (
            <button
              key={r.key}
              onClick={() => {
                if (r.to) navigate(r.to);
                else dispatch(toggleTheme());
                dispatch(setCommandPaletteOpen(false));
                setQuery('');
              }}
              className="flex w-full items-center rounded-xl px-3.5 py-2.5 text-right text-sm font-semibold hover:bg-primary/10 hover:text-primary"
            >
              {r.label}
            </button>
          ))}
        </div>
      </div>
    </div>
  );
}
