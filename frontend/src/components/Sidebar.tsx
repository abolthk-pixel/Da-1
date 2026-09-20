import { NavLink } from 'react-router-dom';
import { useAppSelector, useAppDispatch } from '@/store/hooks';
import { setSidebarOpen } from '@/store/uiSlice';
import { NAV_ACCESS } from '@/constants/roles';
import { Icon, type IconName } from '@/components/icons/Icon';
import { useBranding } from '@/hooks/useBranding';
import clsx from 'clsx';

const NAV_ITEMS: { key: keyof typeof NAV_ACCESS; label: string; icon: IconName; to: string; section: string }[] = [
  { key: 'dashboard', label: 'داشبورد', icon: 'dashboard', to: '/dashboard', section: 'اصلی' },
  { key: 'students', label: 'دانش‌آموزان', icon: 'students', to: '/students', section: 'اصلی' },
  { key: 'teachers', label: 'معلمان', icon: 'teachers', to: '/teachers', section: 'اصلی' },
  { key: 'classes', label: 'کلاس‌ها', icon: 'classes', to: '/classes', section: 'اصلی' },
  { key: 'subjects', label: 'دروس', icon: 'subjects', to: '/subjects', section: 'اصلی' },
  { key: 'grades', label: 'نمرات', icon: 'grades', to: '/grades', section: 'آموزش' },
  { key: 'attendance', label: 'حضور و غیاب', icon: 'attendance', to: '/attendance', section: 'آموزش' },
  { key: 'assignments', label: 'تکالیف', icon: 'assignments', to: '/assignments', section: 'آموزش' },
  { key: 'exams', label: 'آزمون‌ها', icon: 'exam', to: '/exams', section: 'آموزش' },
  { key: 'communications', label: 'پیام‌رسان', icon: 'communications', to: '/messenger', section: 'تعامل' },
  { key: 'announcements', label: 'اطلاعیه‌ها', icon: 'megaphone', to: '/communications', section: 'تعامل' },
  { key: 'achievements', label: 'افتخارات', icon: 'award', to: '/achievements', section: 'تعامل' },
  { key: 'parents', label: 'والدین', icon: 'parent', to: '/parents', section: 'تعامل' },
  { key: 'articles', label: 'مرکز دانش', icon: 'article', to: '/articles', section: 'محتوا' },
  { key: 'gallery', label: 'گالری', icon: 'gallery', to: '/gallery', section: 'محتوا' },
  { key: 'calendar', label: 'تقویم', icon: 'calendar', to: '/calendar', section: 'محتوا' },
  { key: 'finance', label: 'مالی', icon: 'finance', to: '/finance', section: 'مدیریت' },
  { key: 'library', label: 'کتابخانه', icon: 'book', to: '/library', section: 'مدیریت' },
  { key: 'transport', label: 'سرویس مدرسه', icon: 'bus', to: '/transport', section: 'مدیریت' },
  { key: 'files', label: 'فایل‌ها', icon: 'files', to: '/files', section: 'مدیریت' },
  { key: 'reports', label: 'گزارش‌ها', icon: 'reports', to: '/reports', section: 'مدیریت' },
  { key: 'settings', label: 'تنظیمات', icon: 'settings', to: '/settings', section: 'سیستم' },
  { key: 'chess', label: 'سرگرمی و بازی‌ها', icon: 'gamepad', to: '/games', section: 'سیستم' },
];

export function Sidebar() {
  const role = useAppSelector((s) => s.auth.user?.role);
  const open = useAppSelector((s) => s.ui.sidebarOpen);
  const dispatch = useAppDispatch();
  const branding = useBranding();

  const visible = NAV_ITEMS.filter((item) => role && NAV_ACCESS[item.key]?.includes(role));
  const sections = Array.from(new Set(visible.map((i) => i.section)));

  return (
    <>
      {open && (
        <div
          className="fixed inset-0 z-30 bg-slate-900/40 md:hidden"
          onClick={() => dispatch(setSidebarOpen(false))}
          aria-hidden="true"
        />
      )}
      <aside
        className={clsx(
          'fixed md:sticky top-0 z-40 h-screen w-64 shrink-0 overflow-y-auto border-l border-slate-200 dark:border-white/10 bg-white dark:bg-[#0B1120] p-4 transition-transform duration-200',
          open ? 'translate-x-0' : 'translate-x-full md:translate-x-0'
        )}
        aria-label="منوی اصلی"
      >
        <div className="mb-6 flex items-center gap-2.5 px-2">
          {branding.logoUrl ? (
            <img src={branding.logoUrl} alt={branding.schoolName} className="h-10 w-10 rounded-lg object-cover" />
          ) : (
            <span className="flex h-10 w-10 items-center justify-center rounded-lg bg-primary text-white">
              <Icon name="building" size={20} />
            </span>
          )}
          <div className="min-w-0">
            <b className="block truncate text-sm font-extrabold text-slate-800 dark:text-white">{branding.schoolName}</b>
            <span className="text-[11px] text-slate-400">سامانه مدیریت مدرسه</span>
          </div>
        </div>

        {sections.map((section) => (
          <div key={section}>
            <div className="mt-4 mb-1.5 px-2 text-[10px] font-bold uppercase tracking-wide text-slate-400">{section}</div>
            {visible.filter((i) => i.section === section).map((item) => (
              <NavLink
                key={item.key}
                to={item.to}
                onClick={() => dispatch(setSidebarOpen(false))}
                className={({ isActive }) =>
                  clsx(
                    'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-semibold transition-colors',
                    isActive ? 'bg-primary/10 text-primary dark:text-secondary' : 'text-slate-500 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-white/5'
                  )
                }
              >
                <Icon name={item.icon} size={18} />
                {item.label}
              </NavLink>
            ))}
          </div>
        ))}
      </aside>
    </>
  );
}
