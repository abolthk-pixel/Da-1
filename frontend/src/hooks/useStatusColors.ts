// Status → <Badge> color lookup, one hook per page, keyed exactly like the
// backend labelGroups so it pairs 1:1 with `useLookupLabels()`:
//
//   const labels = useLookupLabels();    // labels.studentStatuses.active  → 'فعال'
//   const statuses = useStatusColors();  // statuses.studentStatuses.active → 'green'
//
// The maps are module-level constants (stable reference), so calling this
// hook never triggers re-renders on its own.
import { statusColors, type StatusColorGroups } from '@/constants/statusColors';

export function useStatusColors(): StatusColorGroups {
  return statusColors;
}
