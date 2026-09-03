@extends('layouts.app')

@section('title', 'آزمون‌ها و ارزیابی | مدرسان')

@php
    $canEdit = in_array($role, ['admin', 'teacher']);
    $statusLabels = [
        'draft' => ['پیش‌نویس', 'bg-slate-100 text-slate-600'],
        'published' => ['منتشرشده', 'bg-blue-100 text-blue-700'],
        'in_progress' => ['در حال برگزاری', 'bg-amber-100 text-amber-700'],
        'graded' => ['نمره‌دهی‌شده', 'bg-amber-100 text-amber-700'],
        'finalized' => ['نهایی', 'bg-emerald-100 text-emerald-700'],
    ];
    $examTypes = ['midterm' => 'میان‌ترم', 'final' => 'پایان‌ترم', 'quiz' => 'کوئیز', 'practical' => 'عملی'];
    $basises = ['امتحان میان‌ترم', 'امتحان پایان‌ترم', 'تکلیف', 'فعالیت کلاسی', 'پروژه', 'آزمون کلاسی', 'مشارکت', 'حضور و فعالیت', 'ارزیابی عملی', 'سایر'];
@endphp

@section('content')
    <div class="animate-fade-in space-y-4">
        <div class="mb-5">
            <h1 class="text-xl font-extrabold text-primary">آزمون‌ها و ارزیابی</h1>
            <p class="mt-1 text-sm text-slate-400">برنامه‌ریزی آزمون، ثبت نمره، کارنامه، رتبه‌بندی و تحلیل عملکرد</p>
        </div>

        {{-- ============ Tabs ============ --}}
        <div class="mb-5 flex gap-1 overflow-x-auto rounded-xl border border-slate-200/70 bg-white/70 p-1 backdrop-blur-md">
            @foreach ([
                'exams' => 'آزمون‌ها',
                'report' => 'کارنامه',
                'rankings' => 'رتبه‌بندی',
                'analytics' => 'تحلیل‌ها',
                'terms' => 'سال تحصیلی',
            ] as $key => $label)
                <button data-tab="{{ $key }}"
                    class="ex-tab whitespace-nowrap rounded-lg px-4 py-2 text-sm font-bold transition-colors {{ $loop->first ? 'bg-secondary text-white' : 'text-slate-500 hover:bg-slate-100' }}">{{ $label }}</button>
            @endforeach
        </div>

        {{-- ============ Tab: exams ============ --}}
        <div id="tab-exams" class="ex-pane space-y-4">
            <div class="mb-4 flex justify-end">
                @if ($canEdit)
                    <button id="ex-new" class="btn-primary">+ آزمون جدید</button>
                @endif
            </div>
            <div class="card scroll-thin overflow-x-auto">
                <table class="w-full min-w-[760px] text-right text-sm">
                    <thead>
                        <tr class="border-b border-slate-200/70 bg-surface-light text-right text-xs font-bold text-slate-400">
                            <th class="whitespace-nowrap px-4 py-3">عنوان</th>
                            <th class="whitespace-nowrap px-4 py-3">کلاس</th>
                            <th class="whitespace-nowrap px-4 py-3">درس</th>
                            <th class="whitespace-nowrap px-4 py-3">نوع</th>
                            <th class="whitespace-nowrap px-4 py-3">تاریخ</th>
                            <th class="whitespace-nowrap px-4 py-3">وضعیت</th>
                            <th class="whitespace-nowrap px-4 py-3">عملیات</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($exams as $exam)
                            @php $st = $statusLabels[$exam->status] ?? $statusLabels['draft']; @endphp
                            <tr class="transition-colors hover:bg-surface-light/60">
                                <td class="px-4 py-3 font-bold text-primary">{{ $exam->title }}</td>
                                <td class="px-4 py-3">{{ $exam->klass->class_name ?? '—' }}</td>
                                <td class="px-4 py-3">{{ $exam->subject->subject_name ?? '—' }}</td>
                                <td class="px-4 py-3 text-xs text-slate-400">{{ $examTypes[$exam->exam_type] ?? $exam->exam_type }}</td>
                                <td class="num px-4 py-3">{{ $exam->exam_date ? \Carbon\Carbon::parse($exam->exam_date)->format('Y/m/d') : '—' }}</td>
                                <td class="px-4 py-3"><span class="rounded-full px-2.5 py-1 text-[11px] font-bold {{ $st[1] }}">{{ $st[0] }}</span></td>
                                <td class="px-4 py-3">
                                    @if ($canEdit)
                                        <div class="flex gap-1">
                                            @if (in_array($exam->status, ['draft', 'published']))
                                                <button data-grade-exam="{{ $exam->id }}" data-grade-title="{{ $exam->title }}"
                                                    data-grade-class="{{ $exam->klass->class_name ?? '' }}" data-grade-subject="{{ $exam->subject->subject_name ?? '' }}"
                                                    data-grade-max="{{ $exam->max_marks ?? 20 }}" class="rounded-lg border border-slate-200 px-2 py-1 text-[11px] font-bold text-slate-600 transition-colors hover:border-secondary hover:text-secondary">نمره</button>
                                            @endif
                                            @if ($exam->status === 'draft')
                                                <button data-publish="{{ $exam->id }}" class="rounded-lg border border-slate-200 px-2 py-1 text-[11px] font-bold text-slate-600 transition-colors hover:border-secondary hover:text-secondary">انتشار</button>
                                            @endif
                                            @if ($exam->status === 'graded')
                                                <button data-finalize="{{ $exam->id }}" class="rounded-lg border border-slate-200 px-2 py-1 text-[11px] font-bold text-slate-600 transition-colors hover:border-secondary hover:text-secondary">نهایی‌سازی</button>
                                            @endif
                                            <button data-edit-exam="{{ $exam->id }}" data-title="{{ $exam->title }}" data-term="{{ $exam->term_id ?? '' }}"
                                                data-type="{{ $exam->exam_type }}" data-class="{{ $exam->class_id }}" data-subject="{{ $exam->subject_id }}"
                                                data-date="{{ $exam->exam_date ? \Carbon\Carbon::parse($exam->exam_date)->format('Y-m-d') : '' }}"
                                                data-max="{{ $exam->max_marks }}" data-dur="{{ $exam->duration_minutes }}" data-weight="{{ $exam->weight }}"
                                                class="rounded-lg border border-slate-200 px-2 py-1 text-[11px] font-bold text-slate-600 transition-colors hover:border-secondary hover:text-secondary">ویرایش</button>
                                            <button data-del-exam="{{ $exam->id }}" class="rounded-lg border border-slate-200 px-2 py-1 text-[11px] font-bold text-red-500 transition-colors hover:border-red-400 hover:text-red-600">حذف</button>
                                        </div>
                                    @else
                                        <span class="text-xs text-slate-400">—</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-12 text-center text-sm text-slate-400">آزمونی ثبت نشده</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- ============ Tab: report card ============ --}}
        <div id="tab-report" class="ex-pane hidden space-y-4">
            <div class="card grid grid-cols-1 gap-4 p-4 sm:grid-cols-3">
                @if ($canEdit)
                    <label class="block text-xs font-bold text-slate-500">کلاس
                        <select id="rc-class" class="input mt-1.5">
                            <option value="">انتخاب کنید</option>
                            @foreach ($classes as $c)
                                <option value="{{ $c->id }}">{{ $c->class_name }}</option>
                            @endforeach
                        </select></label>
                    <label class="block text-xs font-bold text-slate-500">سال تحصیلی
                        <select id="rc-term" class="input mt-1.5">
                            <option value="">همه</option>
                            @foreach ($terms as $t)
                                <option value="{{ $t->id }}">{{ $t->name }}</option>
                            @endforeach
                        </select></label>
                    <label class="block text-xs font-bold text-slate-500">دانش‌آموز
                        <select id="rc-student" class="input mt-1.5">
                            <option value="">همه — مشاهده کارنامه کلاس</option>
                        </select></label>
                @else
                    <label class="block text-xs font-bold text-slate-500">سال تحصیلی
                        <select id="rc-term" class="input mt-1.5">
                            <option value="">همه</option>
                            @foreach ($terms as $t)
                                <option value="{{ $t->id }}">{{ $t->name }}</option>
                            @endforeach
                        </select></label>
                @endif
            </div>
            <div id="rc-body">
                <div class="card p-10 text-center text-sm text-slate-400">{{ $canEdit ? 'برای مشاهده کارنامه، ابتدا کلاس را انتخاب کنید' : 'کارنامه در حال بارگذاری…' }}</div>
            </div>
        </div>

        {{-- ============ Tab: rankings ============ --}}
        <div id="tab-rankings" class="ex-pane hidden space-y-4">
            <div class="card grid grid-cols-1 gap-4 p-4 sm:grid-cols-2">
                <label class="block text-xs font-bold text-slate-500">کلاس
                    <select id="rk-class" class="input mt-1.5">
                        <option value="">انتخاب کنید</option>
                        @foreach ($classes as $c)
                            <option value="{{ $c->id }}">{{ $c->class_name }}</option>
                        @endforeach
                    </select></label>
                <label class="block text-xs font-bold text-slate-500">سال تحصیلی
                    <select id="rk-term" class="input mt-1.5">
                        <option value="">همه</option>
                        @foreach ($terms as $t)
                            <option value="{{ $t->id }}">{{ $t->name }}</option>
                        @endforeach
                    </select></label>
            </div>
            <div class="card overflow-hidden">
                <div id="rk-body" class="scroll-thin overflow-x-auto">
                    <p class="px-4 py-12 text-center text-sm text-slate-400">کلاسی انتخاب نشده</p>
                </div>
            </div>
        </div>

        {{-- ============ Tab: analytics ============ --}}
        <div id="tab-analytics" class="ex-pane hidden space-y-4">
            <div class="card p-4">
                <label class="block text-xs font-bold text-slate-500">کلاس
                    <select id="an-class" class="input mt-1.5">
                        <option value="">انتخاب کنید</option>
                        @foreach ($classes as $c)
                            <option value="{{ $c->id }}">{{ $c->class_name }}</option>
                        @endforeach
                    </select></label>
            </div>
            <div id="an-body">
                <div class="card p-10 text-center text-sm text-slate-400">کلاسی انتخاب نشده</div>
            </div>
        </div>

        {{-- ============ Tab: terms ============ --}}
        <div id="tab-terms" class="ex-pane hidden space-y-4">
            <div class="card overflow-hidden">
                <div class="flex items-center justify-between border-b border-slate-200/70 p-4">
                    <h2 class="font-extrabold text-primary">سال‌های تحصیلی</h2>
                    @if ($canEdit)
                        <button id="term-new" class="btn-primary !px-3 !py-1.5 text-xs">+ سال جدید</button>
                    @endif
                </div>
                <div class="scroll-thin overflow-x-auto">
                    <table class="w-full min-w-[560px] text-right text-sm">
                        <thead>
                            <tr class="border-b border-slate-200/70 bg-surface-light text-right text-xs font-bold text-slate-400">
                                <th class="px-4 py-3">نام</th>
                                <th class="px-4 py-3">شروع</th>
                                <th class="px-4 py-3">پایان</th>
                                <th class="px-4 py-3">وضعیت</th>
                                <th class="px-4 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($terms as $t)
                                <tr>
                                    <td class="px-4 py-3 font-bold text-primary">{{ $t->name }}</td>
                                    <td class="num px-4 py-3">{{ $t->start_date ? \Carbon\Carbon::parse($t->start_date)->format('Y/m/d') : '—' }}</td>
                                    <td class="num px-4 py-3">{{ $t->end_date ? \Carbon\Carbon::parse($t->end_date)->format('Y/m/d') : '—' }}</td>
                                    <td class="px-4 py-3">
                                        @if ($t->is_active)
                                            <span class="rounded-full bg-emerald-100 px-2.5 py-1 text-[11px] font-bold text-emerald-700">فعال</span>
                                        @else
                                            <span class="rounded-full bg-slate-100 px-2.5 py-1 text-[11px] font-bold text-slate-600">غیرفعال</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3">
                                        @if (!$t->is_active && $canEdit)
                                            <button data-activate-term="{{ $t->id }}" class="rounded-lg border border-slate-200 px-2 py-1 text-[11px] font-bold text-slate-600 transition-colors hover:border-secondary hover:text-secondary">فعال‌سازی</button>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-4 py-12 text-center text-sm text-slate-400">سال تحصیلی ثبت نشده</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    {{-- ============ Exam create/edit modal ============ --}}
    <div id="exam-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
        <div class="card max-h-[90vh] w-full max-w-2xl animate-fade-in overflow-y-auto p-6">
            <h2 id="exam-modal-title" class="mb-4 text-sm font-extrabold text-primary">آزمون جدید</h2>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <label class="block text-xs font-bold text-slate-500 sm:col-span-2">عنوان<span class="text-red-500">*</span>
                    <input id="ex-title" class="input mt-1.5" />
                </label>
                <label class="block text-xs font-bold text-slate-500">سال تحصیلی
                    <select id="ex-term" class="input mt-1.5">
                        <option value="">—</option>
                        @foreach ($terms as $t)
                            <option value="{{ $t->id }}">{{ $t->name }}</option>
                        @endforeach
                    </select></label>
                <label class="block text-xs font-bold text-slate-500">نوع آزمون
                    <select id="ex-type" class="input mt-1.5">
                        @foreach ($examTypes as $v => $l)
                            <option value="{{ $v }}">{{ $l }}</option>
                        @endforeach
                    </select></label>
                <label class="block text-xs font-bold text-slate-500">کلاس<span class="text-red-500">*</span>
                    <select id="ex-class" class="input mt-1.5">
                        <option value="">انتخاب کنید</option>
                        @foreach ($classes as $c)
                            <option value="{{ $c->id }}">{{ $c->class_name }}</option>
                        @endforeach
                    </select></label>
                <label class="block text-xs font-bold text-slate-500">درس<span class="text-red-500">*</span>
                    <select id="ex-subject" class="input mt-1.5">
                        <option value="">انتخاب کنید</option>
                        @foreach ($subjects as $s)
                            <option value="{{ $s->id }}">{{ $s->subject_name }}</option>
                        @endforeach
                    </select></label>
                <label class="block text-xs font-bold text-slate-500">تاریخ برگزاری<span class="text-red-500">*</span>
                    <input id="ex-date" type="date" class="input mt-1.5" />
                </label>
                <div class="grid grid-cols-3 gap-3">
                    <label class="block text-xs font-bold text-slate-500">نمره کل
                        <input id="ex-max" type="number" class="input mt-1.5 num" value="20" />
                    </label>
                    <label class="block text-xs font-bold text-slate-500">مدت (دقیقه)
                        <input id="ex-dur" type="number" class="input mt-1.5 num" value="90" />
                    </label>
                    <label class="block text-xs font-bold text-slate-500">ضریب ٪
                        <input id="ex-weight" type="number" class="input mt-1.5 num" value="100" />
                    </label>
                </div>
            </div>
            <div class="mt-6 flex justify-end gap-2 border-t border-slate-200/70 pt-4">
                <button class="btn-ghost" data-close="exam-modal">انصراف</button>
                <button id="ex-save" class="btn-primary">ذخیره</button>
            </div>
        </div>
    </div>

    {{-- ============ Grade entry modal ============ --}}
    <div id="grade-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
        <div class="card max-h-[90vh] w-full max-w-2xl animate-fade-in overflow-y-auto p-6">
            <h2 id="gm-title" class="mb-1 text-sm font-extrabold text-primary">ثبت نمرات</h2>
            <p id="gm-meta" class="mb-4 text-xs text-slate-400"></p>
            <div class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                <label class="block text-xs font-bold text-slate-500">مبنای ارزیابی<span class="text-red-500">*</span>
                    <select id="gm-basis" class="input mt-1.5">
                        @foreach ($basises as $b)
                            <option value="{{ $b }}">{{ $b }}</option>
                        @endforeach
                    </select></label>
                <label id="gm-custom-wrap" class="hidden text-xs font-bold text-slate-500">مبنای دلخواه<span class="text-red-500">*</span>
                    <input id="gm-custom" class="input mt-1.5" maxlength="120" placeholder="دلیل ثبت نمره را بنویسید" />
                </label>
            </div>
            <div id="gm-body" class="scroll-thin max-h-[50vh] overflow-y-auto">
                <p class="px-3 py-8 text-center text-sm text-slate-400">در حال بارگذاری…</p>
            </div>
            <div class="mt-4 flex justify-end gap-2 border-t border-slate-200/70 pt-4">
                <button class="btn-ghost" data-close="grade-modal">انصراف</button>
                <button id="gm-save" class="btn-primary">ذخیره نمرات</button>
            </div>
        </div>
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
    const fa = n => n == null || n === '' || isNaN(n) ? '—' : Number(n).toLocaleString('fa-IR');
    const faNum = s => String(s == null ? '' : s).replace(/\d/g, d => '۰۱۲۳۴۵۶۷۸۹'[d]);
    const faDate = iso => { if (!iso) return '—'; const d = new Date(iso.length === 10 ? iso + 'T00:00:00' : iso); return isNaN(d) ? iso : d.toLocaleDateString('fa-IR'); };
    const canEdit = @json($canEdit);
    const role = @json($role);
    const examTypes = @json($examTypes);
    const statusLabels = @json(array_map(fn ($v) => $v[0], $statusLabels));
    const basises = @json($basises);
    let editingExamId = null;

    /* ---------- tabs ---------- */
    document.querySelectorAll('.ex-tab').forEach(t => t.addEventListener('click', () => {
        document.querySelectorAll('.ex-tab').forEach(x => x.className = 'ex-tab whitespace-nowrap rounded-lg px-4 py-2 text-sm font-bold transition-colors text-slate-500 hover:bg-slate-100');
        t.className = 'ex-tab whitespace-nowrap rounded-lg px-4 py-2 text-sm font-bold transition-colors bg-secondary text-white';
        document.querySelectorAll('.ex-pane').forEach(p => p.classList.add('hidden'));
        document.getElementById('tab-' + t.dataset.tab).classList.remove('hidden');
    }));

    const openModal = id => document.getElementById(id).classList.remove('hidden');
    const closeModal = id => document.getElementById(id).classList.add('hidden');
    document.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', () => closeModal(b.dataset.close)));
    document.querySelectorAll('#exam-modal, #grade-modal').forEach(m => m.addEventListener('click', e => { if (e.target === m) m.classList.add('hidden'); }));

    /* ---------- exam create/edit ---------- */
    const newBtn = document.getElementById('ex-new');
    if (newBtn) newBtn.addEventListener('click', () => {
        editingExamId = null;
        document.getElementById('exam-modal-title').textContent = 'آزمون جدید';
        ['ex-title','ex-term','ex-class','ex-subject','ex-date'].forEach(id => document.getElementById(id).value = '');
        document.getElementById('ex-type').value = 'midterm';
        document.getElementById('ex-max').value = '20';
        document.getElementById('ex-dur').value = '90';
        document.getElementById('ex-weight').value = '100';
        openModal('exam-modal');
    });
    document.querySelectorAll('[data-edit-exam]').forEach(b => b.addEventListener('click', () => {
        editingExamId = b.dataset.editExam;
        document.getElementById('exam-modal-title').textContent = 'ویرایش آزمون';
        document.getElementById('ex-title').value = b.dataset.title || '';
        document.getElementById('ex-term').value = b.dataset.term || '';
        document.getElementById('ex-type').value = b.dataset.type || 'midterm';
        document.getElementById('ex-class').value = b.dataset.class || '';
        document.getElementById('ex-subject').value = b.dataset.subject || '';
        document.getElementById('ex-date').value = b.dataset.date || '';
        document.getElementById('ex-max').value = b.dataset.max || '20';
        document.getElementById('ex-dur').value = b.dataset.dur || '90';
        document.getElementById('ex-weight').value = b.dataset.weight || '100';
        openModal('exam-modal');
    }));
    document.getElementById('ex-save').addEventListener('click', async () => {
        const payload = {
            title: document.getElementById('ex-title').value.trim(),
            termId: document.getElementById('ex-term').value ? Number(document.getElementById('ex-term').value) : null,
            examType: document.getElementById('ex-type').value,
            classId: Number(document.getElementById('ex-class').value),
            subjectId: Number(document.getElementById('ex-subject').value),
            examDate: document.getElementById('ex-date').value,
            maxMarks: Number(document.getElementById('ex-max').value) || 20,
            durationMinutes: Number(document.getElementById('ex-dur').value) || 90,
            weight: Number(document.getElementById('ex-weight').value) || 100,
        };
        if (!payload.title) return alert('عنوان را وارد کنید');
        if (!payload.classId) return alert('کلاس را انتخاب کنید');
        if (!payload.subjectId) return alert('درس را انتخاب کنید');
        if (!payload.examDate) return alert('تاریخ برگزاری را انتخاب کنید');
        const btn = document.getElementById('ex-save');
        btn.disabled = true;
        btn.textContent = 'در حال ذخیره…';
        try {
            if (editingExamId) await api('/academic/exams/' + editingExamId, { method: 'PUT', body: payload });
            else await api('/academic/exams', { method: 'POST', body: payload });
            alert(editingExamId ? 'آزمون به‌روزرسانی شد' : 'آزمون ایجاد شد');
            closeModal('exam-modal');
            setTimeout(() => location.reload(), 400);
        } catch (e) {
            alert(e.message || 'خطا');
        } finally {
            btn.disabled = false;
            btn.textContent = 'ذخیره';
        }
    });

    /* ---------- exam actions ---------- */
    document.querySelectorAll('[data-publish]').forEach(b => b.addEventListener('click', async () => {
        try { await api('/academic/exams/' + b.dataset.publish + '/publish', { method: 'POST' }); alert('آزمون منتشر شد'); location.reload(); }
        catch (e) { alert(e.message || 'خطا'); }
    }));
    document.querySelectorAll('[data-finalize]').forEach(b => b.addEventListener('click', async () => {
        try { await api('/academic/exams/' + b.dataset.finalize + '/finalize', { method: 'POST' }); alert('نتایج نهایی شد'); location.reload(); }
        catch (e) { alert(e.message || 'خطا'); }
    }));
    document.querySelectorAll('[data-del-exam]').forEach(b => b.addEventListener('click', async () => {
        if (!confirm('آزمون و تمام نتایج آن حذف خواهد شد. این عمل قابل بازگشت نیست.')) return;
        try { await api('/academic/exams/' + b.dataset.delExam, { method: 'DELETE' }); alert('آزمون حذف شد'); location.reload(); }
        catch (e) { alert(e.message || 'خطا'); }
    }));

    /* ---------- grade entry ---------- */
    let activeExam = null;
    document.querySelectorAll('[data-grade-exam]').forEach(b => b.addEventListener('click', async () => {
        activeExam = {
            id: b.dataset.gradeExam,
            title: b.dataset.gradeTitle,
            meta: 'کلاس ' + b.dataset.gradeClass + ' • درس ' + b.dataset.gradeSubject + ' • از ' + faNum(b.dataset.gradeMax) + ' نمره',
            max: Number(b.dataset.gradeMax) || 20,
        };
        document.getElementById('gm-title').textContent = 'ثبت نمرات — ' + activeExam.title;
        document.getElementById('gm-meta').textContent = activeExam.meta;
        document.getElementById('gm-basis').value = 'آزمون کلاسی';
        document.getElementById('gm-custom-wrap').classList.add('hidden');
        openModal('grade-modal');
        const body = document.getElementById('gm-body');
        body.innerHTML = '<p class="px-3 py-8 text-center text-sm text-slate-400">در حال بارگذاری…</p>';
        try {
            const [res, clsRes] = await Promise.all([
                api('/academic/exams/' + activeExam.id + '/results'),
                api('/academic/exams/' + activeExam.id).then(r => r.data?.classId ? api('/classes/' + r.data.classId + '/students') : Promise.resolve({ data: [] })).catch(() => ({ data: [] })),
            ]);
            const results = res.data || [];
            const students = clsRes.data || [];
            const existing = {};
            results.forEach(r => { existing[String(r.studentId)] = r; });
            if (!students.length) {
                body.innerHTML = '<p class="px-3 py-8 text-center text-sm text-slate-400">دانش‌آموزی در این کلاس نیست</p>';
                return;
            }
            body.innerHTML = `<table class="w-full text-right text-sm">
                <thead><tr class="border-b border-slate-200/70 text-xs font-bold text-slate-400">
                    <th class="px-3 py-2">دانش‌آموز</th>
                    <th class="px-3 py-2">نمره موجود</th>
                    <th class="px-3 py-2">نمره جدید (از ${faNum(activeExam.max)})</th>
                </tr></thead>
                <tbody class="divide-y divide-slate-100">${students.map(s => {
                    const prev = existing[String(s.id)];
                    const name = esc(((s.User?.firstName || '') + ' ' + (s.User?.lastName || '')).trim() || '—');
                    return `<tr>
                        <td class="px-3 py-2 font-bold text-primary">${name}</td>
                        <td class="num px-3 py-2 text-sm">${prev ? fa(prev.marks) + ' / ' + fa(prev.maxMarks) : '—'}</td>
                        <td class="px-3 py-2"><input data-gm-sid="${s.id}" type="number" min="0" max="20" step="0.5" value="${prev ? prev.marks : ''}"
                            class="num w-24 rounded-xl border border-slate-200 bg-white/80 px-2.5 py-1.5 text-sm outline-none focus:border-primary" /></td>
                    </tr>`;
                }).join('')}</tbody></table>`;
        } catch (e) {
            body.innerHTML = '<p class="px-3 py-8 text-center text-sm text-red-500">' + esc(e.message) + '</p>';
        }
    }));
    document.getElementById('gm-basis').addEventListener('change', () => {
        document.getElementById('gm-custom-wrap').classList.toggle('hidden', document.getElementById('gm-basis').value !== 'سایر');
    });
    document.getElementById('gm-save').addEventListener('click', async () => {
        if (!activeExam) return;
        const entries = Array.from(document.querySelectorAll('#gm-body input[data-gm-sid]'))
            .filter(i => i.value !== '')
            .map(i => ({ studentId: Number(i.dataset.gmSid), marks: Number(i.value), maxMarks: activeExam.max }));
        if (!entries.length) return alert('هیچ نمره‌ای وارد نشده');
        for (const e of entries) {
            if (e.marks < 0 || e.marks > 20) return alert('نمره باید بین ۰ و ۲۰ باشد.');
        }
        const basis = document.getElementById('gm-basis').value === 'سایر'
            ? (document.getElementById('gm-custom').value.trim() || 'سایر') : document.getElementById('gm-basis').value;
        const btn = document.getElementById('gm-save');
        btn.disabled = true;
        btn.textContent = 'در حال ذخیره…';
        try {
            await api('/academic/exam-results/bulk', {
                method: 'POST',
                body: { examId: Number(activeExam.id), entries: entries.map(e => ({ ...e, basis })) },
            });
            alert('نمرات ذخیره شد');
            closeModal('grade-modal');
            location.reload();
        } catch (e) {
            alert(e.message || 'خطا');
        } finally {
            btn.disabled = false;
            btn.textContent = 'ذخیره نمرات';
        }
    });

    /* ---------- terms ---------- */
    const termNew = document.getElementById('term-new');
    if (termNew) {
        termNew.addEventListener('click', () => {
            const name = prompt('نام سال تحصیلی (مثلاً سال تحصیلی ۱۴۰۴-۱۴۰۵):');
            if (!name) return;
            const start = prompt('تاریخ شروع (YYYY-MM-DD):');
            if (!start) return;
            const end = prompt('تاریخ پایان (YYYY-MM-DD):');
            if (!end) return;
            api('/academic/terms', { method: 'POST', body: { name, startDate: start, endDate: end } })
                .then(() => { alert('سال تحصیلی ثبت شد'); location.reload(); })
                .catch(e => alert(e.message || 'خطا'));
        });
    }
    document.querySelectorAll('[data-activate-term]').forEach(b => b.addEventListener('click', () => {
        api('/academic/terms/' + b.dataset.activateTerm + '/activate', { method: 'POST' })
            .then(() => { alert('سال تحصیلی فعال شد'); location.reload(); })
            .catch(e => alert(e.message || 'خطا'));
    }));

    /* ---------- report card ---------- */
    const rcClass = document.getElementById('rc-class');
    const rcTerm = document.getElementById('rc-term');
    const rcStudent = document.getElementById('rc-student');
    const rcBody = document.getElementById('rc-body');
    const badgeColor = avg => avg == null ? 'bg-slate-100 text-slate-600' : avg >= 75 ? 'bg-emerald-100 text-emerald-700' : avg >= 60 ? 'bg-amber-100 text-amber-700' : 'bg-red-100 text-red-700';
    const badgeText = avg => avg == null ? 'بدون نمره' : avg >= 75 ? 'قوی' : avg >= 60 ? 'متوسط' : 'نیاز به تلاش';

    if (rcClass) {
        rcClass.addEventListener('change', loadReport);
        rcTerm.addEventListener('change', loadReport);
        rcStudent.addEventListener('change', loadStudentCard);
    } else if (rcTerm) {
        // student/parent: auto-load their own card
        rcTerm.addEventListener('change', loadStudentCard);
        loadStudentCard();
    }

    let roster = null;
    async function loadReport() {
        const classId = rcClass.value, termId = rcTerm.value;
        if (!classId) { rcBody.innerHTML = '<div class="card p-10 text-center text-sm text-slate-400">برای مشاهده کارنامه، ابتدا کلاس را انتخاب کنید</div>'; return; }
        rcBody.innerHTML = '<div class="card p-10 text-center text-sm text-slate-400">در حال بارگذاری…</div>';
        try {
            const res = await api('/academic/report-cards/class?classId=' + classId + (termId ? '&termId=' + termId : ''));
            roster = res.data;
            const opts = '<option value="">همه — مشاهده کارنامه کلاس</option>' + (roster.students || []).map(s =>
                '<option value="' + s.studentId + '">' + esc(s.studentName) + '</option>').join('');
            rcStudent.innerHTML = opts;
            if (!(roster.students || []).length) {
                rcBody.innerHTML = '<div class="card p-10 text-center text-sm text-slate-400">دانش‌آموزی در این کلاس ثبت نشده</div>';
                return;
            }
            rcBody.innerHTML = `<div class="card overflow-hidden">
                <div class="border-b border-slate-200/70 p-4 font-extrabold text-primary">کارنامه کلاس ${esc(roster.className)} — ${fa((roster.students || []).length)} دانش‌آموز</div>
                <div class="scroll-thin overflow-x-auto"><table class="w-full min-w-[560px] text-right text-sm">
                    <thead><tr class="border-b border-slate-200/70 bg-surface-light text-right text-xs font-bold text-slate-400">
                        <th class="whitespace-nowrap px-4 py-3">رتبه</th>
                        <th class="px-4 py-3">دانش‌آموز</th>
                        <th class="px-4 py-3">میانگین کل</th>
                        <th class="px-4 py-3">وضعیت</th>
                        <th class="px-4 py-3"></th>
                    </tr></thead>
                    <tbody class="divide-y divide-slate-100">${(roster.students || []).map(s => `
                        <tr class="cursor-pointer transition-colors hover:bg-surface-light/60" data-roster-student="${s.studentId}">
                            <td class="px-4 py-3"><span class="flex h-7 w-7 items-center justify-center rounded-lg text-xs font-extrabold ${s.rank === 1 ? 'bg-amber-100 text-amber-700' : 'bg-slate-100 text-slate-600'}">${s.rank ? fa(s.rank) : '—'}</span></td>
                            <td class="px-4 py-3 font-bold text-primary">${esc(s.studentName)}</td>
                            <td class="num px-4 py-3">${s.overallAverage != null ? fa(s.overallAverage) + ' ٪' : '—'}</td>
                            <td class="px-4 py-3"><span class="rounded-full px-2.5 py-1 text-[11px] font-bold ${badgeColor(s.overallAverage)}">${badgeText(s.overallAverage)}</span></td>
                            <td class="px-4 py-3 text-xs text-secondary">مشاهده کارنامه</td>
                        </tr>`).join('')}</tbody></table></div>
            </div>`;
            rcBody.querySelectorAll('[data-roster-student]').forEach(r => r.addEventListener('click', () => {
                rcStudent.value = r.dataset.rosterStudent;
                loadStudentCard();
            }));
        } catch (e) {
            rcBody.innerHTML = '<div class="card p-10 text-center text-sm text-red-500">' + esc(e.message) + '</div>';
        }
    }

    async function loadStudentCard() {
        const termId = (rcTerm && rcTerm.value) || '';
        let studentId = rcStudent ? rcStudent.value : null;
        if (!rcClass && !studentId) {
            // student role: fetch own summary
            try {
                const me = await api('/parents/my');
                studentId = (me.data && (me.data.id ?? me.data.studentId)) || null;
            } catch (e) { /* ignore */ }
        }
        if (!studentId) { rcBody.innerHTML = '<div class="card p-10 text-center text-sm text-slate-400">دانش‌آموزی انتخاب نشده</div>'; return; }
        rcBody.innerHTML = '<div class="card p-10 text-center text-sm text-slate-400">در حال بارگذاری…</div>';
        try {
            const res = await api('/academic/report-cards/' + studentId + (termId ? '?termId=' + termId : ''));
            const card = res.data;
            const name = esc(((card.student?.User?.firstName || '') + ' ' + (card.student?.User?.lastName || '')).trim() || '—');
            rcBody.innerHTML = `
                <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <div class="kpi-card"><div><b class="block text-sm font-extrabold text-primary">نام دانش‌آموز</b><span class="text-xs text-slate-400">${name}</span></div></div>
                    <div class="kpi-card"><div><b class="block text-sm font-extrabold text-primary">میانگین کل</b><span class="num text-xs text-slate-400">${card.overallAverage != null ? fa(card.overallAverage) + ' ٪' : '—'}</span></div></div>
                    <div class="kpi-card"><div><b class="block text-sm font-extrabold text-primary">رتبه کلاس</b><span class="num text-xs text-slate-400">${fa(card.classRank)} از ${fa(card.classSize)}</span></div></div>
                    <div class="kpi-card"><div><b class="block text-sm font-extrabold text-primary">تعداد دروس</b><span class="num text-xs text-slate-400">${fa(card.subjects.length)}</span></div></div>
                </div>
                <div class="card overflow-hidden">
                    <div class="scroll-thin overflow-x-auto"><table class="w-full min-w-[640px] text-right text-sm">
                        <thead><tr class="border-b border-slate-200/70 bg-surface-light text-right text-xs font-bold text-slate-400">
                            <th class="whitespace-nowrap px-4 py-3">درس</th>
                            <th class="whitespace-nowrap px-4 py-3">معلم</th>
                            <th class="whitespace-nowrap px-4 py-3">میانگین آزمون‌ها</th>
                            <th class="whitespace-nowrap px-4 py-3">میانگین نمرات</th>
                            <th class="whitespace-nowrap px-4 py-3">عملکرد کل</th>
                            <th class="whitespace-nowrap px-4 py-3">توضیحات</th>
                        </tr></thead>
                        <tbody class="divide-y divide-slate-100">${(card.subjects || []).map(row => `
                            <tr>
                                <td class="px-4 py-3 font-bold text-primary">${esc(row.subject?.subjectName ?? '—')}</td>
                                <td class="px-4 py-3 text-slate-400">${row.teacher ? esc((row.teacher.firstName || '') + ' ' + (row.teacher.lastName || '')) : '—'}</td>
                                <td class="num px-4 py-3">${row.examAverage != null ? fa(row.examAverage) + ' ٪' : '—'}</td>
                                <td class="num px-4 py-3">${row.gradeAverage != null ? fa(row.gradeAverage) + ' ٪' : '—'}</td>
                                <td class="px-4 py-3"><span class="rounded-full px-2.5 py-1 text-[11px] font-bold ${badgeColor(row.overall)}">${row.overall != null ? fa(row.overall) + ' ٪' : 'بدون نمره'}</span></td>
                                <td class="px-4 py-3 text-xs text-slate-400">${esc(row.comments || '—')}</td>
                            </tr>`).join('')}</tbody></table></div>
                </div>`;
        } catch (e) {
            rcBody.innerHTML = '<div class="card p-10 text-center text-sm text-red-500">' + esc(e.message) + '</div>';
        }
    }

    /* ---------- rankings ---------- */
    const rkClass = document.getElementById('rk-class');
    if (rkClass) {
        const rkTerm = document.getElementById('rk-term');
        const rkBody = document.getElementById('rk-body');
        async function loadRankings() {
            const classId = rkClass.value, termId = rkTerm.value;
            if (!classId) { rkBody.innerHTML = '<p class="px-4 py-12 text-center text-sm text-slate-400">کلاسی انتخاب نشده</p>'; return; }
            rkBody.innerHTML = '<p class="px-4 py-8 text-center text-sm text-slate-400">در حال بارگذاری…</p>';
            try {
                const res = await api('/academic/rankings?classId=' + classId + (termId ? '&termId=' + termId : ''));
                const rows = res.data || [];
                if (!rows.length) { rkBody.innerHTML = '<p class="px-4 py-12 text-center text-sm text-slate-400">رتبه‌ای ثبت نشده</p>'; return; }
                rkBody.innerHTML = `<table class="w-full min-w-[480px] text-right text-sm">
                    <thead><tr class="border-b border-slate-200/70 bg-surface-light text-right text-xs font-bold text-slate-400">
                        <th class="px-4 py-3">رتبه</th>
                        <th class="px-4 py-3">دانش‌آموز</th>
                        <th class="px-4 py-3">میانگین</th>
                        <th class="px-4 py-3">وضعیت</th>
                    </tr></thead>
                    <tbody class="divide-y divide-slate-100">${rows.map(r => `
                        <tr>
                            <td class="px-4 py-3"><span class="flex h-7 w-7 items-center justify-center rounded-lg text-xs font-extrabold ${r.rank === 1 ? 'bg-amber-100 text-amber-700' : 'bg-slate-100 text-slate-600'}">${r.rank ? fa(r.rank) : '—'}</span></td>
                            <td class="px-4 py-3 font-bold text-primary">${esc(r.studentName)}</td>
                            <td class="num px-4 py-3">${r.average != null ? fa(r.average) + ' ٪' : '—'}</td>
                            <td class="px-4 py-3"><span class="rounded-full px-2.5 py-1 text-[11px] font-bold ${badgeColor(r.average)}">${r.average != null ? badgeText(r.average) : '—'}</span></td>
                        </tr>`).join('')}</tbody></table>`;
            } catch (e) {
                rkBody.innerHTML = '<p class="px-4 py-8 text-center text-sm text-red-500">' + esc(e.message) + '</p>';
            }
        }
        rkClass.addEventListener('change', loadRankings);
        rkTerm.addEventListener('change', loadRankings);
    }

    /* ---------- analytics ---------- */
    const anClass = document.getElementById('an-class');
    if (anClass) {
        const anBody = document.getElementById('an-body');
        anClass.addEventListener('change', async () => {
            const classId = anClass.value;
            if (!classId) { anBody.innerHTML = '<div class="card p-10 text-center text-sm text-slate-400">کلاسی انتخاب نشده</div>'; return; }
            anBody.innerHTML = '<div class="card p-10 text-center text-sm text-slate-400">در حال بارگذاری…</div>';
            try {
                const res = await api('/academic/analytics?classId=' + classId);
                const a = res.data;
                const dist = s => {
                    const total = Math.max(s.count, 1);
                    return `<div class="mt-3 flex h-2 gap-1 overflow-hidden rounded-full bg-slate-100">
                        <span class="bg-emerald-500" style="width:${(s.distribution.excellent / total) * 100}%"></span>
                        <span class="bg-secondary" style="width:${(s.distribution.good / total) * 100}%"></span>
                        <span class="bg-amber-500" style="width:${(s.distribution.average / total) * 100}%"></span>
                        <span class="bg-red-500" style="width:${(s.distribution.weak / total) * 100}%"></span>
                    </div>`;
                };
                anBody.innerHTML = `
                    <div class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                        ${(a.perSubject || []).map(s => `
                            <div class="card p-4">
                                <div class="flex items-center justify-between">
                                    <h3 class="text-sm font-extrabold text-primary">${esc(s.subjectName)}</h3>
                                    <span class="rounded-full px-2.5 py-1 text-[11px] font-bold ${badgeColor(s.average)}">${fa(s.average)} ٪</span>
                                </div>
                                ${dist(s)}
                                <p class="mt-2 text-[11px] text-slate-400">${fa(s.count)} نمره ثبت‌شده</p>
                            </div>`).join('')}
                    </div>
                    <div class="card overflow-hidden">
                        <div class="border-b border-slate-200/70 p-4 font-extrabold text-primary">روند عملکرد در طول سال‌های تحصیلی</div>
                        <table class="w-full text-right text-sm">
                            <thead><tr class="border-b border-slate-200/70 bg-surface-light text-right text-xs font-bold text-slate-400">
                                <th class="px-4 py-3">سال تحصیلی</th>
                                <th class="px-4 py-3">میانگین</th>
                                <th class="px-4 py-3">تعداد نمره</th>
                            </tr></thead>
                            <tbody class="divide-y divide-slate-100">${(a.trends || []).map(t => `
                                <tr>
                                    <td class="px-4 py-3 font-bold text-primary">${esc(t.termName)}</td>
                                    <td class="num px-4 py-3">${t.average > 0 ? fa(t.average) + ' ٪' : '—'}</td>
                                    <td class="num px-4 py-3">${fa(t.count)}</td>
                                </tr>`).join('')}</tbody></table>
                    </div>`;
            } catch (e) {
                anBody.innerHTML = '<div class="card p-10 text-center text-sm text-red-500">' + esc(e.message) + '</div>';
            }
        });
    }
})();
</script>
@endpush
