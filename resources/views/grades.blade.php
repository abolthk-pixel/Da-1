@extends('layouts.app')

@section('title', 'نمرات | مدرسان')

@php
    $canEdit = in_array($role, ['admin', 'teacher']);
    $assessments = [
        'quiz' => 'کوئیز',
        'midterm' => 'میان‌ترم',
        'final' => 'پایان‌ترم',
        'assignment' => 'تکلیف',
        'project' => 'پروژه',
    ];
    $basises = ['امتحان میان‌ترم', 'امتحان پایان‌ترم', 'تکلیف', 'فعالیت کلاسی', 'پروژه', 'آزمون کلاسی', 'مشارکت', 'حضور و فعالیت', 'ارزیابی عملی', 'سایر'];
    $basisiByAssessment = ['midterm' => 'امتحان میان‌ترم', 'final' => 'امتحان پایان‌ترم', 'assignment' => 'تکلیف', 'quiz' => 'آزمون کلاسی', 'project' => 'پروژه'];
    $letterColor = function ($pct) {
        if ($pct >= 90) return 'bg-emerald-100 text-emerald-700';
        if ($pct >= 75) return 'bg-blue-100 text-blue-700';
        if ($pct >= 60) return 'bg-amber-100 text-amber-700';
        return 'bg-red-100 text-red-700';
    };
    $letter = function ($pct) {
        if ($pct >= 90) return 'A';
        if ($pct >= 75) return 'B';
        if ($pct >= 60) return 'C';
        return 'D';
    };
@endphp

