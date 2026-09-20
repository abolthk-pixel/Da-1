// Badge colors per entity status — UI concerns, so they stay client-side
// while the Persian labels come from the backend lookup maps consumed via
// `useLookupLabels` (e.g. articleStatuses, invoiceStatuses). Grouping them
// here means every page renders one shared constant instead of copying a
// local Record and risking drift.
//
// Each map is keyed by the *type-level* status union of its entity (from
// `@/types`), which mirrors the keys of the matching backend labelGroup. An
// exhaustive `Record` means a status added to the union but not given a color
// here fails the build with a missing-property error — a new backend status
// can't slip through silently.
//
// The exports are named after their labelGroup counterpart (e.g.
// `studentStatuses` ↔ labelGroups.studentStatuses), and the aggregated
// `statusColors` object — consumed via `useStatusColors()` — mirrors
// `useLookupLabels()`' group shape so a page asks one hook for labels and
// one for colors with matching key spaces.
import type { Achievement, Appointment, Article, AttendanceRecord, Invoice, Student } from '@/types';

export type BadgeColor = 'gray' | 'blue' | 'green' | 'amber' | 'red' | 'navy';

export const articleStatuses: Record<Article['status'], BadgeColor> = {
  draft: 'gray',
  published: 'green',
  scheduled: 'amber',
  archived: 'gray',
};

// Shared by the Finance page and the parent-facing invoice ledger.
export const invoiceStatuses: Record<Invoice['status'], BadgeColor> = {
  draft: 'gray',
  issued: 'blue',
  partial: 'amber',
  paid: 'green',
  overdue: 'red',
  cancelled: 'gray',
};

export const appointmentStatuses: Record<Appointment['status'], BadgeColor> = {
  requested: 'amber',
  confirmed: 'green',
  cancelled: 'red',
  completed: 'gray',
};

export const studentStatuses: Record<Student['status'], BadgeColor> = {
  active: 'green',
  inactive: 'red',
  graduated: 'amber',
};

// Attendance statuses shown in the student profile modal and the
// attendance page's read-only history.
export const attendanceStatuses: Record<AttendanceRecord['status'], BadgeColor> = {
  present: 'green',
  absent: 'red',
  leave: 'amber',
};

export const achievementLevels: Record<Achievement['level'], BadgeColor> = {
  school: 'gray',
  district: 'blue',
  province: 'amber',
  national: 'green',
  international: 'red',
};

// Submission rows are untyped (`any`) in the assignments UI — mirror the
// backend submissionStatuses keys here so the map stays exhaustive.
export type SubmissionStatus = 'submitted' | 'late' | 'not_submitted';

export const submissionStatuses: Record<SubmissionStatus, BadgeColor> = {
  submitted: 'green',
  late: 'amber',
  not_submitted: 'gray',
};

/** Grouped under the same keys as the backend labelGroups. */
export const statusColors = {
  articleStatuses,
  invoiceStatuses,
  appointmentStatuses,
  studentStatuses,
  attendanceStatuses,
  achievementLevels,
  submissionStatuses,
};

export type StatusGroup = keyof typeof statusColors;
export type StatusColorGroups = typeof statusColors;
