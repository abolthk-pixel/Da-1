import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { classesApi } from '@/api/classes';
import { gradesApi } from '@/api/grades';
import { meApi } from '@/api/me';
import { studentsApi } from '@/api/students';
import { subjectsApi } from '@/api/subjects';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Badge } from '@/components/ui/Badge';
import { useToast } from '@/components/ui/Toast';
import { NumInput } from '@/components/ui/NumInput';
import { TableSkeleton } from '@/components/ui/Skeleton';
import { EmptyState } from '@/components/ui/EmptyState';
import { Icon } from '@/components/icons/Icon';
import { useAppSelector } from '@/store/hooks';
import { scoreError } from '@/constants/academic';
import { useLookupLabels } from '@/hooks/useLabels';

/** «11.80 از 20» — Persian digits with the /20 scale. */
function marksText(marks: number, maxMarks: number) {
  return `${Number(marks).toLocaleString('fa-IR', { minimumFractionDigits: 0, maximumFractionDigits: 2 })} از ${Number(maxMarks).toLocaleString('fa-IR')}`;
}

function letterGrade(pct: number) {
  if (pct >= 90) return { l: 'A', color: 'green' as const };
  if (pct >= 75) return { l: 'B', color: 'blue' as const };
  if (pct >= 60) return { l: 'C', color: 'amber' as const };
  return { l: 'D', color: 'red' as const };
}

/** Read-only transcript — rendered for student/parent roles. No inputs,
 * no save button: a student account structurally cannot reach an
 * editable grade form, regardless of what the backend would also reject. */
function MyTranscript() {
  const { data, isLoading } = useQuery({ queryKey: ['me', 'grades'], queryFn: meApi.grades });
  const grades = data?.data ?? [];

  return (
    <Card className="overflow-hidden">
      {isLoading ? (
        <TableSkeleton cols={4} />
      ) : grades.length === 0 ? (
        <EmptyState icon={<Icon name="grades" size={32} />} title="هنوز نمره‌ای ثبت نشده" />
      ) : (
        <table className="w-full text-right">
          <thead>
            <tr>
              {['درس', 'نوع ارزیابی', 'نمره', 'مبنای ارزیابی', 'وضعیت'].map((h) => (
                <th key={h} scope="col" className="border-b border-slate-200 dark:border-white/10 px-4 py-3 text-[11px] font-bold text-slate-400">{h}</th>
              ))}
            </tr>
          </thead>
          <tbody>
            {grades.map((g: any) => {
              const pct = (g.marks / g.maxMarks) * 100;
              const lg = letterGrade(pct);
              return (
                <tr key={g.id} className="border-b border-slate-100 dark:border-white/5 last:border-none">
                  <td className="px-4 py-2.5 text-sm">{g.Subject?.subjectName ?? '—'}</td>
                  <td className="px-4 py-2.5 text-xs text-slate-400">{g.assessmentTypeLabel ?? g.assessmentType}</td>
                  <td className="px-4 py-2.5 num text-sm font-bold">{marksText(g.marks, g.maxMarks)}</td>
                  <td className="px-4 py-2.5 text-xs text-slate-400">{g.basis || '—'}</td>
                  <td className="px-4 py-2.5"><Badge color={lg.color}>{lg.l}</Badge></td>
                </tr>
              );
            })}
          </tbody>
        </table>
      )}
    </Card>
  );
}

