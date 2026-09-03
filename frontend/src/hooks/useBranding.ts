import { useQuery } from '@tanstack/react-query';
import { settingsApi, type SchoolBranding } from '@/api/settings';

/**
 * School branding + money formatting, fetched once and cached globally
 * (staleTime Infinity). Every role can read it (see GET /settings/public),
 * so the sidebar name/logo and the currency symbol on finance/report
 * pages come from ONE real database row — never duplicated constants.
 */
const DEFAULT_BRANDING: SchoolBranding = {
  schoolName: 'دبیرستان فرزانگان',
  logoUrl: '',
  contactEmail: '',
  contactPhone: '',
  address: '',
  currentAcademicYear: new Date().getFullYear(),
  currency: 'تومان',
  currencySymbol: 'تومان',
  gradingMax: 20,
  passingScore: 50,
  defaultTheme: 'light',
};

export function useBranding(): SchoolBranding {
  const { data } = useQuery({
    queryKey: ['settings', 'public'],
    queryFn: settingsApi.public,
    staleTime: Infinity,
  });
  return data?.data ?? DEFAULT_BRANDING;
}

/** Format a money value with the school's currency symbol (Persian digits). */
export function useMoney() {
  const { currencySymbol } = useBranding();
  return (v: number | null | undefined) => (v == null ? '—' : `${Math.round(v).toLocaleString('fa-IR')} ${currencySymbol}`);
}
