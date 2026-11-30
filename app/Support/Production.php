<?php

namespace App\Support;

use App\Models\Delivery;
use App\Models\Order;
use App\Models\ProductionLog;
use App\Models\ProductionReject;

/** Production stages and per-order progress numbers. */
class Production
{
    /** key => [label, icon] — the pieces of an order move through these in order; "delivered" comes from deliveries. */
    public const STAGES = [
        'cutting' => 'Cutting',
        'stitching' => 'Stitching',
        'finishing' => 'Finishing',
        'quality' => 'Quality check',
        'packing' => 'Packing',
    ];

    /** Pieces may exceed the order quantity by this share (extra pieces, safety stock) before we refuse the entry. */
    public const TOLERANCE = 0.10;

    public static function keys(): array
    {
        return array_keys(self::STAGES);
    }

    public static function label(string $stage): string
    {
        return __(self::STAGES[$stage] ?? ucfirst($stage));
    }

    public static function options(): array
    {
        return collect(self::STAGES)->mapWithKeys(fn ($l, $k) => [$k => __($l)])->all();
    }

    /** Pieces that got through finishing, quality check or packing and are not delivered yet (capped at what is left of the order). */
    public static function ready(int $qty, array $stages, int $delivered): int
    {
        $finished = max($stages['finishing'] ?? 0, $stages['quality'] ?? 0, $stages['packing'] ?? 0);

        return min(max(0, $qty - $delivered), max(0, $finished - $delivered));
    }

    public static function cap(Order $o): int
    {
        return (int) floor($o->qty * (1 + self::TOLERANCE));
    }

    /**
     * Everything the board / order page needs: pieces done per stage, rejects, rework, delivered, where the unfinished pieces are.
     *
     * `current` = the furthest stage that pieces NOT yet delivered have reached (null = nothing started / everything logged is delivered).
     * Example: 32 pcs, cutting 32, packing 18, 18 delivered → the 14 left are only cut, so current = cutting.
     * `reached` = the furthest stage any piece ever reached.
     * `remaining` = ordered − delivered; `with_us` = where those remaining pieces are right now (bucket => pieces: 'new' = not cut yet, then
     * one bucket per stage = pieces whose furthest finished stage it is). Example: 32 ordered, cutting 32, 18 delivered → remaining 14, with_us cutting 14.
     * `ready` = pieces that finished finishing / quality / packing but are not delivered yet (what to put on the next challan).
     * `percent` = how far through the 5 stages the whole order is (delivered pieces count as done at every stage).
     *
     * @return array{qty:int, stages:array<string,int>, rejected:int, rework:int, delivered:int, remaining:int, with_us:array<string,int>, current:?string, reached:?string, ready:int, percent:int}
     */
    public static function summary(Order $o): array
    {
        $by = ProductionLog::where('order_id', $o->id)->selectRaw('stage, SUM(qty) s')->groupBy('stage')->pluck('s', 'stage');
        $delivered = (int) Delivery::where('order_id', $o->id)->sum('qty');
        $stages = [];
        $current = $reached = null;
        foreach (self::keys() as $k) {
            $stages[$k] = (int) ($by[$k] ?? 0);
            if ($stages[$k] > 0) {
                $reached = $k;
            }
            if ($stages[$k] - $delivered > 0) {   // some pieces at this stage are still with us
                $current = $k;
            }
        }
        $rej = ProductionReject::where('order_id', $o->id)->selectRaw('kind, SUM(qty) s')->groupBy('kind')->pluck('s', 'kind');
        $qty = (int) $o->qty;
        $remaining = max(0, $qty - $delivered);

        // pieces still with us that have finished at least stage k: pieces logged at a LATER stage must have passed this one too
        // (stages may be skipped when logging), so work from the last stage backwards
        $keys = self::keys();
        $atLeast = [];
        $next = 0;
        foreach (array_reverse($keys) as $k) {
            $next = $atLeast[$k] = max($next, min($remaining, max(0, $stages[$k] - $delivered)));
        }
        $withUs = ['new' => $remaining - $atLeast[$keys[0]]];
        foreach ($keys as $i => $k) {
            $withUs[$k] = $atLeast[$k] - ($atLeast[$keys[$i + 1] ?? ''] ?? 0);
        }

        // overall progress: every delivered piece has been through all stages
        $done = 0;
        foreach ($keys as $k) {
            $done += min($qty, max($stages[$k], $delivered));
        }

        return [
            'qty' => (int) $o->qty,
            'stages' => $stages,
            'rejected' => (int) ($rej['reject'] ?? 0),
            'rework' => (int) ($rej['rework'] ?? 0),
            'delivered' => $delivered,
            'current' => $current,
            'reached' => $reached,
            'remaining' => $remaining,
            'with_us' => $withUs,
            'ready' => self::ready($qty, $stages, $delivered),
            'percent' => $qty > 0 ? (int) min(100, round($done / (count($keys) * $qty) * 100)) : 0,
        ];
    }
}