@section('content')
    <div class="animate-fade-in space-y-4">
        <div class="mb-5">
            <h1 class="text-xl font-extrabold text-primary">
                {{ $canEdit ? 'ثبت و مشاهده نمرات' : ($role === 'parent' ? 'نمرات فرزندم' : 'کارنامه‌ی من') }}
            </h1>
            <p class="mt-1 text-sm text-slate-400">
                {{ $canEdit ? 'ورود نمره به‌صورت گروهی برای هر کلاس و درس' : 'مشاهده‌ی نمرات ثبت‌شده — فقط قابل مشاهده است' }}
            </p>
        </div>

        @if ($canEdit)
            {{-- ============ Admin/Teacher: bulk entry ============ --}}
            <div class="card p-5">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <label class="block text-xs font-bold text-slate-500">کلاس
                        <select id="g-class" class="input mt-1.5">
                            <option value="">انتخاب کنید</option>
                            @foreach ($classes as $c)
                                <option value="{{ $c->id }}">{{ $c->class_name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block text-xs font-bold text-slate-500">درس
                        <select id="g-subject" class="input mt-1.5">
                            <option value="">انتخاب کنید</option>
                            @foreach ($subjects as $s)
                                <option value="{{ $s->id }}">{{ $s->subject_name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block text-xs font-bold text-slate-500">نوع ارزیابی
                        <select id="g-assessment" class="input mt-1.5">
                            @foreach ($assessments as $v => $l)
                                <option value="{{ $v }}" {{ $v === 'midterm' ? 'selected' : '' }}>{{ $l }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block text-xs font-bold text-slate-500">مبنای ارزیابی
                        <select id="g-basis" class="input mt-1.5">
                            @foreach ($basises as $b)
                                <option value="{{ $b }}" {{ $b === 'امتحان میان‌ترم' ? 'selected' : '' }}>{{ $b }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label id="g-custom-wrap" class="hidden text-xs font-bold text-slate-500 sm:col-span-2 lg:col-span-4">مبنای دلخواه
                        <input id="g-custom" class="input mt-1.5" maxlength="120" placeholder="دلیل ثبت نمره را بنویسید" />
                    </label>
                </div>
            </div>

            <div class="card overflow-hidden">
                <div class="scroll-thin overflow-x-auto">
                    <table class="w-full min-w-[480px] text-right text-sm">
                        <thead>
                            <tr class="border-b border-slate-200/70 bg-surface-light text-right text-xs font-bold text-slate-400">
                                <th class="px-4 py-3">دانش‌آموز</th>
                                <th class="px-4 py-3">نمره (از ۲۰) — <span id="g-assess-label">میان‌ترم</span></th>
                            </tr>
                        </thead>
                        <tbody id="g-rows" class="divide-y divide-slate-100">
                            <tr>
                                <td colspan="2" class="px-4 py-12 text-center text-sm text-slate-400">ابتدا یک کلاس انتخاب کنید</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="flex justify-end border-t border-slate-200/70 p-4">
                    <button id="g-save" class="btn-primary">ذخیره نمرات</button>
                </div>
            </div>
        @elseif ($role === 'parent')
            {{-- ============ Parent: pick child ============ --}}
            <div class="card p-5">
                <label class="block text-xs font-bold text-slate-500">فرزند
                    <select id="p-child" class="input mt-1.5">
                        <option value="">انتخاب کنید</option>
                        @foreach ($children as $ch)
                            <option value="{{ $ch->id }}">{{ ($ch->user->first_name ?? '').' '.($ch->user->last_name ?? '') }} — {{ $ch->klass->class_name ?? '' }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <div class="card overflow-hidden">
                <div class="scroll-thin overflow-x-auto">
                    <table class="w-full min-w-[560px] text-right text-sm">
                        <thead>
                            <tr class="border-b border-slate-200/70 bg-surface-light text-right text-xs font-bold text-slate-400">
                                <th class="px-4 py-3">درس</th>
                                <th class="px-4 py-3">نوع ارزیابی</th>
                                <th class="px-4 py-3">نمره</th>
                                <th class="px-4 py-3">مبنای ارزیابی</th>
                            </tr>
                        </thead>
                        <tbody id="p-rows" class="divide-y divide-slate-100">
                            <tr>
                                <td colspan="4" class="px-4 py-12 text-center text-sm text-slate-400">ابتدا فرزند خود را انتخاب کنید</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        @else
            {{-- ============ Student: my transcript ============ --}}
            <div class="card overflow-hidden">
                <div class="scroll-thin overflow-x-auto">
                    <table class="w-full min-w-[640px] text-right text-sm">
                        <thead>
                            <tr class="border-b border-slate-200/70 bg-surface-light text-right text-xs font-bold text-slate-400">
                                <th class="px-4 py-3">درس</th>
                                <th class="px-4 py-3">نوع ارزیابی</th>
                                <th class="px-4 py-3">نمره</th>
                                <th class="px-4 py-3">مبنای ارزیابی</th>
                                <th class="px-4 py-3">وضعیت</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($grades as $g)
                                @php $pct = $g->max_marks ? ($g->marks / $g->max_marks) * 100 : 0; @endphp
                                <tr>
                                    <td class="px-4 py-3 font-bold text-primary">{{ $g->subject->subject_name ?? '—' }}</td>
                                    <td class="px-4 py-3 text-xs text-slate-400">{{ $assessments[$g->assessment_type] ?? $g->assessment_type }}</td>
                                    <td class="num px-4 py-3 text-sm font-bold">{{ number_format($g->marks, 0, '.', '').' از '.number_format($g->max_marks, 0, '.', '') }}</td>
                                    <td class="px-4 py-3 text-xs text-slate-400">{{ $g->basis ?? '—' }}</td>
                                    <td class="px-4 py-3">
                                        <span class="rounded-full px-2.5 py-1 text-[11px] font-bold {{ $letterColor($pct) }}">{{ $letter($pct) }}</span>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-4 py-12 text-center text-sm text-slate-400">هنوز نمره‌ای ثبت نشده</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
@endsection

@push('scripts')
<script>
(function () {
    const token = document.querySelector('meta[name="web-token"]');
    if (!token) return;
    const api = (path, opts = {}) => {
        opts.headers = Object.assign({ Authorization: 'Bearer ' + token.content }, opts.headers || {});
        if (opts.body && !(opts.body instanceof FormData)) {
            opts.headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(opts.body);
        }
        return fetch('/api' + path, opts).then(async r => {
            const j = await r.json().catch(() => ({}));
            if (!r.ok) throw new Error(j.message || 'خطا');
            return j;
        });
    };
    const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const fa = n => n == null || n === '' ? '' : Number(n).toLocaleString('fa-IR');
    const faNum = n => String(n).replace(/\d/g, d => '۰۱۲۳۴۵۶۷۸۹'[d]);
    const role = @json($role);

    /* ---------- Admin/Teacher: bulk grade entry ---------- */
    const rowsEl = document.getElementById('g-rows');
    if (rowsEl) {
        const classEl = document.getElementById('g-class');
        const subjectEl = document.getElementById('g-subject');
        const assessEl = document.getElementById('g-assessment');
        const basisEl = document.getElementById('g-basis');
        const customEl = document.getElementById('g-custom');
        const customWrap = document.getElementById('g-custom-wrap');
        const assessLabel = document.getElementById('g-assess-label');
        const saveBtn = document.getElementById('g-save');
        const basisByAssessment = @json($basisiByAssessment);
        let draft = {};

        assessEl.addEventListener('change', () => {
            assessLabel.textContent = assessEl.options[assessEl.selectedIndex].text;
            basisEl.value = basisByAssessment[assessEl.value] || basisEl.value;
            if (basisEl.value === 'سایر') { customWrap.classList.remove('hidden'); } else { customWrap.classList.add('hidden'); }
        });
        basisEl.addEventListener('change', () => {
            if (basisEl.value === 'سایر') customWrap.classList.remove('hidden');
            else customWrap.classList.add('hidden');
        });

        async function loadStudents() {
            const classId = classEl.value;
            rowsEl.innerHTML = '<tr><td colspan="2" class="px-4 py-8 text-center text-sm text-slate-400">در حال بارگذاری…</td></tr>';
            if (!classId) {
                rowsEl.innerHTML = '<tr><td colspan="2" class="px-4 py-12 text-center text-sm text-slate-400">ابتدا یک کلاس انتخاب کنید</td></tr>';
                return;
            }
            try {
                const res = await api('/classes/' + classId + '/students');
                const students = res.data || [];
                draft = {};
                if (!students.length) {
                    rowsEl.innerHTML = '<tr><td colspan="2" class="px-4 py-12 text-center text-sm text-slate-400">دانش‌آموزی در این کلاس نیست</td></tr>';
                    return;
                }
                rowsEl.innerHTML = students.map(s => `
                    <tr>
                        <td class="px-4 py-2.5 font-bold text-primary">${esc((s.User?.firstName ?? '') + ' ' + (s.User?.lastName ?? ''))}</td>
                        <td class="px-4 py-2.5">
                            <input data-sid="${s.id}" type="number" min="0" max="20" step="0.5"
                                class="num w-20 rounded-xl border border-slate-200 bg-white/80 px-2.5 py-1.5 text-sm outline-none transition-colors focus:border-primary"
                                placeholder="نمره" />
                        </td>
                    </tr>`).join('');
                rowsEl.querySelectorAll('input[data-sid]').forEach(inp => {
                    inp.addEventListener('input', () => { draft[inp.dataset.sid] = inp.value; });
                });
            } catch (e) {
                rowsEl.innerHTML = '<tr><td colspan="2" class="px-4 py-8 text-center text-sm text-red-500">' + esc(e.message) + '</td></tr>';
            }
        }
        classEl.addEventListener('change', loadStudents);

        saveBtn.addEventListener('click', async () => {
            const classId = classEl.value, subjectId = subjectEl.value;
            if (!classId) return alert('ابتدا یک کلاس انتخاب کنید');
            if (!subjectId) return alert('ابتدا یک درس انتخاب کنید');
            const entries = Object.entries(draft)
                .filter(([, v]) => v !== '')
                .map(([studentId, marks]) => ({ studentId: Number(studentId), marks: Number(marks), maxMarks: 20 }));
            if (!entries.length) return alert('هیچ نمره‌ای وارد نشده');
            for (const e of entries) {
                if (e.marks < 0 || e.marks > 20) return alert('نمره باید بین ۰ و ۲۰ باشد.');
            }
            const finalBasis = basisEl.value === 'سایر' ? (customEl.value.trim() || 'سایر') : basisEl.value;
            saveBtn.disabled = true;
            saveBtn.textContent = 'در حال ذخیره…';
            try {
                await api('/grades/bulk', {
                    method: 'POST',
                    body: { classId: Number(classId), subjectId: Number(subjectId), assessmentType: assessEl.value, basis: finalBasis, entries },
                });
                alert('نمرات با موفقیت ذخیره شد');
                await loadStudents();
            } catch (e) {
                alert(e.message || 'خطا در ذخیره نمرات');
            } finally {
                saveBtn.disabled = false;
                saveBtn.textContent = 'ذخیره نمرات';
            }
        });
    }

    /* ---------- Parent: child transcript ---------- */
    const pChild = document.getElementById('p-child');
    if (pChild) {
        const pRows = document.getElementById('p-rows');
        pChild.addEventListener('change', async () => {
            const childId = pChild.value;
            pRows.innerHTML = '<tr><td colspan="4" class="px-4 py-8 text-center text-sm text-slate-400">در حال بارگذاری…</td></tr>';
            if (!childId) {
                pRows.innerHTML = '<tr><td colspan="4" class="px-4 py-12 text-center text-sm text-slate-400">ابتدا فرزند خود را انتخاب کنید</td></tr>';
                return;
            }
            try {
                const res = await api('/students/' + childId + '/grades');
                const grades = (res.data && res.data.grades) || res.data || [];
                if (!grades.length) {
                    pRows.innerHTML = '<tr><td colspan="4" class="px-4 py-12 text-center text-sm text-slate-400">هنوز نمره‌ای ثبت نشده</td></tr>';
                    return;
                }
                pRows.innerHTML = grades.map(g => `
                    <tr>
                        <td class="px-4 py-3 font-bold text-primary">${esc(g.Subject?.subjectName ?? '—')}</td>
                        <td class="px-4 py-3 text-xs text-slate-400">${esc(g.assessmentType ?? g.assessment_type ?? '—')}</td>
                        <td class="num px-4 py-3 text-sm font-bold">${faNum(g.marks)} از ${faNum(g.maxMarks)}</td>
                        <td class="px-4 py-3 text-xs text-slate-400">${esc(g.basis || '—')}</td>
                    </tr>`).join('');
            } catch (e) {
                pRows.innerHTML = '<tr><td colspan="4" class="px-4 py-8 text-center text-sm text-red-500">' + esc(e.message) + '</td></tr>';
            }
        });
    }
})();
</script>
@endpush
