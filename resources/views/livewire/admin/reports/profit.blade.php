@php
    use App\Domain\Accounts\Period; use App\Domain\Support\Money;
    $sr = 'position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)';
    $income = $now['sales'] + $now['delivery'];
    $margin = $income > 0 ? (int) round($now['profit'] * 100 / $income) : null;
    // "12% more than before", only when there is something to compare with.
    $versus = function (int $a, int $b): ?string {
        if ($b <= 0) { return null; }
        $p = (int) round(($a - $b) * 100 / $b);
        return $p === 0 ? 'Same as before' : abs($p).'% '.($p > 0 ? 'more' : 'less').' than before';
    };
    $rows = array_filter([
        ['Product sales, after discounts', $now['sales'], true],
        ['Delivery charges from customers', $now['delivery'], true],
        ['Cost of those products', -$now['cost'], true],
        ['Courier fees', -$now['fees'], $now['fees'] > 0],
        ['Products that came back damaged', -$now['damaged'], $now['damaged'] > 0],
        ['Expenses', -$now['expenses'], true],
    ], fn ($r) => $r[2]);

    // Chart: one column per day or month, losses below the line.
    $values = array_column($series, 'value');
    $hi = max(0, ...$values); $lo = min(0, ...$values);
    $mag = 10 ** max(4, (int) floor(log10(max(1, $hi - $lo))));
    $top = (int) (ceil($hi / $mag) * $mag); $bottom = (int) (floor($lo / $mag) * $mag);
    if ($top === $bottom) { $top = $mag; }
    $y = fn (int $v) => round(16 + ($top - $v) / ($top - $bottom) * 190, 1);
    $n = count($series); $slot = 630 / max(1, $n); $w = min(24, max(2, $slot - 2));
    $every = max(1, (int) ceil($n / 8));
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Profit report</h1></div>
        <div style="display:flex;gap:12px;flex-wrap:wrap;align-items:center">
            <x-admin.select-menu label="Period:" model="period" :value="$period" :options="Period::CHOICES" lead="calendar" />
            @if ($period === 'custom')
                <label><span style="{{ $sr }}">From</span><input type="date" class="input" wire:model.live="from"></label>
                <label><span style="{{ $sr }}">To</span><input type="date" class="input" wire:model.live="to"></label>
            @endif
            @if ($productCount)<button type="button" wire:click="export" class="btn btn-outline"><x-admin.lucide name="download" /> Export</button>@endif
        </div>
    </div>

    <section style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px" aria-label="Profit numbers">
        <div class="card" style="padding:16px 20px"><p class="sub">{{ $now['profit'] < 0 ? 'Loss' : 'Profit' }}</p><p class="num" @if ($now['profit'] < 0) style="color:var(--bad-ink)" @endif>{{ Money::format(abs($now['profit'])) }}</p><p class="k">{{ $before['profit'] > 0 ? $versus($now['profit'], $before['profit']) : $range->label() }}</p></div>
        <div class="card" style="padding:16px 20px"><p class="sub">Product sales</p><p class="num">{{ Money::format($now['sales']) }}</p><p class="k">{{ $versus($now['sales'], $before['sales']) ?? 'Delivered orders only' }}</p></div>
        <div class="card" style="padding:16px 20px"><p class="sub">Profit out of every ৳100</p><p class="num">{{ $margin === null ? '—' : '৳'.$margin }}</p><p class="k">Of sales and delivery charges</p></div>
        <div class="card" style="padding:16px 20px"><p class="sub">Delivered orders</p><p class="num">{{ number_format($now['orders']) }}</p><p class="k">{{ $now['returned'] ? number_format($now['returned']).' came back' : 'None came back' }}</p></div>
    </section>

    @if ($unknown->isNotEmpty())
        <div class="banner-note warn"><x-admin.lucide name="alert" /> <span>The profit looks higher than it is: {{ $unknown->count() }} {{ $unknown->count() === 1 ? 'product was' : 'products were' }} sold without a saved cost.
            @foreach ($unknown->take(3) as $r) “{{ $r->name }}”{{ $loop->last ? '' : ',' }}@endforeach{{ $unknown->count() > 3 ? ' and others' : '' }}. Enter “Cost per item” on each product. It counts for orders placed after that.</span></div>
    @endif
    @if ($now['partial'])
        <div class="banner-note"><x-admin.lucide name="info" /> <span>{{ $now['partial'] }} partly delivered {{ $now['partial'] === 1 ? 'order is' : 'orders are' }} counted with all {{ $now['partial'] === 1 ? 'its' : 'their' }} products. Take the returned products off with “Edit order” to get the exact profit.</span></div>
    @endif

    <section style="display:flex;flex-wrap:wrap;gap:16px;align-items:flex-start">
        <div class="card" style="flex:2 1 460px;min-width:0">
            <div class="card-h">Profit {{ $range->days() > 62 ? 'by month' : 'by day' }}</div>
            <div style="padding:12px 20px 16px;position:relative" x-data="{ tip: null, pts: @js(array_map(fn ($s) => [$s['label'], Money::format($s['value'])], $series)) }">
                <svg viewBox="0 0 700 240" width="100%" role="img" aria-label="Profit {{ $range->days() > 62 ? 'by month' : 'by day' }}, {{ $range->label() }}. The numbers are in the table below." style="display:block">
                    <g stroke="var(--line)" stroke-width="1">@foreach ([$top, $bottom] as $v)<path d="M62 {{ $y($v) }}H692"></path>@endforeach</g>
                    <g fill="var(--muted)" font-size="11" text-anchor="end">@foreach (array_unique([$top, 0, $bottom]) as $v)<text x="54" y="{{ $y($v) + 4 }}">{{ Money::format($v) }}</text>@endforeach</g>
                    @foreach ($series as $i => $s)
                        @php $cx = 62 + $slot * ($i + .5); $a = $y(max(0, $s['value'])); $h = max(0, round(abs($y($s['value']) - $y(0)), 1)); $r = min(4, $h, $w / 2); $l = round($cx - $w / 2, 1); $e = round($cx + $w / 2, 1); $b = round($a + $h, 1); @endphp
                        @if ($h > 0)
                            {{-- round only at the end away from the zero line --}}
                            <path fill="{{ $s['value'] < 0 ? 'var(--bad)' : 'var(--brand)' }}" x-bind:opacity="tip === null || tip === {{ $i }} ? 1 : .45" d="{{ $s['value'] > 0 ? "M{$l} {$b}V".($a + $r)."Q{$l} {$a} ".($l + $r)." {$a}H".($e - $r)."Q{$e} {$a} {$e} ".($a + $r)."V{$b}Z" : "M{$l} {$a}V".($b - $r)."Q{$l} {$b} ".($l + $r)." {$b}H".($e - $r)."Q{$e} {$b} {$e} ".($b - $r)."V{$a}Z" }}"></path>
                        @endif
                        @if ($i % $every === 0)<text x="{{ round($cx, 1) }}" y="232" font-size="11" fill="var(--muted)" text-anchor="middle">{{ $s['label'] }}</text>@endif
                        <rect x="{{ round(62 + $slot * $i, 1) }}" y="10" width="{{ round($slot, 1) }}" height="200" fill="transparent" x-on:mouseenter="tip = {{ $i }}" x-on:mouseleave="tip = null" x-on:click="tip = {{ $i }}"></rect>
                    @endforeach
                    <path d="M62 {{ $y(0) }}H692" stroke="var(--muted)" stroke-width="1"></path>
                </svg>
                <div x-show="tip !== null" x-cloak class="pop" style="pointer-events:none;top:8px;padding:8px 12px;min-width:0;white-space:nowrap;transform:translateX(-50%)" x-bind:style="{ left: Math.min(88, Math.max(14, (62 + {{ $slot }} * ((tip ?? 0) + .5)) / 7)) + '%' }">
                    <span class="k" style="display:block" x-text="tip === null ? '' : pts[tip][0]"></span><b x-text="tip === null ? '' : pts[tip][1]"></b>
                </div>
                <details style="margin-top:8px"><summary class="sub" style="cursor:pointer">Show as a table</summary>
                    <div style="max-height:260px;overflow:auto;margin-top:8px"><table class="tbl"><thead><tr><th scope="col">{{ $range->days() > 62 ? 'Month' : 'Day' }}</th><th scope="col">Profit</th></tr></thead><tbody>@foreach ($series as $s)@if ($s['value'] !== 0)<tr><td>{{ $s['label'] }}</td><td>{{ Money::format($s['value']) }}</td></tr>@endif @endforeach</tbody></table></div></details>
            </div>
        </div>

        <div class="card" style="flex:1 1 320px;min-width:0">
            <div class="card-h">How it adds up</div>
            <div style="padding:8px 20px 16px">
                @foreach ($rows as [$label, $amount])
                    <div class="row" style="display:flex;justify-content:space-between;gap:12px;padding:10px 0"><span>{{ $label }}</span><span class="v" style="white-space:nowrap">{{ Money::format($amount) }}</span></div>
                @endforeach
                <div style="display:flex;justify-content:space-between;gap:12px;padding:12px 0 0;font-size:16px;font-weight:600"><span>{{ $now['profit'] < 0 ? 'Loss' : 'Profit' }}</span><span style="white-space:nowrap">{{ Money::format($now['profit']) }}</span></div>
                @unless ($now['fees'])<p class="help" style="margin-top:12px">Your courier does not send its fee to the shop. Add the courier’s bill under Expenses, or the profit looks too high.</p>@endunless
            </div>
            @if ($expenses)
                <div style="border-top:1px solid var(--line);padding:16px 20px;display:flex;flex-direction:column;gap:12px">
                    <p class="v">Expenses</p>
                    @foreach ($expenses as $key => $amount)
                        <div style="display:flex;flex-direction:column;gap:6px"><div style="display:flex;justify-content:space-between;gap:12px"><span>{{ $labels[$key] ?? $key }}</span><span class="v">{{ Money::format($amount) }}</span></div><div style="height:8px;border-radius:4px;background:var(--surface-2)"><div style="width:{{ max(1, (int) round($amount * 100 / max($expenses))) }}%;height:100%;border-radius:4px;background:var(--brand)"></div></div></div>
                    @endforeach
                </div>
            @endif
            @if ($canExpenses)<div style="border-top:1px solid var(--line);padding:12px 20px"><a href="{{ route('admin.expenses.index') }}" wire:navigate class="link">Open expenses</a></div>@endif
        </div>
    </section>

    <section class="card" style="overflow:hidden">
        <div class="card-h">Profit by product</div>
        <div class="scroll-x">
            <table class="tbl" style="min-width:760px">
                <thead><tr><th scope="col" style="width:40%">Product</th><th scope="col">Sold</th><th scope="col">Sales</th><th scope="col">Cost</th><th scope="col">Profit</th><th scope="col">Per ৳100</th></tr></thead>
                <tbody>
                    @forelse ($products as $r)
                        <tr wire:key="pr-{{ $loop->index }}">
                            <td class="v">{{ $r->name }}</td>
                            <td>{{ number_format($r->qty) }}</td>
                            <td style="white-space:nowrap">{{ Money::format($r->sales) }}</td>
                            <td style="white-space:nowrap">@if ($r->unknown >= $r->qty)<span class="muted">Not entered</span>@else{{ Money::format($r->cost) }}@endif</td>
                            <td class="v" style="white-space:nowrap">{{ $r->unknown ? '—' : Money::format($r->profit) }}</td>
                            <td>{{ $r->unknown || $r->sales <= 0 ? '—' : '৳'.(int) round($r->profit * 100 / $r->sales) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><div class="empty"><x-admin.lucide name="chart" class="i i-lg" width="22" height="22" /><p>No delivered orders in this period. An order counts from the day you mark it delivered.</p></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($productCount > 15)<p class="help" style="padding:12px 20px">The 15 best of {{ number_format($productCount) }} products. Export has all of them.</p>@endif
    </section>
</div>
