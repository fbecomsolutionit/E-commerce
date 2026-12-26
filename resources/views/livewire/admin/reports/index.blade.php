{{--
    Reports: everything happening on the shop, at a glance. Labels are plain
    Bengali on purpose (hardcoded, not translated): anyone should understand
    this page without explanation. Three sections only: cards, live now, top
    pages (+ a short list of the latest visits). No jargon, no charts.
--}}
@php
    use App\Livewire\Admin\Reports\Index;
    // "5 মিনিট 30 সেকেন্ড" / "45 সেকেন্ড"
    $duration = fn (int $s) => $s >= 60 ? intdiv($s, 60).' মিনিট '.($s % 60).' সেকেন্ড' : $s.' সেকেন্ড';
    $deviceLabel = fn (string $d) => $d === 'mobile' ? 'মোবাইল' : ($d === 'tablet' ? 'ট্যাবলেট' : 'কম্পিউটার');
    // "এইমাত্র" / "5 মিনিট আগে" / "2 ঘণ্টা আগে"
    $ago = function ($at) {
        $m = \Carbon\Carbon::parse($at)->diffInMinutes(now());
        if ($m < 1) { return 'এইমাত্র'; }
        if ($m < 60) { return $m.' মিনিট আগে'; }
        if ($m < 1440) { return intdiv($m, 60).' ঘণ্টা আগে'; }
        return intdiv($m, 1440).' দিন আগে';
    };