/** Editable bulk-entry grid — rendered ONLY for admin/teacher. */
function GradeEntry() {
  const toast = useToast();
  const qc = useQueryClient();
  const [classId, setClassId] = useState<number | ''>('');
  const [subjectId, setSubjectId] = useState<number | ''>('');
  const [assessmentType, setAssessmentType] = useState<string>('midterm');
  // '' = auto: follow the assessment-type default. The backend derives the
  // same default when no basis is sent, so an explicit pick is only needed
  // to override it (or «سایر» for a fully custom reason).
  const [basis, setBasis] = useState<string>('');
  const [customBasis, setCustomBasis] = useState('');
  const [marksDraft, setMarksDraft] = useState<Record<number, string>>({});

  const labels = useLookupLabels();
  const typeLabel = labels?.assessmentTypes[assessmentType];
  const typeDefaultBasis = labels?.assessmentBasis[assessmentType] ?? '';
  const shownBasis = basis || typeDefaultBasis || '';

  const classesQuery = useQuery({ queryKey: ['classes'], queryFn: classesApi.list });
  // Subjects come from the live API — a hardcoded id list silently wrote
  // grades under the wrong subjects once the seed data was edited.
  const subjectsQuery = useQuery({ queryKey: ['subjects'], queryFn: subjectsApi.list });
  const studentsQuery = useQuery({
    queryKey: ['classStudents', classId],
    queryFn: () => classesApi.students(Number(classId)),
    enabled: !!classId, // only fetch once a class is actually selected
  });

  const bulkMutation = useMutation({
    mutationFn: gradesApi.bulkEntry,
    onSuccess: () => {
      toast.show('نمرات با موفقیت ذخیره شد');
      qc.invalidateQueries({ queryKey: ['grades'] });
    },
    onError: (err: any) => toast.show(err?.response?.data?.message || 'خطا در ذخیره نمرات', 'error'),
  });

  function submit() {
    if (!classId) return toast.show('ابتدا یک کلاس انتخاب کنید', 'error');
    if (!subjectId) return toast.show('ابتدا یک درس انتخاب کنید', 'error');
    const entries = Object.entries(marksDraft)
      .filter(([, v]) => v !== '')
      .map(([studentId, v]) => ({ studentId: Number(studentId), marks: Number(v), maxMarks: 20 }));
    if (!entries.length) return toast.show('هیچ نمره‌ای وارد نشده', 'error');
    // Client-side guard for the 0..20 scale — the backend enforces it too.
    for (const e of entries) {
      const err = scoreError(e.marks);
      if (err) return toast.show(err, 'error');
    }
    const finalBasis = shownBasis === 'سایر' ? customBasis.trim() || 'سایر' : shownBasis;
    bulkMutation.mutate({
      classId: Number(classId),
      subjectId,
      assessmentType,
      // The backend reads basis PER ENTRY (a top-level basis is ignored), so
      // attach it to each row — omit only in the auto case where the backend
      // stores its own default for this assessment type.
      entries: entries.map((e) => (finalBasis ? { ...e, basis: finalBasis } : e)),
    });
  }

  return (
    <>
      <Card className="p-5 mb-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <label className="block text-xs font-bold text-slate-500">
          کلاس
          <select className="input mt-1.5" value={classId} onChange={(e) => setClassId(e.target.value ? Number(e.target.value) : '')}>
            <option value="">انتخاب کنید</option>
            {classesQuery.data?.data.map((c) => <option key={c.id} value={c.id}>{c.className}</option>)}
          </select>
        </label>
        <label className="block text-xs font-bold text-slate-500">
          درس
          <select className="input mt-1.5" value={subjectId} onChange={(e) => setSubjectId(e.target.value ? Number(e.target.value) : '')}>
            <option value="">انتخاب کنید</option>
            {subjectsQuery.data?.data.map((s) => <option key={s.id} value={s.id}>{s.subjectName}</option>)}
          </select>
        </label>
        <label className="block text-xs font-bold text-slate-500">
          نوع ارزیابی
          <select className="input mt-1.5" value={assessmentType} onChange={(e) => { setAssessmentType(e.target.value); setBasis(''); }}>
            {Object.entries(labels?.assessmentTypes ?? {}).map(([v, l]) => <option key={v} value={v}>{l}</option>)}
          </select>
        </label>
        <label className="block text-xs font-bold text-slate-500">
          مبنای ارزیابی
          <select className="input mt-1.5" value={shownBasis} onChange={(e) => setBasis(e.target.value)}>
            {!shownBasis && <option value="" disabled>{labels ? 'پیش‌فرض بر اساس نوع' : 'در حال بارگذاری…'}</option>}
            {(labels?.gradeBasis ?? []).map((b) => <option key={b} value={b}>{b}</option>)}
          </select>
        </label>
        {shownBasis === 'سایر' && (
          <label className="block text-xs font-bold text-slate-500 sm:col-span-2 lg:col-span-4">
            مبنای دلخواه
            <input className="input mt-1.5" maxLength={120} value={customBasis} onChange={(e) => setCustomBasis(e.target.value)} placeholder="دلیل ثبت نمره را بنویسید" />
          </label>
        )}
      </Card>

      <Card className="overflow-hidden">
        {studentsQuery.isLoading ? (
          <TableSkeleton />
        ) : (
          <table className="w-full text-right">
            <thead>
              <tr>
                <th scope="col" className="border-b border-slate-200 dark:border-white/10 px-4 py-3 text-[11px] font-bold text-slate-400">دانش‌آموز</th>
                <th scope="col" className="border-b border-slate-200 dark:border-white/10 px-4 py-3 text-[11px] font-bold text-slate-400">نمره (از ۲۰){typeLabel ? ` — ${typeLabel}` : ''}</th>
              </tr>
            </thead>
            <tbody>
              {(studentsQuery.data?.data ?? []).map((s) => (
                <tr key={s.id} className="border-b border-slate-100 dark:border-white/5 last:border-none">
                  <td className="px-4 py-2.5 text-sm">{s.User?.firstName} {s.User?.lastName}</td>
                  <td className="px-4 py-2.5">
                    <NumInput
                      min={0} max={20} step={0.5}
                      value={marksDraft[s.id] ?? ''}
                      onChange={(e) => setMarksDraft((d) => ({ ...d, [s.id]: e.target.value }))}
                      aria-label={`نمره ${s.User?.firstName} ${s.User?.lastName}`}
                      className="num w-20 rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 px-2.5 py-1.5 text-sm outline-none focus:border-secondary"
                    />
                  </td>
                </tr>
              ))}
              {!studentsQuery.data?.data.length && (
                <tr><td colSpan={2} className="p-10 text-center text-sm text-slate-400">ابتدا یک کلاس انتخاب کنید</td></tr>
              )}
            </tbody>
          </table>
        )}
        <div className="flex justify-end border-t border-slate-200 dark:border-white/10 p-4">
          <Button onClick={submit} loading={bulkMutation.isPending}>ذخیره نمرات</Button>
        </div>
      </Card>
    </>
  );
}

