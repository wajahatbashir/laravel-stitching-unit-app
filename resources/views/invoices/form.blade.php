@extends('layouts.app')
@section('title', $title)
@section('content')
@php
    $m = $model;
    $items = old('items', $extra['items']) ?: [['description' => '', 'qty' => 1, 'rate' => 0]];
    $F = collect($fields)->keyBy('name');
@endphp
<form method="POST" action="{{ $action }}" class="mx-auto max-w-4xl"
      x-data="invoiceForm({{ \Illuminate\Support\Js::from([
          'items' => array_values($items), 'orders' => $extra['orders'], 'autoLines' => ! $m,
          'discount' => old('discount', $m?->discount ?? 0), 'tax' => old('tax', $m?->tax ?? 0),
          'customer' => (string) old('customer_id', $m?->customer_id ?? request('customer_id')),
          'picked' => array_map('strval', old('order_ids', $m ? $extra['pickedOrders'] : array_filter([request('order_id')]))),
          'advances' => $extra['advances'], 'paid' => $extra['paidAlready'],
          'useAdv' => (bool) old('apply_advance'), 'advAmount' => old('advance_amount', ''),
      ]) }})" @change="onChange($event)"
      @if ($offline) data-offline data-after="{{ route('invoices.index', [], false) }}" data-label="{{ __('Invoice') }}" @endif>
    @csrf
    @if ($m) @method('PUT') @endif
    @if ($offline)<input type="hidden" name="uuid" value="{{ (string) \Illuminate\Support\Str::uuid() }}">@endif
    @if ($errors->any())<div class="mb-4 rounded-xl bg-rose-50 p-3 text-sm text-rose-800 ring-1 ring-rose-200">@foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>@endif

    <div class="card p-4 md:p-6">
        <div class="grid gap-4 md:grid-cols-2">
            <x-field :f="$F['number']" :model="$m" />
            <x-field :f="$F['date']" :model="$m" />
            <x-field :f="$F['customer_id']" :model="$m" />
            {{-- Orders on this invoice: tick one or several of the customer's orders; each ticked order adds its invoice line --}}
            <div class="md:col-span-2">
                <label class="label">{{ __('Orders on this invoice (optional)') }}</label>
                <div class="max-h-56 divide-y divide-slate-100 overflow-y-auto rounded-xl ring-1 ring-slate-200" x-show="orderList().length">
                    <template x-for="o in orderList()" :key="o.id">
                        <label class="flex min-h-11 cursor-pointer items-center gap-3 px-3 py-2 text-sm hover:bg-brand-50/50" :class="picked.includes(String(o.id)) && 'bg-brand-50'">
                            <input type="checkbox" class="h-5 w-5 rounded border-slate-300 text-brand-700 focus:ring-brand-500" :checked="picked.includes(String(o.id))" @change="toggleOrder(o.id)">
                            <span class="min-w-0 flex-1" x-text="orderLabel(o)"></span>
                            <button type="button" class="shrink-0 text-xs font-semibold text-brand-700 underline" x-show="!autoLines && picked.includes(String(o.id)) && !initialPicked.includes(String(o.id)) && !hasLine(o.id)" @click.prevent="addOrderLine(o.id)">＋ {{ __('add its line') }}</button>
                            <span class="shrink-0 text-xs tabular-nums text-slate-500" x-text="o.qty + ' {{ __('pcs') }}'"></span>
                        </label>
                    </template>
                </div>
                <template x-for="id in picked" :key="'h' + id"><input type="hidden" name="order_ids[]" :value="id"></template>
                <p class="mt-1 text-xs text-slate-500" x-show="!customer">{{ __('Pick a customer to see only their orders') }}</p>
                <p class="mt-1 text-xs text-slate-500" x-show="customer && !orderList().length">{{ __('This customer has no orders yet.') }}</p>
                <p class="mt-1 text-xs text-slate-500" x-show="orderList().length">{{ $m ? __('Ticking links the order to this invoice. Your existing lines stay as they are; use “add its line” to add one for an order.') : __('Billing several orders in one invoice? Tick them all — every ticked order adds its line below (unticking removes it). You can edit the lines or add your own.') }}</p>
                @error('order_ids')<p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>@enderror
                @error('order_id')<p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>@enderror
            </div>
            <x-field :f="$F['due_date']" :model="$m" />
        </div>

        <h3 class="mb-2 mt-6 font-semibold">{{ __('Items') }}</h3>
        <div class="space-y-3">
            <template x-for="(it, i) in items" :key="i">
                <div class="grid grid-cols-12 items-end gap-2 rounded-xl bg-slate-50 p-3">
                    <div class="col-span-12 md:col-span-6"><label class="label">{{ __('Description') }}</label><input :name="`items[${i}][description]`" x-model="it.description" class="input" required></div>
                    <div class="col-span-4 md:col-span-2"><label class="label">{{ __('Qty') }}</label><input type="number" step="0.01" :name="`items[${i}][qty]`" x-model="it.qty" class="input" required></div>
                    <div class="col-span-5 md:col-span-2"><label class="label">{{ __('Rate') }}</label><input type="number" step="0.01" :name="`items[${i}][rate]`" x-model="it.rate" class="input" required></div>
                    <div class="col-span-3 flex items-center justify-between gap-1 md:col-span-2">
                        <span class="text-sm font-semibold tabular-nums" x-text="fmt(it.qty * it.rate)"></span>
                        <button type="button" class="btn btn-danger btn-sm" @click="items.splice(i, 1)" x-show="items.length > 1">✕</button>
                    </div>
                </div>
            </template>
        </div>
        <button type="button" class="btn btn-ghost btn-sm mt-3" @click="items.push({description: '', qty: 1, rate: 0})"><x-icon name="plus" class="h-4 w-4" />{{ __('Add line') }}</button>

        <div class="mt-6 grid gap-4 md:grid-cols-2">
            <div class="space-y-4">
                <div><label class="label">{{ __('Discount') }}</label><input type="number" step="0.01" name="discount" x-model="discount" class="input"></div>
                <div><label class="label">{{ __('Tax') }}</label><input type="number" step="0.01" name="tax" x-model="tax" class="input"></div>
            </div>
            <div class="rounded-xl bg-brand-50 p-4 text-end">
                <p class="text-sm text-slate-500">{{ __('Subtotal') }}: <span class="tabular-nums" x-text="fmt(subtotal())"></span></p>
                <p class="mt-1 text-xs text-slate-500">{{ __('Total') }}</p>
                <p class="text-3xl font-bold text-brand-800 tabular-nums" x-text="fmt(total())"></p>
                <template x-if="adv() > 0">
                    <div class="mt-2 border-t border-brand-200 pt-2 text-sm">
                        <p class="text-emerald-700">{{ __('Advance deducted') }}: <span class="font-semibold tabular-nums" x-text="'− ' + fmt(adv())"></span></p>
                        <p class="font-semibold text-rose-700">{{ __('Balance due') }}: <span class="tabular-nums" x-text="fmt(Math.max(0, due() - adv()))"></span></p>
                    </div>
                </template>
            </div>
            {{-- Customer advance: only shown when the chosen customer has unused advance money --}}
            <div class="rounded-xl border border-gold-400/60 bg-gold-400/10 p-4 md:col-span-2" x-show="avail() > 0" x-cloak>
                <label class="flex items-start gap-3">
                    <input type="checkbox" name="apply_advance" value="1" x-model="useAdv" @change="toggleAdv()" class="mt-0.5 h-5 w-5 rounded border-slate-300 text-brand-700 focus:ring-brand-500">
                    <span>
                        <span class="font-semibold">{{ __('Deduct customer advance from this invoice') }}</span><br>
                        <span class="text-sm text-slate-600">{{ __('Advance available') }}: <b class="tabular-nums" x-text="fmt(avail())"></b></span>
                    </span>
                </label>
                <div class="mt-3 max-w-xs" x-show="useAdv" x-cloak>
                    <label class="label" for="advance_amount">{{ __('Advance amount to deduct') }}</label>
                    <input id="advance_amount" type="number" step="0.01" min="0" inputmode="decimal" name="advance_amount" x-model="advAmount" :max="maxApply()" :disabled="!useAdv" class="input font-bold">
                    <p class="mt-1 text-xs text-slate-500">{{ __('Up to') }} <span x-text="fmt(maxApply())"></span> — {{ __('the rest of the advance stays available for other invoices.') }}</p>
                </div>
                @error('advance_amount')<p class="mt-2 text-sm font-medium text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div class="md:col-span-2"><x-field :f="$F['notes']" :model="$m" /></div>
        </div>
    </div>

    <div class="mt-4">@include('crud._period_override', ['model' => $m])</div>

    <div class="sticky bottom-20 z-10 mt-4 flex gap-2 md:static">
        <button type="submit" class="btn btn-primary flex-1 md:flex-none">{{ __('Save invoice') }}</button>
        <a href="{{ route('invoices.index') }}" class="btn btn-ghost">{{ __('Cancel') }}</a>
    </div>
</form>
@push('scripts')
<script>
function invoiceForm(init) {
    return {
        ...init,
        initialPicked: [...(init.picked || [])],   // orders already linked when the page opened (their lines exist)
        init() {
            // arriving with ?order_id= on a NEW invoice: add that order's line straight away
            if (this.autoLines && !this.items.some(i => i.description) && this.picked.length) { const ids = [...this.picked]; this.picked = []; ids.forEach(id => this.tick(id)); }
        },
        fmt: (n) => new Intl.NumberFormat(undefined, { minimumFractionDigits: 2 }).format(n || 0),
        subtotal() { return this.items.reduce((s, i) => s + (parseFloat(i.qty) || 0) * (parseFloat(i.rate) || 0), 0); },
        total() { return this.subtotal() - (parseFloat(this.discount) || 0) + (parseFloat(this.tax) || 0); },
        // --- customer advance ---
        avail() { return parseFloat(this.advances[this.customer]) || 0; },
        due() { return Math.max(0, this.total() - (parseFloat(this.paid) || 0)); },
        maxApply() { return Math.min(this.avail(), this.due()); },
        adv() { return this.useAdv ? Math.min(parseFloat(this.advAmount) || 0, this.maxApply()) : 0; },
        toggleAdv() { if (this.useAdv && !this.advAmount) this.advAmount = this.maxApply().toFixed(2); },
        onChange(e) {
            if (e.target.name === 'customer_id') {
                this.customer = e.target.value;
                if (this.useAdv) this.advAmount = this.maxApply().toFixed(2);
                // orders of another customer cannot stay ticked (and neither can the lines they added)
                [...this.picked].forEach(id => {
                    const o = this.orders[id];
                    if (o && String(o.customer_id) !== String(this.customer)) this.untick(id);
                });
            }
        },
        orderList() {
            return Object.values(this.orders)
                .filter(o => !this.customer || String(o.customer_id) === String(this.customer))
                .sort((a, b) => String(a.order_no).localeCompare(String(b.order_no)));
        },
        orderLabel(o) {
            return [o.order_no, !this.customer ? o.customer : '', o.collection_name].filter(Boolean).join(' · ');
        },
        // New invoice: ticking an order adds its invoice line (tagged, so unticking removes exactly that line) and the first ticked order fills the customer.
        // Editing: ticking only links the order — the lines you already have stay; "add its line" adds one on request.
        toggleOrder(id) { this.picked.includes(String(id)) ? this.untick(String(id)) : this.tick(String(id)); },
        tick(id) {
            id = String(id);
            const o = this.orders[id];
            if (!o || this.picked.includes(id)) return;
            this.picked.push(id);
            if (this.autoLines) this.addOrderLine(id);
            const sel = document.querySelector('[name=customer_id]');
            if (sel && !sel.value) { sel.value = o.customer_id; sel.dispatchEvent(new Event('change', { bubbles: true })); }
        },
        hasLine(id) { return this.items.some(i => i.from === String(id)); },
        // one invoice line per price line of the order (an order with a single price = one line)
        addOrderLine(id) {
            id = String(id);
            const o = this.orders[id];
            if (!o || this.hasLine(id)) return;
            const base = ['Stitching', o.collection_name, o.fabric_name, `(${o.order_no})`].filter(Boolean).join(' – ');
            const rows = o.items && o.items.length ? o.items : [{ description: '', qty: o.qty, rate: o.rate }];
            rows.forEach(r => {
                const line = { description: r.description ? `${base} – ${r.description}` : base, qty: r.qty, rate: r.rate, from: id };
                if (this.items.length === 1 && !this.items[0].description && !this.items[0].from) this.items[0] = line; else this.items.push(line);
            });
        },
        untick(id) {
            id = String(id);
            this.picked = this.picked.filter(x => x !== id);
            const left = this.items.filter(i => i.from !== id);
            this.items = left.length ? left : [{ description: '', qty: 1, rate: 0 }];
        },
    };
}
</script>
@endpush
@endsection