@endphp
<div class="page-wrap">
    <div class="page-head">
        <div>
            <h1>রিপোর্ট</h1>
            <p class="page-sub">দোকানে যা হচ্ছে, এক নজরে দেখুন।</p>
        </div>
        <x-admin.select-menu label="সময়:" model="period" :value="$period" :options="Index::PERIODS" lead="calendar" />
    </div>

    <div class="banner-note"><x-admin.lucide name="info" /> <span>এখানে কারো নাম, ফোন নম্বর বা ঠিকানা থাকে না — ভিজিটররা শুধু এলোমেলো নম্বর দিয়ে চেনা যায়।</span></div>

    {{-- ১. কার্ড: এক কার্ডে একটাই সংখ্যা, বড় করে। --}}
    <section style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px" aria-label="সংখ্যা">
        <div class="card" style="padding:20px;display:flex;flex-direction:column;gap:6px">
            <span class="sub" style="display:flex;gap:6px;align-items:center"><x-admin.lucide name="users" class="i i-sm" width="16" height="16" /> আজকের ভিজিটর</span>
            <span class="num" style="font-size:32px">{{ number_format($visitorsToday) }}</span>
            <span class="k">আজ কতজন দোকানে এলো</span>
        </div>
        <div class="card" style="padding:20px;display:flex;flex-direction:column;gap:6px">
            <span class="sub" style="display:flex;gap:6px;align-items:center"><x-admin.lucide name="users" class="i i-sm" width="16" height="16" /> এই সপ্তাহের ভিজিটর</span>
            <span class="num" style="font-size:32px">{{ number_format($visitorsWeek) }}</span>
            <span class="k">গত ৭ দিনে কতজন এলো</span>
        </div>
        <div class="card" style="padding:20px;display:flex;flex-direction:column;gap:6px">
            <span class="sub" style="display:flex;gap:6px;align-items:center"><x-admin.lucide name="users" class="i i-sm" width="16" height="16" /> এই মাসের ভিজিটর</span>
            <span class="num" style="font-size:32px">{{ number_format($visitorsMonth) }}</span>
            <span class="k">গত ৩০ দিনে কতজন এলো</span>
        </div>
        <div class="card" style="padding:20px;display:flex;flex-direction:column;gap:6px">
            <span class="sub" style="display:flex;gap:6px;align-items:center"><x-admin.lucide name="chart" class="i i-sm" width="16" height="16" /> কেনার হার</span>
            <span class="num" style="font-size:32px">{{ $purchaseRatio === null ? '—' : number_format($purchaseRatio, 1).'%' }}</span>
            <span class="k">১০০ জন এলে কতজন কিনলো · {{ $periodLabel }}</span>
        </div>
        <div class="card" style="padding:20px;display:flex;flex-direction:column;gap:6px">
            <span class="sub" style="display:flex;gap:6px;align-items:center"><x-admin.lucide name="bag" class="i i-sm" width="16" height="16" /> অর্ডার</span>
            <span class="num" style="font-size:32px">{{ number_format($orders) }}</span>
            <span class="k">{{ $periodWord }} মোট কতটি অর্ডার হলো</span>
        </div>
        <div class="card" style="padding:20px;display:flex;flex-direction:column;gap:6px">
            <span class="sub" style="display:flex;gap:6px;align-items:center"><x-admin.lucide name="cart" class="i i-sm" width="16" height="16" /> কার্টে যোগ</span>
            <span class="num" style="font-size:32px">{{ number_format($adds) }}</span>
            <span class="k">{{ $periodWord }} কতবার কার্টে পণ্য যোগ হলো</span>
        </div>
        <div class="card" style="padding:20px;display:flex;flex-direction:column;gap:6px">
            <span class="sub" style="display:flex;gap:6px;align-items:center"><x-admin.lucide name="clock" class="i i-sm" width="16" height="16" /> গড় সময়</span>
            <span class="num" style="font-size:32px">{{ $duration($traffic['seconds']) }}</span>
            <span class="k">একজন ভিজিটর গড়ে কতক্ষণ থাকলো · {{ $periodLabel }}</span>
        </div>
        <div class="card" style="padding:20px;display:flex;flex-direction:column;gap:6px">
            <span class="sub" style="display:flex;gap:6px;align-items:center"><x-admin.lucide name="check" class="i i-sm" width="16" height="16" /> গড় ক্লিক</span>
            <span class="num" style="font-size:32px">{{ number_format($traffic['clicks'], 1) }}</span>
            <span class="k">একজন ভিজিটর গড়ে কতবার ক্লিক করলো · {{ $periodLabel }}</span>
        </div>
        <div class="card" style="padding:20px;display:flex;flex-direction:column;gap:6px">
            <span class="sub" style="display:flex;gap:6px;align-items:center"><x-admin.lucide name="eye" class="i i-sm" width="16" height="16" /> গড় পেজ</span>
            <span class="num" style="font-size:32px">{{ number_format($traffic['pages'], 1) }}</span>
            <span class="k">একজন ভিজিটর গড়ে কত পেজ দেখলো · {{ $periodLabel }}</span>
        </div>
    </section>

    {{-- ২. এখন দোকানে কে আছে: গত ৫ মিনিটে যারা পেজ খুলেছে। --}}
    <div wire:poll.30s class="mt-4">
        <div class="card">
            <div class="card-h" style="display:flex;align-items:center;gap:8px">
                <x-admin.lucide name="eye" class="i i-sm" width="16" height="16" />
                এখন দোকানে কে আছে
                <span class="count">{{ count($online) }} জন</span>
                <span class="k" style="margin-left:auto">প্রতি ৩০ সেকেন্ডে আপডেট হয়</span>
            </div>
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-stone-500 border-b">
                        <th class="py-2 px-3">ভিজিটর</th>
                        <th class="py-2 px-3">এখন কোন পেজে</th>
                        <th class="py-2 px-3">ডিভাইস</th>
                        <th class="py-2 px-3">কোথা থেকে</th>
                        <th class="py-2 px-3">কখন</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($online as $v)
                        <tr wire:key="online-{{ $v['visitor'] }}" class="border-b last:border-0">
                            <td class="py-2 px-3 whitespace-nowrap"><code>#{{ $v['code'] }}</code></td>
                            <td class="py-2 px-3" style="min-width:0">
                                <span style="display:block;word-break:break-all">{{ $v['path'] }}</span>
                                @if ($v['title'])<span class="k" style="display:block">{{ $v['title'] }}</span>@endif
                            </td>
                            <td class="py-2 px-3 whitespace-nowrap">{{ $deviceLabel($v['device']) }}</td>
                            <td class="py-2 px-3 whitespace-nowrap">@if ($v['source'] === 'ads')<span class="chip c-blue">বিজ্ঞাপন</span>@else অর্গানিক @endif</td>
                            <td class="py-2 px-3 whitespace-nowrap">{{ $ago($v['at']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-6 px-3 text-center text-stone-500">এই মুহূর্তে দোকানে কেউ নেই।</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- ৩. আজকের জনপ্রিয় পেজ, আর শেষ ১০টি ভিজিট। --}}
    <div class="grid gap-4 mt-4 lg:grid-cols-2">
        <div class="card" style="padding:16px;display:flex;flex-direction:column;gap:6px">
            <span class="sub" style="display:flex;gap:6px;align-items:center"><x-admin.lucide name="file" class="i i-sm" width="16" height="16" /> আজকের জনপ্রিয় পেজ</span>
            @forelse ($topPages as $p)
                <span style="display:flex;justify-content:space-between;gap:8px"><span style="min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="{{ $p->path }}">{{ $p->path }}</span><b style="white-space:nowrap">{{ number_format($p->views) }} বার</b></span>
            @empty
                <span class="k">আজ এখনো কেউ কোনো পেজ খোলেনি।</span>
            @endforelse
        </div>
        <div class="card">
            <div class="card-h" style="display:flex;align-items:center;gap:8px">
                <x-admin.lucide name="clock" class="i i-sm" width="16" height="16" />
                সাম্প্রতিক ভিজিট
            </div>
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-stone-500 border-b">
                        <th class="py-2 px-3">কখন</th>
                        <th class="py-2 px-3">পেজ</th>
                        <th class="py-2 px-3">ডিভাইস</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($events as $e)
                        <tr wire:key="event-{{ $e->id }}" class="border-b last:border-0">
                            <td class="py-2 px-3 whitespace-nowrap">{{ \Carbon\Carbon::parse($e->created_at)->format('d/m H:i') }}</td>
                            <td class="py-2 px-3" style="min-width:0">
                                <span style="display:block;word-break:break-all">{{ $e->path }}</span>
                                @if ($e->title)<span class="k" style="display:block">{{ $e->title }}</span>@endif
                            </td>
                            <td class="py-2 px-3 whitespace-nowrap">{{ $deviceLabel($e->device) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="py-6 px-3 text-center text-stone-500">এখনো কোনো ভিজিট নেই।</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