/** Parent view: pick which child, see that child's read-only transcript.
 * `studentsApi.grades(childId)` is safe here — the backend independently
 * re-verifies the child actually belongs to this parent (scopeForRequester
 * in studentController), so a parent still cannot fetch another family's
 * data even by guessing/tampering with a child id in devtools. */
function ParentGrades() {
  const [childId, setChildId] = useState<number | ''>('');
  const childrenQuery = useQuery({ queryKey: ['me', 'children'], queryFn: meApi.children });
  const gradesQuery = useQuery({
    queryKey: ['studentGrades', childId],
    queryFn: () => studentsApi.grades(Number(childId)),
    enabled: !!childId, // only fetch once a child is actually selected
  });
  const grades = (gradesQuery.data as any)?.data ?? [];

  return (
    <>
      <Card className="p-5 mb-4">
        <label className="block text-xs font-bold text-slate-500">
          فرزند
          <select className="input mt-1.5" value={childId} onChange={(e) => setChildId(e.target.value ? Number(e.target.value) : '')}>
            <option value="">انتخاب کنید</option>
            {childrenQuery.data?.data.map((c) => <option key={c.id} value={c.id}>{c.User?.firstName} {c.User?.lastName} — {c.Class?.className}</option>)}
          </select>
        </label>
      </Card>
      <Card className="overflow-hidden">
        {!childId ? (
          <EmptyState icon={<Icon name="users" size={32} />} title="ابتدا فرزند خود را انتخاب کنید" />
        ) : grades.length === 0 ? (
          <EmptyState icon={<Icon name="grades" size={32} />} title="هنوز نمره‌ای ثبت نشده" />
        ) : (
          <table className="w-full text-right">
            <thead><tr>{['درس', 'نوع ارزیابی', 'نمره', 'مبنای ارزیابی'].map((h) => <th key={h} scope="col" className="border-b border-slate-200 dark:border-white/10 px-4 py-3 text-[11px] font-bold text-slate-400">{h}</th>)}</tr></thead>
            <tbody>
              {grades.map((g: any) => (
                <tr key={g.id} className="border-b border-slate-100 dark:border-white/5 last:border-none">
                  <td className="px-4 py-2.5 text-sm">{g.Subject?.subjectName ?? '—'}</td>
                  <td className="px-4 py-2.5 text-xs text-slate-400">{g.assessmentTypeLabel ?? g.assessmentType}</td>
                  <td className="px-4 py-2.5 num text-sm font-bold">{marksText(g.marks, g.maxMarks)}</td>
                  <td className="px-4 py-2.5 text-xs text-slate-400">{g.basis || '—'}</td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </Card>
    </>
  );
}

export default function Grades() {
  const role = useAppSelector((s) => s.auth.user?.role);
  const canEdit = role === 'admin' || role === 'teacher';

  return (
    <div>
      <div className="mb-5">
        <h1 className="text-xl font-extrabold text-slate-800 dark:text-white">{canEdit ? 'ثبت و مشاهده نمرات' : role === 'parent' ? 'نمرات فرزندم' : 'کارنامه‌ی من'}</h1>
        <p className="mt-1 text-sm text-slate-400">
          {canEdit ? 'ورود نمره به‌صورت گروهی برای هر کلاس و درس' : 'مشاهده‌ی نمرات ثبت‌شده — فقط قابل مشاهده است'}
        </p>
      </div>
      {canEdit ? <GradeEntry /> : role === 'parent' ? <ParentGrades /> : <MyTranscript />}
    </div>
  );
}
