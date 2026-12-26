<x-layouts::admin title="Facebook Page বেছে নিন">
    <div style="display:flex;flex-direction:column;gap:20px;max-width:640px">
        <div data-page-head><h1 class="h1">কোন Page যুক্ত করবেন?</h1><p class="help" style="margin:4px 0 0">এই Facebook অ্যাকাউন্টে একাধিক Page আছে। যে Page-এর কমেন্ট আর Messenger-এ AI উত্তর দেবে, সেটি বেছে নিন।</p></div>

        <div class="card" style="padding:20px;display:flex;flex-direction:column;gap:12px">
            @foreach ($pages as $page)
                <form method="POST" action="{{ route('admin.social.facebook.choose') }}" style="display:flex;align-items:center;justify-content:space-between;gap:12px">
                    @csrf
                    <input type="hidden" name="page_id" value="{{ $page['id'] }}">
                    <span style="font-weight:600">{{ $page['name'] }}</span>
                    <button type="submit" class="btn btn-primary">এই Page যুক্ত করুন</button>
                </form>
            @endforeach
        </div>

        <p><a href="{{ route('admin.settings.social') }}" class="btn btn-ghost">ফিরে যান</a></p>
    </div>
</x-layouts::admin>
