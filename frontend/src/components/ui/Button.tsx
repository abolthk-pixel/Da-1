import { forwardRef, type ButtonHTMLAttributes } from 'react';
import clsx from 'clsx';

interface ButtonProps extends ButtonHTMLAttributes<HTMLButtonElement> {
  variant?: 'primary' | 'secondary' | 'danger' | 'ghost' | 'accent';
  size?: 'sm' | 'md';
  loading?: boolean;
}

/** Single source of truth for button styling. Enterprise palette: solid
 * navy for primary actions (no gradients — gradients read as "playful
 * consumer app", flat solid fills read as "enterprise tool"). */
export const Button = forwardRef<HTMLButtonElement, ButtonProps>(
  ({ variant = 'primary', size = 'md', loading, disabled, className, children, ...rest }, ref) => {
    const base = 'inline-flex items-center justify-center gap-2 rounded-lg font-bold transition-all duration-150 disabled:opacity-50 disabled:cursor-not-allowed focus-visible:ring-2 focus-visible:ring-secondary focus-visible:ring-offset-2 dark:focus-visible:ring-offset-slate-900';
    const variants = {
      primary: 'bg-primary text-white shadow-e2 hover:bg-primary-light active:bg-primary-dark',
      secondary: 'bg-white dark:bg-white/5 text-slate-700 dark:text-slate-100 border border-slate-200 dark:border-white/10 hover:border-secondary hover:text-secondary',
      accent: 'bg-accent text-white shadow-e2 hover:bg-accent-light',
      danger: 'bg-red-50 dark:bg-red-500/10 text-red-600 dark:text-red-400 hover:bg-red-100 dark:hover:bg-red-500/20',
      ghost: 'bg-transparent text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/5',
    };
    const sizes = { sm: 'px-3 py-2 text-xs', md: 'px-4 py-2.5 text-sm' };

    return (
      <button
        ref={ref}
        className={clsx(base, variants[variant], sizes[size], className)}
        disabled={disabled || loading}
        aria-busy={loading || undefined}
        {...rest}
      >
        {loading && (
          <span className="h-4 w-4 animate-spin rounded-full border-2 border-current border-t-transparent" aria-hidden="true" />
        )}
        {children}
      </button>
    );
  }
);
Button.displayName = 'Button';
