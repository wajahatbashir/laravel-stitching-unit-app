{{-- Helper under the Production log fields: shows the order's numbers and what to enter in "Pieces", so nobody has to guess.
     Needs $extra['orders'] (id => qty, delivered, stages) — embedded so it also works offline. --}}
<div x-data="logHelper(@js($extra['orders']), @js($extra['self']), @js($extra['stageNames']), @js([
        'ordered' => __('ordered'), 'delivered' => __('delivered'), 'remaining' => __('remaining'),
        'so_far' => __('finished :stage so far'), 'left' => __(':n pieces still to finish :stage'), 'none' => __('Every piece that is still with you has already finished :stage.'),
        'use' => __('Use :n'), 'how' => __('Enter how many pieces have just finished :stage. Pieces that were already delivered count as finished.'),
    ]))" x-cloak x-show="o" class="mt-4 rounded-xl bg-slate-50 p-4 text-sm ring-1 ring-slate-200">
    <p class="font-semibold" x-text="o && o.no"></p>
    <p class="mt-0.5 text-slate-600">
        <span x-text="o.qty + ' ' + t.ordered"></span> ·
        <span class="text-emerald-700" x-text="o.delivered + ' ' + t.delivered"></span> ·
        <strong x-text="remaining() + ' ' + t.remaining"></strong>
    </p>
    <p class="mt-2 text-slate-600" x-text="fill(t.how)"></p>
    <p class="mt-1 text-slate-600"><strong x-text="done() + ' / ' + o.qty"></strong> <span x-text="fill(t.so_far)"></span></p>
    <p class="mt-2" x-show="toFinish() > 0">
        <span class="font-semibold text-brand-800" x-text="fill(t.left, toFinish())"></span>
        <button type="button" class="btn btn-ghost btn-sm ms-2" @click="useIt()" x-text="t.use.replace(':n', toFinish())"></button>
    </p>
    <p class="mt-2 text-emerald-700" x-show="toFinish() <= 0" x-text="fill(t.none)"></p>
</div>
@once
@push('scripts')
<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('logHelper', (orders, self, names, t) => ({
        orders, self, names, t, o: null, stage: '',
        init() {
            const form = this.$root.closest('form');
            const sel = (n) => form.querySelector(`[name="${n}"]`);
            const read = () => { this.o = this.orders[sel('order_id').value] || null; this.stage = sel('stage').value; };
            form.addEventListener('change', read); form.addEventListener('input', read);
            read();
        },
        // pieces of this order that finished the chosen stage (not counting the entry being edited)
        done() {
            if (!this.o) return 0;
            let n = this.o.stages[this.stage] || 0;
            if (this.self && String(this.self.order_id) === String(this.o.id) && this.self.stage === this.stage) n -= this.self.qty;
            return Math.max(0, n);
        },
        remaining() { return Math.max(0, this.o.qty - this.o.delivered); },
        // delivered pieces have been through every stage
        toFinish() { return this.o ? Math.max(0, this.o.qty - Math.max(this.done(), this.o.delivered)) : 0; },
        fill(s, n) { return s.replace(':stage', this.names[this.stage] || '').replace(':n', n ?? ''); },
        useIt() { const q = this.$root.closest('form').querySelector('[name=qty]'); q.value = this.toFinish(); q.dispatchEvent(new Event('input', { bubbles: true })); },
    }));
});
</script>
@endpush
@endonce
