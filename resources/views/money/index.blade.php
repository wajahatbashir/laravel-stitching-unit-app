@extends('layouts.app')
@section('title', __('Money log'))
@section('actions')
    <div class="relative" x-data="{ o: false }" @click.outside="o = false" @keydown.escape.window="o = false">
        <button type="button" class="btn btn-ghost btn-sm" @click="o = !o"><x-icon name="download" class="h-4 w-4" />{{ __('Export') }}<x-icon name="chevron" class="h-3.5 w-3.5" /></button>
        <div x-show="o" x-cloak x-transition.opacity class="absolute end-0 z-20 mt-2 w-40 rounded-2xl bg-white p-1.5 shadow-2xl ring-1 ring-slate-200">
            <a href="{{ request()->fullUrlWithQuery(['export' => 'xlsx']) }}" class="nav-link !py-2">Excel (.xlsx)</a>
            <a href="{{ request()->fullUrlWithQuery(['export' => 'pdf']) }}" class="nav-link !py-2">PDF</a>
        </div>
    </div>
@endsection
@section('content')
@php
    $tone = fn ($v) => $v < 0 ? 'text-rose-700' : 'text-slate-900';
    $accountLabel = ['all' => __('Bank + cash'), 'bank' => __('Bank'), 'cash' => __('Cash in hand')];
    $enteredText = fn ($m) => $m['entered']->toDateString() === $m['date']->toDateString() ? $m['entered']->format('H:i') : $m['entered']->format('d M, H:i');
    $acc = fn ($m) => $m['moved'] ? ($m['bank'] < 0 ? __('Bank → Cash') : __('Cash → Bank')) : ($account === 'all' ? ($m['bank'] != 0.0 ? __('Bank') : __('Cash in hand')) : $accountLabel[$account]);
