import { useQuery } from '@tanstack/react-query';
import { settingsApi, type LabelMaps } from '@/api/settings';

/**
 * All Persian status/type label maps, fetched once and cached for the session
 * (GET /settings/labels, staleTime Infinity — same pattern as useBranding).
 *
 * New pages should use this instead of copying label maps: e.g. a student
 * status filter reads `labels?.studentStatuses[s.status] ?? s.status`.
 * Individual rows already carry their own serialized *Label fields, so this
 * is for filters, dropdown options and per-key summaries that only have keys.
 *
 * Returns undefined until the query settles (no local text fallback — the
 * backend is the single source of truth for label text).
 */
export function useLookupLabels(): LabelMaps | undefined {
  const { data } = useQuery({
    queryKey: ['settings', 'labels'],
    queryFn: settingsApi.labels,
    staleTime: Infinity,
  });
  return data?.data;
}
