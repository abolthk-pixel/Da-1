@extends('layouts.app')

@section('title', 'مدیریت مالی | مدرسان')

@php
    $invStatus = [
        'draft' => ['پیش‌نویس', 'bg-slate-100 text-slate-600'],
        'issued' => ['صادرشده', 'bg-blue-100 text-blue-700'],
        'partial' => ['تسویه‌نشده', 'bg-amber-100 text-amber-700'],
        'paid' => ['پرداخت‌شده', 'bg-emerald-100 text-emerald-700'],
        'overdue' => ['معوق', 'bg-red-100 text-red-700'],
        'cancelled' => ['لغوشده', 'bg-slate-100 text-slate-600'],
    ];
    $methods = ['cash' => 'نقدی', 'card' => 'کارت', 'transfer' => 'انتقال بانکی', 'cheque' => 'چک', 'online' => 'آنلاین'];
    $recurrences = ['monthly' => 'ماهانه', 'termly' => 'ترمی', 'yearly' => 'سالانه', 'one_time' => 'یک‌بار'];
    $fa = function ($n) { return number_format((float) ($n ?: 0), 0, '.', ''); };
@endphp

@section('content')
    <div class="animate-fade-in space-y-4">
        <div class="mb-5">
            <h1 class="text-xl font-extrabold text-primary">مدیریت مالی</h1>
            <p class="mt-1 text-sm text-slate-400">درآمد، هزینه، صورتحساب و شهریه</p>
        </div>

        {{-- ============ KPI cards ============ --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="kpi-card">
                <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-emerald-500/10 text-emerald-600">
                    <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 2 4 6v6c0 5 3.4 8.4 8 10 4.6-1.6 8-5 8-10V6l-8-4Z"/></svg>
                </span>
                <div><b class="num block text-lg font-extrabold text-primary">{{ $fa($collected) }}</b><span class="text-xs text-slate-400">درآمد وصول‌شده (تومان)</span></div>
            </div>
            <div class="kpi-card">
                <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-red-500/10 text-red-500">
                    <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 3h12l2 4H4l2-4ZM5 7h14l-1 14H6L5 7Z"/></svg>
                </span>
                <div><b class="num block text-lg font-extrabold text-primary">{{ $fa($outstanding) }}</b><span class="text-xs text-slate-400">بدهی معوق (تومان)</span></div>
            </div>
            <div class="kpi-card">
                <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-blue-500/10 text-secondary">
                    <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M14 2.5H7A2.5 2.5 0 0 0 4.5 5v14A2.5 2.5 0 0 0 7 21.5h10a2.5 2.5 0 0 0 2.5-2.5V8.5L14 2.5ZM14 2.5v6h6"/></svg>
                </span>
                <div><b class="num block text-lg font-extrabold text-primary">{{ number_format(count($invoices), 0, '.', '') }}</b><span class="text-xs text-slate-400">صورتحساب</span></div>
            </div>
            <div class="kpi-card">
                <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-amber-500/10 text-amber-600">
                    <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 2v20M17 6H9.5a2.5 2.5 0 0 0 0 5h5a2.5 2.5 0 0 1 0 5H6"/></svg>
                </span>
                <div><b class="num block text-lg font-extrabold text-primary">{{ $fa($paidTotal) }}</b><span class="text-xs text-slate-400">کل پرداخت‌ها (تومان)</span></div>
            </div>
        </div>

        {{-- ============ Tabs ============ --}}
        <div class="mb-5 flex gap-1 overflow-x-auto rounded-xl border border-slate-200/70 bg-white/70 p-1 backdrop-blur-md">
            @foreach ([
                'invoices' => 'صورتحساب‌ها',
                'payments' => 'پرداخت‌ها',
                'fees' => 'شهریه',
            ] as $key => $label)
                <button data-tab="{{ $key }}"
                    class="fin-tab whitespace-nowrap rounded-lg px-4 py-2 text-sm font-bold transition-colors {{ $loop->first ? 'bg-secondary text-white' : 'text-slate-500 hover:bg-slate-100' }}">{{ $label }}</button>
            @endforeach
        </div>

        {{-- ============ Tab: invoices ============ --}}
        <div id="tab-invoices" class="fin-pane space-y-4">
            <div class="mb-4 flex justify-end">
                <button id="inv-new" class="btn-primary">+ صورتحساب جدید</button>
            </div>
            <div class="card scroll-thin overflow-x-auto">
                <table class="w-full min-w-[760px] text-right text-sm">
                    <thead>
                        <tr class="border-b border-slate-200/70 bg-surface-light text-right text-xs font-bold text-slate-400">
                            <th class="px-4 py-3">شماره</th>
                            <th class="px-4 py-3">عنوان</th>
                            <th class="px-4 py-3">دانش‌آموز</th>
                            <th class="px-4 py-3">مبلغ</th>
                            <th class="px-4 py-3">پرداخت‌شده</th>
                            <th class="px-4 py-3">سررسید</th>
                            <th class="px-4 py-3">وضعیت</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($invoices as $inv)
                            @php $st = $invStatus[$inv->status] ?? $invStatus['draft']; @endphp
                            <tr>
                                <td class="num px-4 py-3 text-xs text-slate-500">{{ $inv->invoice_no }}</td>
                                <td class="px-4 py-3 font-bold text-primary">{{ $inv->title }}</td>
                                <td class="px-4 py-3">{{ ($inv->student->user->first_name ?? '').' '.($inv->student->user->last_name ?? '') }}</td>
                                <td class="num px-4 py-3">{{ $fa($inv->amount) }}</td>
                                <td class="num px-4 py-3 text-emerald-600">{{ $fa($inv->paid ?? 0) }}</td>
                                <td class="num px-4 py-3 text-xs text-slate-500">{{ $inv->due_date ? \Carbon\Carbon::parse($inv->due_date)->format('Y/m/d') : '—' }}</td>
                                <td class="px-4 py-3"><span class="rounded-full px-2.5 py-1 text-[11px] font-bold {{ $st[1] }}">{{ $st[0] }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-4 py-12 text-center text-sm text-slate-400">صورتحسابی ثبت نشده</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- ============ Tab: payments ============ --}}
        <div id="tab-payments" class="fin-pane hidden space-y-4">
            <div class="card scroll-thin overflow-x-auto">
                <table class="w-full min-w-[640px] text-right text-sm">
                    <thead>
                        <tr class="border-b border-slate-200/70 bg-surface-light text-right text-xs font-bold text-slate-400">
                            <th class="px-4 py-3">مبلغ</th>
                            <th class="px-4 py-3">روش</th>
                            <th class="px-4 py-3">نوع</th>
                            <th class="px-4 py-3">شماره رسید</th>
                            <th class="px-4 py-3">تاریخ</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($payments as $p)
                            <tr>
                                <td class="num px-4 py-3 font-bold {{ $p->type === 'refund' ? 'text-red-500' : 'text-emerald-600' }}">{{ $fa($p->amount) }}</td>
                                <td class="px-4 py-3 text-slate-500">{{ $methods[$p->method] ?? $p->method }}</td>
                                <td class="px-4 py-3">
                                    <span class="rounded-full px-2.5 py-1 text-[11px] font-bold {{ $p->type === 'refund' ? 'bg-red-100 text-red-700' : 'bg-emerald-100 text-emerald-700' }}">{{ $p->type === 'refund' ? 'بازگشت' : 'پرداخت' }}</span>
                                </td>
                                <td class="num px-4 py-3 text-slate-500">{{ $p->receipt_no ?? '—' }}</td>
                                <td class="num px-4 py-3 text-xs text-slate-500">{{ $p->paid_at ? \Carbon\Carbon::parse($p->paid_at)->format('Y/m/d H:i') : '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-12 text-center text-sm text-slate-400">پرداختی ثبت نشده</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- ============ Tab: fees ============ --}}
        <div id="tab-fees" class="fin-pane hidden space-y-4">
            <div class="mb-4 flex justify-end">
                <button id="fee-new" class="btn-primary">+ شهریه جدید</button>
            </div>
            <div class="card scroll-thin overflow-x-auto">
                <table class="w-full min-w-[640px] text-right text-sm">
                    <thead>
                        <tr class="border-b border-slate-200/70 bg-surface-light text-right text-xs font-bold text-slate-400">
                            <th class="px-4 py-3">عنوان</th>
                            <th class="px-4 py-3">کلاس</th>
                            <th class="px-4 py-3">مبلغ</th>
                            <th class="px-4 py-3">دوره</th>
                            <th class="px-4 py-3">وضعیت</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($fees as $f)
                            <tr>
                                <td class="px-4 py-3 font-bold text-primary">{{ $f->title }}</td>
                                <td class="px-4 py-3">{{ $f->klass->class_name ?? 'همه' }}</td>
                                <td class="num px-4 py-3">{{ $fa($f->amount) }}</td>
                                <td class="px-4 py-3 text-slate-500">{{ $recurrences[$f->recurrence] ?? $f->recurrence }}</td>
                                <td class="px-4 py-3">
                                    <span class="rounded-full px-2.5 py-1 text-[11px] font-bold {{ $f->is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">{{ $f->is_active ? 'فعال' : 'غیرفعال' }}</span>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-12 text-center text-sm text-slate-400">شهریه‌ای ثبت نشده</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- ============ Invoice modal ============ --}}
    <div id="inv-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
        <div class="card w-full max-w-md animate-fade-in p-6">
            <h2 class="mb-4 text-sm font-extrabold text-primary">صورتحساب جدید</h2>
            <div class="space-y-4">
                <label class="block text-xs font-bold text-slate-500">عنوان<span class="text-red-500">*</span>
                    <input id="iv-title" class="input mt-1.5" placeholder="مثلاً شهریه مهر" />
                </label>
                <label class="block text-xs font-bold text-slate-500">دانش‌آموز<span class="text-red-500">*</span>
                    <select id="iv-student" class="input mt-1.5">
                        <option value="">انتخاب کنید</option>
                        @foreach (\App\Models\Student::with('user')->orderBy('id')->limit(200)->get() as $st)
                            <option value="{{ $st->id }}">{{ ($st->user->first_name ?? '').' '.($st->user->last_name ?? '') }} — {{ $st->student_id }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="grid grid-cols-2 gap-4">
                    <label class="block text-xs font-bold text-slate-500">مبلغ
                        <input id="iv-amount" type="number" class="input mt-1.5 num" value="1000000" />
                    </label>
                    <label class="block text-xs font-bold text-slate-500">سررسید
                        <input id="iv-due" type="date" class="input mt-1.5" />
                    </label>
                </div>
            </div>
            <div class="mt-6 flex justify-end gap-2 border-t border-slate-200/70 pt-4">
                <button class="btn-ghost" data-close="inv-modal">انصراف</button>
                <button id="iv-save" class="btn-primary">ثبت</button>
            </div>
        </div>
    </div>

    {{-- ============ Fee modal ============ --}}
    <div id="fee-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
        <div class="card w-full max-w-md animate-fade-in p-6">
            <h2 class="mb-4 text-sm font-extrabold text-primary">شهریه جدید</h2>
            <div class="space-y-4">
                <label class="block text-xs font-bold text-slate-500">عنوان<span class="text-red-500">*</span>
                    <input id="fe-title" class="input mt-1.5" />
                </label>
                <div class="grid grid-cols-2 gap-4">
                    <label class="block text-xs font-bold text-slate-500">مبلغ
                        <input id="fe-amount" type="number" class="input mt-1.5 num" value="2000000" />
                    </label>
                    <label class="block text-xs font-bold text-slate-500">دوره
                        <select id="fe-rec" class="input mt-1.5">
                            @foreach ($recurrences as $v => $l)
                                <option value="{{ $v }}">{{ $l }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <label class="block text-xs font-bold text-slate-500">کلاس
                    <select id="fe-class" class="input mt-1.5">
                        <option value="">همه کلاس‌ها</option>
                        @foreach (\App\Models\SchoolClass::orderBy('class_name')->get() as $c)
                            <option value="{{ $c->id }}">{{ $c->class_name }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <div class="mt-6 flex justify-end gap-2 border-t border-slate-200/70 pt-4">
                <button class="btn-ghost" data-close="fee-modal">انصراف</button>
                <button id="fe-save" class="btn-primary">ثبت</button>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
(function () {
    const token = document.querySelector('meta[name="web-token"]').content;
    const api = (path, opts = {}) => {
        opts.headers = Object.assign({ Authorization: 'Bearer ' + token }, opts.headers || {});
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
    const openModal = id => document.getElementById(id).classList.remove('hidden');
    const closeModal = id => document.getElementById(id).classList.add('hidden');
    document.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', () => closeModal(b.dataset.close)));
    document.querySelectorAll('#inv-modal, #fee-modal').forEach(m => m.addEventListener('click', e => { if (e.target === m) m.classList.add('hidden'); }));

    /* tabs */
    document.querySelectorAll('.fin-tab').forEach(t => t.addEventListener('click', () => {
        document.querySelectorAll('.fin-tab').forEach(x => x.className = 'fin-tab whitespace-nowrap rounded-lg px-4 py-2 text-sm font-bold transition-colors text-slate-500 hover:bg-slate-100');
        t.className = 'fin-tab whitespace-nowrap rounded-lg px-4 py-2 text-sm font-bold transition-colors bg-secondary text-white';
        document.querySelectorAll('.fin-pane').forEach(p => p.classList.add('hidden'));
        document.getElementById('tab-' + t.dataset.tab).classList.remove('hidden');
    }));

    /* invoice */
    document.getElementById('inv-new').addEventListener('click', () => openModal('inv-modal'));
    document.getElementById('iv-save').addEventListener('click', async () => {
        const title = document.getElementById('iv-title').value.trim();
        const studentId = document.getElementById('iv-student').value;
        if (!title) return alert('عنوان را وارد کنید');
        if (!studentId) return alert('دانش‌آموز را انتخاب کنید');
        const btn = document.getElementById('iv-save');
        btn.disabled = true;
        btn.textContent = 'در حال ثبت…';
        try {
            await api('/finance/invoices', {
                method: 'POST',
                body: {
                    title,
                    studentId: Number(studentId),
                    amount: Number(document.getElementById('iv-amount').value) || 0,
                    dueDate: document.getElementById('iv-due').value || null,
                },
            });
            alert('صورتحساب ثبت شد');
            closeModal('inv-modal');
            setTimeout(() => location.reload(), 400);
        } catch (e) {
            alert(e.message || 'خطا');
        } finally {
            btn.disabled = false;
            btn.textContent = 'ثبت';
        }
    });

    /* fee structure */
    document.getElementById('fee-new').addEventListener('click', () => openModal('fee-modal'));
    document.getElementById('fe-save').addEventListener('click', async () => {
        const title = document.getElementById('fe-title').value.trim();
        if (!title) return alert('عنوان را وارد کنید');
        const btn = document.getElementById('fe-save');
        btn.disabled = true;
        btn.textContent = 'در حال ثبت…';
        try {
            await api('/finance/fee-structures', {
                method: 'POST',
                body: {
                    title,
                    amount: Number(document.getElementById('fe-amount').value) || 0,
                    recurrence: document.getElementById('fe-rec').value,
                    classId: document.getElementById('fe-class').value ? Number(document.getElementById('fe-class').value) : null,
                },
            });
            alert('شهریه ثبت شد');
            closeModal('fee-modal');
            setTimeout(() => location.reload(), 400);
        } catch (e) {
            alert(e.message || 'خطا');
        } finally {
            btn.disabled = false;
            btn.textContent = 'ثبت';
        }
    });
})();
</script>
@endpush
