import type { Role } from '@/types';

/**
 * Mirrors backend/src/utils/constants.js PERMISSIONS so the UI can hide/
 * disable actions a role can't perform (defense in depth — the backend
 * is still the real authority; this just avoids showing dead-end buttons).
 */
export const PERMISSIONS: Record<string, Partial<Record<'create' | 'read' | 'update' | 'delete', Role[]>>> = {
  students: { create: ['admin'], read: ['admin', 'teacher', 'student', 'parent'], update: ['admin'], delete: ['admin'] },
  teachers: { create: ['admin'], read: ['admin', 'teacher'], update: ['admin'], delete: ['admin'] },
  classes: { create: ['admin'], read: ['admin', 'teacher', 'student', 'parent'], update: ['admin'], delete: ['admin'] },
  subjects: { create: ['admin'], read: ['admin', 'teacher', 'student', 'parent'], update: ['admin'], delete: ['admin'] },
  grades: { create: ['admin', 'teacher'], read: ['admin', 'teacher', 'student', 'parent'], update: ['admin', 'teacher'], delete: ['admin'] },
  attendance: { create: ['admin', 'teacher'], read: ['admin', 'teacher', 'student', 'parent'], update: ['admin', 'teacher'], delete: ['admin'] },
  assignments: { create: ['admin', 'teacher'], read: ['admin', 'teacher', 'student', 'parent'], update: ['admin', 'teacher'], delete: ['admin', 'teacher'] },
  announcements: { create: ['admin', 'teacher'], read: ['admin', 'teacher', 'student', 'parent'], update: ['admin'], delete: ['admin'] },
  reports: { read: ['admin', 'teacher'] },
  settings: { read: ['admin'], update: ['admin'] },
  exams: { create: ['admin', 'teacher'], read: ['admin', 'teacher', 'student', 'parent'], update: ['admin', 'teacher'], delete: ['admin'] },
  finance: { create: ['admin'], read: ['admin', 'parent'], update: ['admin'], delete: ['admin'] },
  articles: { create: ['admin', 'teacher'], read: ['admin', 'teacher', 'student', 'parent'], update: ['admin', 'teacher'], delete: ['admin'] },
  gallery: { create: ['admin', 'teacher'], read: ['admin', 'teacher', 'student', 'parent'], update: ['admin', 'teacher'], delete: ['admin'] },
  calendar: { create: ['admin', 'teacher'], read: ['admin', 'teacher', 'student', 'parent'], update: ['admin', 'teacher'], delete: ['admin'] },
  files: { create: ['admin', 'teacher'], read: ['admin', 'teacher', 'parent', 'student'], update: ['admin', 'teacher'], delete: ['admin'] },
  achievements: { create: ['admin', 'teacher'], read: ['admin', 'teacher', 'student', 'parent'], update: ['admin', 'teacher'], delete: ['admin'] },
  library: { create: ['admin'], read: ['admin', 'teacher', 'student', 'parent'], update: ['admin'], delete: ['admin'] },
  transport: { create: ['admin'], read: ['admin', 'teacher', 'student', 'parent'], update: ['admin'], delete: ['admin'] },
  appointments: { create: ['admin', 'teacher', 'parent'], read: ['admin', 'teacher', 'parent'], update: ['admin', 'teacher'], delete: ['admin'] },
};

export function can(resource: keyof typeof PERMISSIONS, action: 'create' | 'read' | 'update' | 'delete', role?: Role | null): boolean {
  if (!role) return false;
  const allowed = PERMISSIONS[resource]?.[action];
  return !!allowed && allowed.includes(role);
}

/** Which top-level nav items each role may see. Drives BOTH the sidebar and route guards. */
export const NAV_ACCESS: Record<string, Role[]> = {
  dashboard: ['admin', 'teacher', 'student', 'parent'],
  students: ['admin', 'teacher'],
  teachers: ['admin'],
  classes: ['admin', 'teacher', 'student', 'parent'],
  subjects: ['admin', 'teacher', 'student', 'parent'],
  grades: ['admin', 'teacher', 'student', 'parent'],
  attendance: ['admin', 'teacher', 'student', 'parent'],
  assignments: ['admin', 'teacher', 'student', 'parent'],
  exams: ['admin', 'teacher', 'student', 'parent'],
  communications: ['admin', 'teacher', 'student', 'parent'],
  announcements: ['admin', 'teacher', 'student', 'parent'],
  notifications: ['admin', 'teacher', 'student', 'parent'],
  achievements: ['admin', 'teacher', 'student', 'parent'],
  parents: ['admin', 'teacher', 'parent'],
  articles: ['admin', 'teacher', 'student', 'parent'],
  gallery: ['admin', 'teacher', 'student', 'parent'],
  calendar: ['admin', 'teacher', 'student', 'parent'],
  finance: ['admin', 'parent'],
  library: ['admin', 'teacher', 'student', 'parent'],
  transport: ['admin', 'teacher', 'student', 'parent'],
  files: ['admin', 'teacher'],
  reports: ['admin', 'teacher'],
  settings: ['admin'],
  chess: ['admin', 'teacher', 'student', 'parent'],
};

export const ROLE_LABEL: Record<Role, string> = {
  admin: 'مدیر ارشد',
  teacher: 'معلم',
  student: 'دانش‌آموز',
  parent: 'والدین',
};
