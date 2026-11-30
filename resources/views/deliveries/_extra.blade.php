{{-- New Delivery: choosing an order fills "Pieces in this delivery" with what is waiting to go (finished pieces, else everything that remains),
     and a box shows the numbers with one-tap alternatives. Needs $extra['orders'] (id => qty, delivered, remaining, ready). --}}
<div x-data="deliveryHelper(@js($extra['orders']), @js($extra['editing']), @js([
        'ordered' => __('ordered'), 'delivered' => __('delivered'), 'remaining' => __('remaining'),
        'ready' => __(':n pieces are finished and ready to go'), 'none' => __('No piece has been finished yet — all :n remaining pieces are still in production.'),
        'use' => __('Use :n'), 'useReady' => __('Deliver the :n finished'), 'useAll' => __('Deliver all :n remaining'),
    ]))" x-cloak x-show="o" class="mt-4 rounded-xl bg-slate-50 p-4 text-sm ring-1 ring-slate-200">
    <p class="text-slate-600">
        <span x-text="o.qty + ' ' + t.ordered"></span> ·
        <span class="text-emerald-700" x-text="o.delivered + ' ' + t.delivered"></span> ·
        <strong x-text="o.remaining + ' ' + t.remaining"></strong>
    </p>
    <p class="mt-1 text-slate-600" x-show="o.ready > 0" x-text="t.ready.replace(':n', o.ready)"></p>
    <p class="mt-1 text-slate-600" x-show="o.ready <= 0 && o.remaining > 0" x-text="t.none.replace(':n', o.remaining)"></p>
    <p class="mt-2 flex flex-wrap gap-2" x-show="o.remaining > 0">
        <button type="button" class="btn btn-ghost btn-sm" x-show="o.ready > 0 && o.ready !== o.remaining" @click="set(o.ready)" x-text="t.useReady.replace(':n', o.ready)"></button>
        <button type="button" class="btn btn-ghost btn-sm" x-show="o.remaining > 0" @click="set(o.remaining)" x-text="t.useAll.replace(':n', o.remaining)"></button>
    </p>
</div>
@once
@push('scripts')
<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('deliveryHelper', (orders, editing, t) => ({
        orders, editing, t, o: null,
        init() {
            const form = this.$root.closest('form');
            const order = form.querySelector('[name=order_id]'), qty = form.querySelector('[name=qty]');
            this.o = this.orders[order.value] || null;
            // a new delivery for a pre-selected order with no pieces typed yet (e.g. opened from the board with ?qty= keeps its number)
            if (!this.editing && this.o && !qty.value) this.set(this.suggest());
            order.addEventListener('change', () => {
                this.o = this.orders[order.value] || null;
                if (!this.editing && this.o) this.set(this.suggest());
            });
        },
        // what is waiting to go: the finished pieces, otherwise everything that remains
        suggest() { return this.o.ready > 0 ? this.o.ready : this.o.remaining; },
        set(n) { const q = this.$root.closest('form').querySelector('[name=qty]'); q.value = n; q.dispatchEvent(new Event('input', { bubbles: true })); },
    }));
});
</script>
@endpush
@endonce
