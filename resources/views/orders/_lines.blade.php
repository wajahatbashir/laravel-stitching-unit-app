{{-- Pieces & prices of an order: one or several lines (pieces × rate). The order's total pieces and amount are the sums;
     a single-price order is simply one line. Params: $model (the order being edited, or null). --}}
@php
    $lines = old('lines');
    if (! $lines) {
        $lines = $model && $model->items->isNotEmpty()
            ? $model->items->map(fn ($i) => ['description' => $i->description, 'qty' => $i->qty, 'rate' => (float) $i->rate])->all()
            // an order from before price lines: its one qty, with the rate that reproduces its saved total
            : [['description' => '', 'qty' => $model?->qty ?: '', 'rate' => $model && $model->qty ? round((float) $model->amount / $model->qty, 2) : '']];
    }
@endphp
<div class="rounded-xl bg-slate-50 p-4 ring-1 ring-slate-200" x-data="orderLines(@js(array_values($lines)))">
    <div class="mb-2 flex items-center justify-between gap-2">
        <div>
            <p class="font-semibold">{{ __('Pieces & prices') }} <span class="text-rose-600">*</span></p>
            <p class="text-xs text-slate-500">{{ __('Same price for every piece? One line is enough. Some pieces cost more (e.g. with lining)? Add a line for them.') }}</p>
        </div>
        <button type="button" class="btn btn-ghost btn-sm shrink-0" @click="add()">＋ {{ __('Add price line') }}</button>
    </div>
    <div class="space-y-2">
        <template x-for="(l, i) in lines" :key="i">
            <div class="grid grid-cols-12 items-end gap-2 rounded-lg bg-white p-2 ring-1 ring-slate-200">
                <div class="col-span-12 md:col-span-4"><label class="label">{{ __('Description') }}</label>
                    <input :name="`lines[${i}][description]`" x-model="l.description" maxlength="120" class="input" placeholder="{{ __('e.g. Normal / With lining') }}"></div>
                <div class="col-span-4 md:col-span-2"><label class="label">{{ __('Pieces') }} <span class="text-rose-600">*</span></label>
                    <input type="number" min="1" inputmode="numeric" :name="`lines[${i}][qty]`" x-model="l.qty" class="input font-bold" required></div>
                <div class="col-span-4 md:col-span-3"><label class="label">{{ __('Rate per piece') }}</label>
                    <input type="number" step="0.01" min="0" inputmode="decimal" :name="`lines[${i}][rate]`" x-model="l.rate" class="input"></div>
                <div class="col-span-4 flex items-center justify-between gap-1 md:col-span-3">
                    <span class="text-sm font-semibold tabular-nums" x-text="fmt(amount(l))"></span>
                    <button type="button" class="btn btn-danger btn-sm" @click="lines.splice(i, 1)" x-show="lines.length > 1">✕</button>
                </div>
            </div>
        </template>
    </div>
    <p class="mt-3 text-end text-sm text-slate-600">
        <strong class="tabular-nums" x-text="pieces()"></strong> {{ __('pieces') }} ·
        {{ __('Total') }} <strong class="tabular-nums" x-text="fmt(total())"></strong>
        <span x-show="lines.length > 1 && pieces() > 0"> · {{ __('average') }} <span class="tabular-nums" x-text="fmt(total() / pieces())"></span> {{ __('per piece') }}</span>
    </p>
    @error('lines')<p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>@enderror
    @foreach ($errors->get('lines.*') as $msgs)@foreach ($msgs as $m)<p class="mt-1 text-xs font-medium text-rose-600">{{ $m }}</p>@endforeach @endforeach
</div>
@once
@push('scripts')
<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('orderLines', (lines) => ({
        lines,
        fmt: (n) => new Intl.NumberFormat(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(n || 0),
        amount(l) { return (parseFloat(l.qty) || 0) * (parseFloat(l.rate) || 0); },
        pieces() { return this.lines.reduce((t, l) => t + (parseInt(l.qty) || 0), 0); },
        total() { return this.lines.reduce((t, l) => t + this.amount(l), 0); },
        add() { this.lines.push({ description: '', qty: '', rate: this.lines.length ? this.lines[this.lines.length - 1].rate : '' }); },
    }));
});
</script>
@endpush
@endonce
