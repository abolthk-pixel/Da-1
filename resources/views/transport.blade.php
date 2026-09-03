@extends('layouts.app')

@section('title', 'سرویس مدرسه | مدرسان')

@php
    $role = \Illuminate\Support\Facades\Session::get('web_user.role') ?? 'admin';
    $canManage = in_array($role, ['admin']);
@endphp

@section('content')
    <div class="animate-fade-in space-y-4">
        <div class="mb-5">
            <h1 class="text-xl font-extrabold text-primary">سرویس مدرسه</h1>
            <p class="mt-1 text-sm text-slate-400 num">{{ number_format(count($buses), 0, '.', '') }} سرویس • {{ number_format(count($routes), 0, '.', '') }} مسیر • {{ number_format(count($drivers), 0, '.', '') }} راننده</p>
        </div>

        {{-- ============ Tabs ============ --}}
        <div class="mb-5 flex gap-1 overflow-x-auto rounded-xl border border-slate-200/70 bg-white/70 p-1 backdrop-blur-md">
            @foreach ([
                'buses' => 'سرویس‌ها',
                'drivers' => 'رانندگان',
                'routes' => 'مسیرها',
            ] as $key => $label)
                <button data-tab="{{ $key }}"
                    class="tr-tab whitespace-nowrap rounded-lg px-4 py-2 text-sm font-bold transition-colors {{ $loop->first ? 'bg-secondary text-white' : 'text-slate-500 hover:bg-slate-100' }}">{{ $label }}</button>
            @endforeach
        </div>

        {{-- ============ Tab: buses ============ --}}
        <div id="tab-buses" class="tr-pane space-y-4">
            @if ($canManage)
                <div class="mb-4 flex justify-end"><button id="bus-new" class="btn-primary">+ سرویس جدید</button></div>
            @endif
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @forelse ($buses as $b)
                    <div class="card p-5">
                        <div class="flex items-start justify-between">
                            <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-secondary/10 text-secondary">
                                <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3.5 7.5A2.5 2.5 0 0 1 6 5h12a2.5 2.5 0 0 1 2.5 2.5V16a2 2 0 0 1-2 2h-1v2h-2.5v-2h-6v2H6.5v-2h-1a2 2 0 0 1-2-2ZM6 13h12M6 13v-3h12v3M7.5 16.5h.01M16.5 16.5h.01"/></svg>
                            </span>
                            <span class="rounded-full px-2.5 py-1 text-[11px] font-bold {{ $b->status === 'active' ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">{{ $b->status === 'active' ? 'فعال' : 'غیرفعال' }}</span>
                        </div>
                        <b class="num mt-3 block text-sm font-extrabold text-primary">{{ $b->bus_number }}</b>
                        <p class="mt-0.5 text-[11px] text-slate-400">ظرفیت {{ $b->capacity ?? '—' }} نفر • پلاک: {{ $b->plate_number ?? '—' }}</p>
                    </div>
                @empty
                    <div class="card p-10 text-center text-sm text-slate-400 sm:col-span-2 lg:col-span-3">سرویسی ثبت نشده</div>
                @endforelse
            </div>
        </div>

        {{-- ============ Tab: drivers ============ --}}
        <div id="tab-drivers" class="tr-pane hidden space-y-4">
            @if ($canManage)
                <div class="mb-4 flex justify-end"><button id="drv-new" class="btn-primary">+ راننده جدید</button></div>
            @endif
            <div class="card scroll-thin overflow-x-auto">
                <table class="w-full min-w-[560px] text-right text-sm">
                    <thead>
                        <tr class="border-b border-slate-200/70 bg-surface-light text-right text-xs font-bold text-slate-400">
                            <th class="px-4 py-3">نام</th>
                            <th class="px-4 py-3">تلفن</th>
                            <th class="px-4 py-3">گواهینامه</th>
                            <th class="px-4 py-3">وضعیت</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($drivers as $d)
                            <tr>
                                <td class="px-4 py-3 font-bold text-primary">{{ $d->name }}</td>
                                <td class="num px-4 py-3 text-slate-500" dir="ltr">{{ $d->phone ?? '—' }}</td>
                                <td class="num px-4 py-3 text-slate-500">{{ $d->license_no ?? '—' }}</td>
                                <td class="px-4 py-3">
                                    <span class="rounded-full px-2.5 py-1 text-[11px] font-bold {{ ($d->status ?? 'active') === 'active' ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">فعال</span>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-12 text-center text-sm text-slate-400">راننده‌ای ثبت نشده</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- ============ Tab: routes ============ --}}
        <div id="tab-routes" class="tr-pane hidden space-y-4">
            @if ($canManage)
                <div class="mb-4 flex justify-end"><button id="route-new" class="btn-primary">+ مسیر جدید</button></div>
            @endif
            <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                @forelse ($routes as $r)
                    <div class="card overflow-hidden">
                        <div class="flex items-center justify-between border-b border-slate-200/70 p-4">
                            <b class="font-extrabold text-primary">{{ $r->name }}</b>
                            <span class="rounded-full px-2.5 py-1 text-[11px] font-bold {{ ($r->status ?? 'active') === 'active' ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">{{ ($r->status ?? 'active') === 'active' ? 'فعال' : 'غیرفعال' }}</span>
                        </div>
                        <div class="p-4">
                            <div class="mb-3 flex flex-wrap gap-2 text-[11px] text-slate-500">
                                @if ($r->bus)
                                    <span class="rounded-full bg-secondary/10 px-2.5 py-1 font-bold text-secondary">سرویس: {{ $r->bus->bus_number }}</span>
                                @endif
                                @if ($r->driver)
                                    <span class="rounded-full bg-accent/10 px-2.5 py-1 font-bold text-accent">راننده: {{ $r->driver->name }}</span>
                                @endif
                            </div>
                            <div class="space-y-1.5">
                                @forelse ($r->stops ?? [] as $i => $s)
                                    <div class="flex items-center gap-2 text-xs">
                                        <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-primary/8 text-[10px] font-bold text-primary">{{ number_format($i + 1, 0, '.', '') }}</span>
                                        <span class="text-slate-600">{{ $s->name }}</span>
                                        @if ($s->time)
                                            <span class="num mr-auto text-[10px] text-slate-400">{{ $s->time }}</span>
                                        @endif
                                    </div>
                                @empty
                                    <p class="text-xs text-slate-400">ایستگاهی ثبت نشده</p>
                                @endforelse
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="card p-10 text-center text-sm text-slate-400 lg:col-span-2">مسیری ثبت نشده</div>
                @endforelse
            </div>
        </div>
    </div>

    {{-- ============ Bus modal ============ --}}
    <div id="bus-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
        <div class="card w-full max-w-sm animate-fade-in p-6">
            <h2 class="mb-4 text-sm font-extrabold text-primary">سرویس جدید</h2>
            <div class="space-y-4">
                <label class="block text-xs font-bold text-slate-500">شماره سرویس<span class="text-red-500">*</span>
                    <input id="bu-number" class="input mt-1.5 num" />
                </label>
                <div class="grid grid-cols-2 gap-4">
                    <label class="block text-xs font-bold text-slate-500">ظرفیت
                        <input id="bu-cap" type="number" class="input mt-1.5 num" value="20" min="1" />
                    </label>
                    <label class="block text-xs font-bold text-slate-500">پلاک
                        <input id="bu-plate" class="input mt-1.5 num" />
                    </label>
                </div>
            </div>
            <div class="mt-6 flex justify-end gap-2 border-t border-slate-200/70 pt-4">
                <button class="btn-ghost" data-close="bus-modal">انصراف</button>
                <button id="bu-save" class="btn-primary">ثبت</button>
            </div>
        </div>
    </div>

    {{-- ============ Driver modal ============ --}}
    <div id="drv-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
        <div class="card w-full max-w-sm animate-fade-in p-6">
            <h2 class="mb-4 text-sm font-extrabold text-primary">راننده جدید</h2>
            <div class="space-y-4">
                <label class="block text-xs font-bold text-slate-500">نام<span class="text-red-500">*</span>
                    <input id="dr-name" class="input mt-1.5" />
                </label>
                <div class="grid grid-cols-2 gap-4">
                    <label class="block text-xs font-bold text-slate-500">تلفن
                        <input id="dr-phone" class="input mt-1.5 num" dir="ltr" />
                    </label>
                    <label class="block text-xs font-bold text-slate-500">گواهینامه
                        <input id="dr-lic" class="input mt-1.5 num" />
                    </label>
                </div>
            </div>
            <div class="mt-6 flex justify-end gap-2 border-t border-slate-200/70 pt-4">
                <button class="btn-ghost" data-close="drv-modal">انصراف</button>
                <button id="dr-save" class="btn-primary">ثبت</button>
            </div>
        </div>
    </div>

    {{-- ============ Route modal ============ --}}
    <div id="route-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
        <div class="card w-full max-w-sm animate-fade-in p-6">
            <h2 class="mb-4 text-sm font-extrabold text-primary">مسیر جدید</h2>
            <div class="space-y-4">
                <label class="block text-xs font-bold text-slate-500">نام مسیر<span class="text-red-500">*</span>
                    <input id="rt-name" class="input mt-1.5" />
                </label>
                <label class="block text-xs font-bold text-slate-500">سرویس
                    <select id="rt-bus" class="input mt-1.5">
                        <option value="">—</option>
                        @foreach ($buses as $b)
                            <option value="{{ $b->id }}">{{ $b->bus_number }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block text-xs font-bold text-slate-500">راننده
                    <select id="rt-driver" class="input mt-1.5">
                        <option value="">—</option>
                        @foreach ($drivers as $d)
                            <option value="{{ $d->id }}">{{ $d->name }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <div class="mt-6 flex justify-end gap-2 border-t border-slate-200/70 pt-4">
                <button class="btn-ghost" data-close="route-modal">انصراف</button>
                <button id="rt-save" class="btn-primary">ثبت</button>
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
    document.querySelectorAll('#bus-modal, #drv-modal, #route-modal').forEach(m => m.addEventListener('click', e => { if (e.target === m) m.classList.add('hidden'); }));

    /* tabs */
    document.querySelectorAll('.tr-tab').forEach(t => t.addEventListener('click', () => {
        document.querySelectorAll('.tr-tab').forEach(x => x.className = 'tr-tab whitespace-nowrap rounded-lg px-4 py-2 text-sm font-bold transition-colors text-slate-500 hover:bg-slate-100');
        t.className = 'tr-tab whitespace-nowrap rounded-lg px-4 py-2 text-sm font-bold transition-colors bg-secondary text-white';
        document.querySelectorAll('.tr-pane').forEach(p => p.classList.add('hidden'));
        document.getElementById('tab-' + t.dataset.tab).classList.remove('hidden');
    }));

    /* bus */
    const busNew = document.getElementById('bus-new');
    if (busNew) {
        busNew.addEventListener('click', () => { document.getElementById('bu-number').value = ''; document.getElementById('bu-cap').value = '20'; document.getElementById('bu-plate').value = ''; openModal('bus-modal'); });
        document.getElementById('bu-save').addEventListener('click', async () => {
            const busNumber = document.getElementById('bu-number').value.trim();
            if (!busNumber) return alert('شماره سرویس را وارد کنید');
            const btn = document.getElementById('bu-save');
            btn.disabled = true; btn.textContent = 'در حال ثبت…';
            try {
                await api('/transport/buses', { method: 'POST', body: { busNumber, capacity: Number(document.getElementById('bu-cap').value) || 20, plateNumber: document.getElementById('bu-plate').value.trim() } });
                alert('سرویس ثبت شد'); closeModal('bus-modal'); setTimeout(() => location.reload(), 400);
            } catch (e) { alert(e.message || 'خطا'); }
            finally { btn.disabled = false; btn.textContent = 'ثبت'; }
        });
    }

    /* driver */
    const drvNew = document.getElementById('drv-new');
    if (drvNew) {
        drvNew.addEventListener('click', () => { document.getElementById('dr-name').value = ''; document.getElementById('dr-phone').value = ''; document.getElementById('dr-lic').value = ''; openModal('drv-modal'); });
        document.getElementById('dr-save').addEventListener('click', async () => {
            const name = document.getElementById('dr-name').value.trim();
            if (!name) return alert('نام را وارد کنید');
            const btn = document.getElementById('dr-save');
            btn.disabled = true; btn.textContent = 'در حال ثبت…';
            try {
                await api('/transport/drivers', { method: 'POST', body: { name, phone: document.getElementById('dr-phone').value.trim(), licenseNo: document.getElementById('dr-lic').value.trim() } });
                alert('راننده ثبت شد'); closeModal('drv-modal'); setTimeout(() => location.reload(), 400);
            } catch (e) { alert(e.message || 'خطا'); }
            finally { btn.disabled = false; btn.textContent = 'ثبت'; }
        });
    }

    /* route */
    const routeNew = document.getElementById('route-new');
    if (routeNew) {
        routeNew.addEventListener('click', () => { document.getElementById('rt-name').value = ''; document.getElementById('rt-bus').value = ''; document.getElementById('rt-driver').value = ''; openModal('route-modal'); });
        document.getElementById('rt-save').addEventListener('click', async () => {
            const name = document.getElementById('rt-name').value.trim();
            if (!name) return alert('نام مسیر را وارد کنید');
            const btn = document.getElementById('rt-save');
            btn.disabled = true; btn.textContent = 'در حال ثبت…';
            try {
                await api('/transport/routes', { method: 'POST', body: {
                    name,
                    busId: document.getElementById('rt-bus').value ? Number(document.getElementById('rt-bus').value) : null,
                    driverId: document.getElementById('rt-driver').value ? Number(document.getElementById('rt-driver').value) : null,
                } });
                alert('مسیر ثبت شد'); closeModal('route-modal'); setTimeout(() => location.reload(), 400);
            } catch (e) { alert(e.message || 'خطا'); }
            finally { btn.disabled = false; btn.textContent = 'ثبت'; }
        });
    }
})();
</script>
@endpush
