import { Card } from '@/components/ui/Card';
import { Icon, type IconName } from '@/components/icons/Icon';

/**
 * Explicitly-labeled placeholder for pages not yet built out.
 * Routed and RBAC-guarded exactly like every finished page — only the
 * page body itself is a stub — so nothing 404s and nothing bypasses
 * access control just because it isn't finished yet.
 */
export default function ComingSoon({ title, icon = 'clock' }: { title: string; icon?: IconName }) {
  return (
    <div>
      <h1 className="mb-5 text-xl font-extrabold text-slate-800 dark:text-white">{title}</h1>
      <Card className="flex flex-col items-center justify-center gap-3 py-20 text-center">
        <span className="flex h-14 w-14 items-center justify-center rounded-xl bg-primary/8 text-primary dark:text-secondary">
          <Icon name={icon} size={26} />
        </span>
        <p className="font-bold text-slate-700 dark:text-slate-200">این بخش هنوز به‌طور کامل پیاده‌سازی نشده</p>
        <p className="max-w-sm text-xs text-slate-400 leading-7">
          مسیر و کنترل دسترسی (RBAC) این صفحه کاملاً فعال است؛ رابط کاربری کامل آن طبق نقشه‌راه پروژه اضافه می‌شود.
        </p>
      </Card>
    </div>
  );
}
