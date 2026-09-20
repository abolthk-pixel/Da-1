// Exam-status color coding shared by the exams list page and the calendar.
// The Persian labels themselves come from the backend (`exam.statusLabel`);
// colors are purely a client-side UI concern, so they live here once and are
// reused everywhere an exam status is shown.
//
// `EXAM_STATUS_BG` is the solid pill/chip color: unfinished states
// (draft/graded) get unmistakable hues while finalized turns green.
// `EXAM_STATUS_BADGE` maps the same states onto the pastel <Badge> palette
// used where a component <Badge> fits (agenda cards, detail modal).
//
// Both maps are keyed by the type-level `Exam['status']` union (mirroring the
// backend examStatuses labelGroup), so an exhaustive `Record` fails the build
// with a missing-property error whenever a new exam status appears.
import type { Exam } from '@/types';

export const EXAM_STATUS_BG: Record<Exam['status'], string> = {
  draft: '#64748B',
  published: '#EF4444',
  in_progress: '#D97706',
  graded: '#D97706',
  finalized: '#10B981',
};

export const EXAM_STATUS_BADGE: Record<Exam['status'], 'gray' | 'blue' | 'green' | 'amber'> = {
  draft: 'gray',
  published: 'blue',
  in_progress: 'amber',
  graded: 'amber',
  finalized: 'green',
};
