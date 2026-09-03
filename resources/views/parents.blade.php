@extends('layouts.app')

@section('title', 'والدین | مدرسان')

@php
    $apptStatus = [
        'requested' => ['درخواست‌شده', 'bg-amber-100 text-amber-700'],
        'confirmed' => ['تأییدشده', 'bg-emerald-100 text-emerald-700'],
        'cancelled' => ['لغوشده', 'bg-red-100 text-red-700'],
        'completed' => ['انجام‌شده', 'bg-slate-100 text-slate-600'],
    ];
@endphp

@section('content')
    <div class="animate-fade-in space-y-4">
        <div class="mb-5">
            <h1 class="text-xl font-extrabold text-primary">والدین</h1>
            <p class="mt-1 text-sm text-slate-400 num">{{ number_format(count($parents), 0, '.', '') }} والد ثبت‌شده</p>
        </div>

        <div class="card overflow-hidden">
            <div class="border-b border-slate-200/70 p-4">
                <input type="text" id="par-search" placeholder="جست‌وجوی والد…" class="input !w-72 max-w-full" />
            </div>
            <div class="scroll-thin overflow-x-auto">
                <table class="w-full min-w-[720px] text-right text-sm">
                    <thead>
                        <tr class="border-b border-slate-200/70 bg-surface-light text-right text-xs font-bold text-slate-400">
                            <th class="px-4 py-3">والد</th>
                            <th class="px-4 py-3">فرزندان</th>
                            <th class="px-4 py-3">ایمیل</th>
                            <th class="px-4 py-3">تلفن</th>
                        </tr>
                    </thead>
                    <tbody id="par-tbody" class="divide-y divide-slate-100">
                        @forelse ($parents as $p)
                            <tr data-par-name="{{ ($p->first_name ?? '').' '.($p->last_name ?? '') }}">
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-2.5">
                                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-accent/10 text-xs font-extrabold text-accent">{{ mb_substr($p->first_name ?? '?', 0, 1) }}</span>
                                        <span class="font-bold text-primary">{{ ($p->first_name ?? '').' '.($p->last_name ?? '') }}</span>
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap gap-1">
                                        @forelse ($p->students as $st)
                                            <span class="rounded-full bg-primary/8 px-2 py-0.5 text-[11px] font-bold text-primary">{{ ($st->user->first_name ?? '').' '.($st->user->last_name ?? '') }} — {{ $st->klass->class_name ?? '' }}</span>
                                        @empty
                                            <span class="text-xs text-slate-400">—</span>
                                        @endforelse
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-slate-500" dir="ltr">{{ $p->email ?? '—' }}</td>
                                <td class="num px-4 py-3 text-slate-500">{{ $p->phone ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-12 text-center text-sm text-slate-400">والدی ثبت نشده</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card overflow-hidden">
            <div class="flex items-center justify-between border-b border-slate-200/70 p-4">
                <h2 class="font-extrabold text-primary">درخواست‌های ملاقات</h2>
                <button id="appt-new" class="btn-primary !px-3 !py-1.5 text-xs">+ ملاقات جدید</button>
            </div>
            <div class="scroll-thin overflow-x-auto">
                <table class="w-full min-w-[640px] text-right text-sm">
                    <thead>
                        <tr class="border-b border-slate-200/70 bg-surface-light text-right text-xs font-bold text-slate-400">
                            <th class="px-4 py-3">والد</th>
                            <th class="px-4 py-3">دانش‌آموز</th>
                            <th class="px-4 py-3">موضوع</th>
                            <th class="px-4 py-3">زمان</th>
                            <th class="px-4 py-3">وضعیت</th>
                            <th class="px-4 py-3">عملیات</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($appointments as $a)
                            @php $st = $apptStatus[$a->status] ?? $apptStatus['requested']; @endphp
                            <tr>
                                <td class="px-4 py-3 font-bold text-primary">{{ ($a->parent->first_name ?? '').' '.($a->parent->last_name ?? '') }}</td>
                                <td class="px-4 py-3">{{ ($a->student->user->first_name ?? '').' '.($a->student->user->last_name ?? '') }}</td>
                                <td class="px-4 py-3 text-slate-500">{{ $a->reason ?? '—' }}</td>
                                <td class="num px-4 py-3 text-xs text-slate-500">{{ $a->scheduled_at ? \Carbon\Carbon::parse($a->scheduled_at)->format('Y/m/d H:i') : '—' }}</td>
                                <td class="px-4 py-3"><span class="rounded-full px-2.5 py-1 text-[11px] font-bold {{ $st[1] }}">{{ $st[0] }}</span></td>
                                <td class="px-4 py-3">
                                    @if ($a->status === 'requested')
                                        <button data-appt-confirm="{{ $a->id }}" class="rounded-lg border border-slate-200 px-2 py-1 text-[11px] font-bold text-emerald-600 transition-colors hover:border-emerald-400">تأیید</button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-12 text-center text-sm text-slate-400">درخواستی ثبت نشده</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- ============ Appointment modal ============ --}}
    <div id="appt-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
        <div class="card w-full max-w-md animate-fade-in p-6">
            <h2 class="mb-4 text-sm font-extrabold text-primary">ملاقات جدید</h2>
            <div class="space-y-4">
                <label class="block text-xs font-bold text-slate-500">والد<span class="text-red-500">*</span>
                    <select id="ap-parent" class="input mt-1.5">
                        <option value="">انتخاب کنید</option>
                        @foreach ($parents as $p)
                            <option value="{{ $p->id }}">{{ ($p->first_name ?? '').' '.($p->last_name ?? '') }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block text-xs font-bold text-slate-500">دانش‌آموز
                    <select id="ap-student" class="input mt-1.5">
                        <option value="">انتخاب کنید</option>
                        @foreach (\App\Models\Student::with('user')->get() as $st)
                            <option value="{{ $st->id }}">{{ ($st->user->first_name ?? '').' '.($st->user->last_name ?? '') }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block text-xs font-bold text-slate-500">موضوع
                    <input id="ap-reason" class="input mt-1.5" placeholder="دلیل ملاقات" />
                </label>
                <label class="block text-xs font-bold text-slate-500">زمان
                    <input id="ap-time" type="datetime-local" class="input mt-1.5" />
                </label>
            </div>
            <div class="mt-6 flex justify-end gap-2 border-t border-slate-200/70 pt-4">
                <button class="btn-ghost" data-close="appt-modal">انصراف</button>
                <button id="ap-save" class="btn-primary">ثبت</button>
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
    document.getElementById('appt-modal').addEventListener('click', e => { if (e.target === document.getElementById('appt-modal')) closeModal('appt-modal'); });

    /* search */
    const search = document.getElementById('par-search');
    if (search) search.addEventListener('input', () => {
        const q = search.value.trim();
        document.querySelectorAll('#par-tbody tr').forEach(tr => {
            tr.style.display = !q || (tr.dataset.parName || '').includes(q) ? '' : 'none';
        });
    });

    /* confirm appointment */
    document.querySelectorAll('[data-appt-confirm]').forEach(b => b.addEventListener('click', async () => {
        try {
            await api('/parents/appointments/' + b.dataset.apptConfirm, { method: 'PUT', body: { status: 'confirmed' } });
            alert('ملاقات تأیید شد');
            location.reload();
        } catch (e) {
            alert(e.message || 'خطا');
        }
    }));

    /* create appointment */
    document.getElementById('appt-new').addEventListener('click', () => openModal('appt-modal'));
    document.getElementById('ap-save').addEventListener('click', async () => {
        const parentId = document.getElementById('ap-parent').value;
        if (!parentId) return alert('والد را انتخاب کنید');
        const btn = document.getElementById('ap-save');
        btn.disabled = true;
        btn.textContent = 'در حال ثبت…';
        try {
            await api('/parents/appointments', {
                method: 'POST',
                body: {
                    parentId: Number(parentId),
                    studentId: document.getElementById('ap-student').value ? Number(document.getElementById('ap-student').value) : null,
                    reason: document.getElementById('ap-reason').value.trim(),
                    scheduledAt: document.getElementById('ap-time').value || null,
                },
            });
            alert('ملاقات ثبت شد');
            closeModal('appt-modal');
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
