<?php

namespace App\Http\Controllers;

use App\Exports\TableExport;
use App\Support\Finance;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * GET /money-log — every movement of "Money available" (bank + cash) with date, time entered and a running balance.
 * Built from the real records (payments, expenses, wages, transfers, investments), so the full history is there from the first entry.
 * Same people as the dashboard money card: Super Admin, Admin, or the "Cash, Bank & Investments" report permission.
 */
class MoneyLogController extends Controller
{
    /** choices for 'Show per page'; the first one is the default */
    public const PER_PAGE_OPTIONS = [50, 25, 100, 200, 500];

    public function __invoke(Request $r)
    {
        $u = $r->user();
        abort_unless($u->can('reports.cash') || $u->hasRole(['Super Admin', 'Admin']), 403);

        $account = in_array($r->query('account'), ['bank', 'cash'], true) ? $r->query('account') : 'all';
        $dir = in_array($r->query('dir'), ['in', 'out'], true) ? $r->query('dir') : null;
        $order = $r->query('order') === 'asc' ? 'asc' : 'desc';                       // newest first by default
        $per = in_array((int) $r->query('per'), self::PER_PAGE_OPTIONS, true) ? (int) $r->query('per') : self::PER_PAGE_OPTIONS[0];
        $q = mb_strtolower(trim((string) $r->query('q')));
        $from = $this->date($r->query('date_from'));
        $to = $this->date($r->query('date_to'));

        // running balance over ALL history (so the balance column is always the real balance at that moment), then filter what is shown
        $bal = 0.0;
        $opening = $closing = null;
        $rows = collect();
        foreach (Finance::moneyLog() as $m) {
            $delta = round($account === 'bank' ? $m['bank'] : ($account === 'cash' ? $m['cash'] : $m['bank'] + $m['cash']), 2);
            $relevant = $account === 'all' ? ($m['bank'] != 0.0 || $m['cash'] != 0.0) : $delta != 0.0;
            if (! $relevant) {
                continue;
            }
            if ($from && $opening === null && $m['date']->toDateString() >= $from) {
                $opening = $bal;
            }
            $bal = round($bal + $delta, 2);
            if (! $to || $m['date']->toDateString() <= $to) {
                $closing = $bal;
            }
            $inRange = (! $from || $m['date']->toDateString() >= $from) && (! $to || $m['date']->toDateString() <= $to);
            $moved = $m['transfer'] && $account === 'all';   // a move between the accounts: the total does not change
            if (! $inRange || ($dir === 'in' && ($moved || $delta <= 0)) || ($dir === 'out' && ($moved || $delta >= 0))) {
                continue;
            }
            if ($q !== '' && ! str_contains(mb_strtolower($m['desc']), $q)) {
                continue;
            }
            $rows->push($m + ['delta' => $delta, 'balance' => $bal, 'moved' => $moved]);
        }
        $opening = $from ? ($opening ?? $bal) : 0.0;     // nothing on/after "from": the balance simply stayed where it was
        $closing = $closing ?? $opening;

        $in = round($rows->where('moved', false)->where('delta', '>', 0)->sum('delta'), 2);
        $out = round(-$rows->where('moved', false)->where('delta', '<', 0)->sum('delta'), 2);
        $ordered = $order === 'asc' ? $rows->values() : $rows->reverse()->values();   // balances were worked out oldest-first, so they stay right either way

        if ($fmt = $r->query('export')) {
            return $this->export($ordered, $account, ['opening' => $opening, 'in' => $in, 'out' => $out, 'closing' => $closing], $fmt);
        }

        $page = LengthAwarePaginator::resolveCurrentPage();
        $paged = new LengthAwarePaginator($ordered->forPage($page, $per)->values(), $ordered->count(), $per, $page,
            ['path' => $r->url(), 'query' => $r->query()]);

        $cb = Finance::cashBank();

        return view('money.index', [
            'rows' => $paged, 'account' => $account, 'dir' => $dir, 'q' => $r->query('q'), 'from' => $from, 'to' => $to,
            'bank' => $cb['bank']['balance'], 'cash' => $cb['cash']['balance'], 'available' => round($cb['bank']['balance'] + $cb['cash']['balance'], 2),
            'sum' => ['opening' => $opening, 'in' => $in, 'out' => $out, 'closing' => $closing], 'count' => $ordered->count(),
            'order' => $order, 'per' => $per, 'perOptions' => collect(self::PER_PAGE_OPTIONS)->sort()->values()->all(),
            'filtered' => $from || $to || $dir || $q !== '' || $account !== 'all' || $order !== 'desc' || $per !== self::PER_PAGE_OPTIONS[0],
            'links' => $this->linkResolver($u),
        ]);
    }

    private function date($v): ?string
    {
        try {
            return $v ? Carbon::parse($v)->toDateString() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** url of the record behind a row, only when the signed-in user may open it */
    private function linkResolver($u): \Closure
    {
        return fn (?array $l) => $l && $u->can($l[0]) ? route($l[1], $l[2]) : null;
    }

    private function export($rows, string $account, array $sum, string $fmt)
    {
        $label = ['all' => __('Bank + cash'), 'bank' => __('Bank'), 'cash' => __('Cash in hand')][$account];
        $acc = fn ($m) => $m['moved'] ? ($m['bank'] < 0 ? __('Bank → Cash') : __('Cash → Bank')) : ($account === 'all' ? ($m['bank'] != 0.0 ? __('Bank') : __('Cash in hand')) : $label);
        $data = $rows->map(fn ($m) => [fmt_date($m['date']), $m['entered']->format('d M Y H:i'), $acc($m), $m['desc'],
            $m['delta'] > 0 ? $m['delta'] : '', $m['delta'] < 0 ? -$m['delta'] : '', $m['balance']])->all();

        return TableExport::respond(__('Money log').' — '.$label, [__('Date'), __('Entered'), __('Account'), __('Details'), __('Money in'), __('Money out'), __('Balance')], $data, $fmt,
            [__('Opening balance') => $sum['opening'], __('Total in') => $sum['in'], __('Total out') => $sum['out'], __('Closing balance') => $sum['closing']]);
    }
}