@endphp
<div class="space-y-4">
    {{-- where the money is right now (same figures as the dashboard) --}}
    <div class="grid grid-cols-3 gap-3">
        <div class="stat"><p class="text-xs text-slate-500">{{ __('Money available') }}</p><p class="mt-1 whitespace-nowrap text-sm font-bold tabular-nums sm:text-xl {{ $tone($available) }}">{{ money($available) }}</p></div>
        <div class="stat"><p class="text-xs text-slate-500">{{ __('Bank') }}</p><p class="mt-1 whitespace-nowrap text-sm font-bold tabular-nums sm:text-xl {{ $tone($bank) }}">{{ money($bank) }}</p></div>
        <div class="stat"><p class="text-xs text-slate-500">{{ __('Cash in hand') }}</p><p class="mt-1 whitespace-nowrap text-sm font-bold tabular-nums sm:text-xl {{ $tone($cash) }}">{{ money($cash) }}</p></div>
    </div>
    @if ($cash < -0.004)
        <p class="rounded-xl bg-amber-50 p-3 text-sm text-amber-800 ring-1 ring-amber-200">{{ __('Cash in hand is below zero: cash was spent that was never recorded as taken out of the bank. Record it under Capital → Cash ⇄ Bank; the total above does not change.') }}</p>
    @endif

    <form method="GET" class="card p-4">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div><label class="label">{{ __('From') }}</label><input type="date" name="date_from" value="{{ $from }}" class="input"></div>
            <div><label class="label">{{ __('To') }}</label><input type="date" name="date_to" value="{{ $to }}" class="input"></div>
            <div><label class="label">{{ __('Account') }}</label>
                <select name="account" class="input">@foreach ($accountLabel as $k => $l)<option value="{{ $k }}" @selected($account === $k)>{{ $l }}</option>@endforeach</select></div>
            <div><label class="label">{{ __('Money in / out') }}</label>
                <select name="dir" class="input"><option value="">{{ __('All') }}</option><option value="in" @selected($dir === 'in')>{{ __('Money in') }}</option><option value="out" @selected($dir === 'out')>{{ __('Money out') }}</option></select></div>
            <div><label class="label">{{ __('Sort') }}</label>
                <select name="order" class="input"><option value="desc" @selected($order === 'desc')>{{ __('Newest first') }}</option><option value="asc" @selected($order === 'asc')>{{ __('Oldest first') }}</option></select></div>
            <div><label class="label">{{ __('Show per page') }}</label>
                <select name="per" class="input">@foreach ($perOptions as $n)<option value="{{ $n }}" @selected($per === $n)>{{ $n }} {{ __('records') }}</option>@endforeach</select></div>
            <div class="sm:col-span-2"><label class="label">{{ __('Search') }}</label><input name="q" value="{{ $q }}" class="input" placeholder="{{ __('Name, expense, payment…') }}"></div>
        </div>
        <div class="mt-3 flex gap-2">
            <button class="btn btn-primary btn-sm">{{ __('Apply') }}</button>
            @if ($filtered)<a href="{{ route('money.index') }}" class="btn btn-ghost btn-sm">{{ __('Reset') }}</a>@endif
        </div>
    </form>

    {{-- the period you are looking at --}}
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="stat"><p class="text-xs text-slate-500">{{ __('Opening balance') }}</p><p class="mt-1 text-sm font-bold tabular-nums sm:text-lg {{ $tone($sum['opening']) }}">{{ money($sum['opening']) }}</p></div>
        <div class="stat"><p class="text-xs text-slate-500">{{ __('Total in') }}</p><p class="mt-1 text-sm font-bold tabular-nums text-emerald-700 sm:text-lg">{{ money($sum['in']) }}</p></div>
        <div class="stat"><p class="text-xs text-slate-500">{{ __('Total out') }}</p><p class="mt-1 text-sm font-bold tabular-nums text-rose-700 sm:text-lg">{{ money($sum['out']) }}</p></div>
        <div class="stat"><p class="text-xs text-slate-500">{{ __('Closing balance') }}</p><p class="mt-1 text-sm font-bold tabular-nums sm:text-lg {{ $tone($sum['closing']) }}">{{ money($sum['closing']) }}</p></div>
    </div>

    @if ($rows->isEmpty())
        <div class="card px-6 py-12 text-center">
            <p class="font-semibold">{{ $filtered ? __('No movements match your filters') : __('No money movements yet') }}</p>
            <p class="mt-1 text-sm text-slate-500">{{ __('Payments received, expenses paid, wages, transfers and investments appear here automatically.') }}</p>
        </div>
    @else
        {{-- phone: one card per movement --}}
        <div class="space-y-2 md:hidden">
            @foreach ($rows as $m)
                @php $url = $links($m['link']); @endphp
                <div class="card p-3">
                    <div class="flex items-start justify-between gap-3">
                        <p class="min-w-0 text-sm font-medium">@if ($url)<a href="{{ $url }}" class="text-brand-700 underline">{{ $m['desc'] }}</a>@else{{ $m['desc'] }}@endif</p>
                        @if ($m['moved'])<span class="shrink-0 text-sm font-semibold tabular-nums text-slate-500">⇄ {{ number_format(abs($m['bank']), 2) }}</span>
                        @else<span class="shrink-0 text-sm font-bold tabular-nums {{ $m['delta'] > 0 ? 'text-emerald-700' : 'text-rose-700' }}">{{ $m['delta'] > 0 ? '+' : '−' }}{{ number_format(abs($m['delta']), 2) }}</span>@endif
                    </div>
                    <p class="mt-1 flex flex-wrap justify-between gap-x-3 text-xs text-slate-500">
                        <span>{{ fmt_date($m['date']) }} · {{ $enteredText($m) }} · {{ $acc($m) }}</span>
                        <span class="tabular-nums">{{ __('Balance') }}: <strong class="{{ $tone($m['balance']) }}">{{ number_format($m['balance'], 2) }}</strong></span>
                    </p>
                </div>
            @endforeach
        </div>

        {{-- desktop table --}}
        <div class="card hidden overflow-auto md:block">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50"><tr>
                    <th class="th">{{ __('Date') }}</th><th class="th">{{ __('Entered') }}</th><th class="th">{{ __('Account') }}</th><th class="th">{{ __('Details') }}</th>
                    <th class="th text-end">{{ __('Money in') }}</th><th class="th text-end">{{ __('Money out') }}</th><th class="th text-end">{{ __('Balance') }}</th>
                </tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($rows as $m)
                        @php $url = $links($m['link']); @endphp
                        <tr class="even:bg-slate-50/50 hover:bg-brand-50">
                            <td class="td whitespace-nowrap">{{ fmt_date($m['date']) }}</td>
                            <td class="td whitespace-nowrap text-slate-500" title="{{ $m['entered']->format('d M Y H:i') }}">{{ $enteredText($m) }}</td>
                            <td class="td whitespace-nowrap"><span class="badge {{ $m['moved'] ? 'bg-slate-100 text-slate-700' : ($m['bank'] != 0.0 ? 'bg-sky-100 text-sky-800' : 'bg-amber-100 text-amber-800') }}">{{ $acc($m) }}</span></td>
                            <td class="td whitespace-normal">@if ($url)<a href="{{ $url }}" class="text-brand-700 underline">{{ $m['desc'] }}</a>@else{{ $m['desc'] }}@endif</td>
                            <td class="td text-end tabular-nums text-emerald-700">{{ ! $m['moved'] && $m['delta'] > 0 ? number_format($m['delta'], 2) : '' }}</td>
                            <td class="td text-end tabular-nums text-rose-700">{{ ! $m['moved'] && $m['delta'] < 0 ? number_format(-$m['delta'], 2) : '' }}</td>
                            <td class="td text-end font-semibold tabular-nums {{ $tone($m['balance']) }}">{{ number_format($m['balance'], 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-sm text-slate-500">{{ __('Showing') }} <strong>{{ $rows->firstItem() }}–{{ $rows->lastItem() }}</strong> {{ __('of') }} <strong>{{ number_format($count) }}</strong> {{ __('movements') }}</p>
            <div>{{ $rows->links() }}</div>
        </div>
        <p class="text-xs text-slate-500">{{ $order === 'asc' ? __('Oldest first.') : __('Newest first.') }} {{ __('Date = the date of the payment or expense; Entered = when it was recorded. "Balance" is the real balance of the chosen account right after that movement, whatever filters you use. A move between cash and bank (⇄) changes the two accounts but not the total.') }}</p>
    @endif
</div>
@endsection
