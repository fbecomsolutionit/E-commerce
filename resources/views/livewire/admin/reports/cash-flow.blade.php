@php use App\Domain\Support\Money; @endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Cash-flow report</h1><p class="sub">{{ $label }}</p></div>
        <x-admin.select-menu label="Period:" model="period" :value="$period" :options="$periods" lead="calendar" />
    </div>

    <section style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:16px" aria-label="Cash-flow numbers">
        <div class="card" style="padding:16px 20px"><p class="sub">Opening cash</p><p class="num">{{ Money::format($totals['opening']) }}</p></div>
        <div class="card" style="padding:16px 20px"><p class="sub">Money in</p><p class="num">{{ Money::format($totals['in']) }}</p></div>
        <div class="card" style="padding:16px 20px"><p class="sub">Money out</p><p class="num">{{ Money::format($totals['out']) }}</p></div>
        <div class="card" style="padding:16px 20px"><p class="sub">Closing cash</p><p class="num">{{ Money::format($totals['closing']) }}</p></div>
    </section>

    <section class="card" style="overflow:hidden"><div class="card-h">Money in &amp; out by type — {{ $label }}</div><div class="scroll-x">
        <table class="tbl" style="min-width:640px">
            <thead><tr><th scope="col">Type</th><th scope="col" style="width:20%">In</th><th scope="col" style="width:20%">Out</th><th scope="col" style="width:20%">Net</th></tr></thead>
            <tbody>
                @forelse ($byCategory as $r)
                    <tr><td>{{ $r['label'] }}</td><td style="white-space:nowrap">{{ Money::format($r['in']) }}</td><td style="white-space:nowrap">{{ Money::format($r['out']) }}</td><td class="v" style="white-space:nowrap;color:{{ $r['net'] >= 0 ? 'var(--good-ink)' : 'var(--bad-ink)' }}">{{ Money::format($r['net']) }}</td></tr>
                @empty
                    <tr><td colspan="4"><p class="k" style="padding:16px">No cash moved in this period. Record money through Cash accounts, or collect a due from the Due ledger.</p></td></tr>
                @endforelse
            </tbody>
        </table>
    </div></section>

    @if (collect($series)->sum('value') !== 0)
        <section class="card" style="overflow:hidden"><div class="card-h">Daily net flow</div><div style="padding:20px;display:flex;align-items:flex-end;gap:4px;height:120px">
            @foreach ($series as $p)
                @php $max = max(1, collect($series)->map(fn ($x) => abs($x['value']))->max()); $h = (int) round(abs($p['value']) / $max * 88); @endphp
                <div title="{{ $p['label'] }}: {{ Money::format($p['value']) }}" style="flex:1;display:flex;flex-direction:column;justify-content:flex-end;align-items:center;gap:4px;min-width:0"><div style="width:100%;max-width:22px;height:{{ max(2, $h) }}px;background:{{ $p['value'] >= 0 ? 'var(--good-ink)' : 'var(--bad-ink)' }};border-radius:3px 3px 0 0"></div><span class="k" style="font-size:10px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:100%">{{ $p['label'] }}</span></div>
            @endforeach
        </div></section>
    @endif

    <section class="card" style="overflow:hidden"><div class="card-h">Balance sheet — today</div>
        <div style="padding:20px;display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:24px">
            <div>
                <p class="sub" style="margin-bottom:8px">What the shop owns</p>
                <div style="display:flex;justify-content:space-between;gap:12px"><span>Cash in accounts</span><strong>{{ Money::format($sheet['assets']['cash']) }}</strong></div>
                <div style="display:flex;justify-content:space-between;gap:12px"><span>Due from others</span><strong>{{ Money::format($sheet['assets']['receivable']) }}</strong></div>
                <div style="display:flex;justify-content:space-between;gap:12px"><span>Stock value (cost price)</span><strong>{{ Money::format($sheet['assets']['stock']) }}</strong></div>
                <div style="display:flex;justify-content:space-between;gap:12px;border-top:1px solid var(--line);margin-top:8px;padding-top:8px"><span>Total assets</span><strong>{{ Money::format($sheet['total_assets']) }}</strong></div>
            </div>
            <div>
                <p class="sub" style="margin-bottom:8px">What the shop owes &amp; owns</p>
                <div style="display:flex;justify-content:space-between;gap:12px"><span>Due to others</span><strong>{{ Money::format($sheet['liabilities']['payable']) }}</strong></div>
                <div style="display:flex;justify-content:space-between;gap:12px"><span>Owner's capital + profit</span><strong>{{ Money::format($sheet['equity']) }}</strong></div>
                <div style="display:flex;justify-content:space-between;gap:12px;border-top:1px solid var(--line);margin-top:8px;padding-top:8px"><span>Liabilities + equity</span><strong>{{ Money::format($sheet['total_liabilities'] + $sheet['equity']) }}</strong></div>
            </div>
        </div>
        <p class="help" style="padding:0 20px 20px">The balance sheet is a snapshot from cash balances, open dues and stock value. “Owner's capital + profit” is the balancing figure — the shop keeps no separate capital ledger. For profit over a period, use the Profit report.</p>
    </section>
</div>
