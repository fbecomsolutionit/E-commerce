<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Access\Permission as P;
use App\Domain\Settings\SettingsRepository;
use App\Domain\Social\SocialConnect;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Facebook Login OAuth for the Social media page — the "easy connect".
 *
 *  1. redirect(): sends the owner to facebook.com/dialog/oauth with the
 *     Meta App ID from settings (no token is typed anywhere).
 *  2. callback(): Facebook returns a code; the code is exchanged on the
 *     server for a long-lived user token, then the owner's Pages are
 *     fetched. One Page → connected right away. Several Pages → a picker
 *     (choosePage) — the token never leaves the server.
 *
 * The redirect URI below is the exact URL the owner pastes into the Meta
 * app (shown on the Social media page): {site}/admin/social/facebook/callback
 */
class SocialConnectController extends Controller
{
    public function redirect(SettingsRepository $settings): RedirectResponse
    {
        Gate::authorize(P::ManageSettings->value);
        $appId = (string) $settings->get('social.meta_app_id', '');
        if ($appId === '') {
            return redirect()->route('admin.settings.social')
                ->with('social_notice', ['type' => 'error', 'text' => 'আগে Meta App ID দিন — পেজের উপরে “Meta অ্যাপ” অংশে।']);
        }
        $state = Str::random(32);
        session(['social_fb_state' => $state]);

        $url = 'https://www.facebook.com/'.SocialConnect::VERSION.'/dialog/oauth?'.http_build_query([
            'client_id' => $appId,
            'redirect_uri' => route('admin.social.facebook.callback'),
            'scope' => implode(',', SocialConnect::SCOPES),
            'state' => $state,
            'response_type' => 'code',
        ]);

        return redirect()->away($url);
    }

    public function callback(Request $request, SettingsRepository $settings): RedirectResponse
    {
        Gate::authorize(P::ManageSettings->value);

        if ((string) $request->query('error', '') !== '') {
            Log::warning('Facebook connect cancelled or denied', ['error' => $request->query('error_description')]);

            return redirect()->route('admin.settings.social')
                ->with('social_notice', ['type' => 'error', 'text' => 'Facebook লগইন হয়নি — আবার Connect চাপুন।']);
        }
        $state = (string) $request->query('state', '');
        $expected = (string) session('social_fb_state', '');
        // hash_equals() throws on an empty string, so the empty checks come first.
        if ($state === '' || $expected === '' || ! hash_equals($expected, $state) || (string) $request->query('code', '') === '') {
            return redirect()->route('admin.settings.social')
                ->with('social_notice', ['type' => 'error', 'text' => 'লগইন যাচাই করা যায়নি — আবার Connect চাপুন।']);
        }
        session()->forget('social_fb_state');

        $short = SocialConnect::exchangeCode((string) $request->query('code'), route('admin.social.facebook.callback'));
        $long = $short ? SocialConnect::exchangeLongLived($short) : null;
        $pages = $long ? SocialConnect::fetchPages($long) : null;
        if ($pages === null) {
            return redirect()->route('admin.settings.social')
                ->with('social_notice', ['type' => 'error', 'text' => 'Facebook থেকে তথ্য আনা যায়নি — App ID/Secret ঠিক আছে কি না দেখুন, আবার চেষ্টা করুন।']);
        }
        if ($pages === []) {
            return redirect()->route('admin.settings.social')
                ->with('social_notice', ['type' => 'error', 'text' => 'এই Facebook অ্যাকাউন্টে কোনো Page পাওয়া যায়নি — Page-এর অ্যাডমিন অ্যাকাউন্ট দিয়ে লগইন করুন।']);
        }
        if (count($pages) === 1) {
            $this->storePage($settings, $pages[0]);

            return redirect()->route('admin.settings.social')
                ->with('social_notice', ['type' => 'success', 'text' => 'Facebook যুক্ত হয়েছে — '.$pages[0]['name']]);
        }

        session(['social_fb_pages' => $pages]);

        return redirect()->route('admin.social.facebook.pages');
    }

    public function pages(): View|RedirectResponse
    {
        Gate::authorize(P::ManageSettings->value);
        $pages = session('social_fb_pages', []);
        if ($pages === []) {
            return redirect()->route('admin.settings.social');
        }

        return view('admin.social.facebook-pages', ['pages' => $pages]);
    }

    public function choosePage(Request $request, SettingsRepository $settings): RedirectResponse
    {
        Gate::authorize(P::ManageSettings->value);
        $pages = collect(session('social_fb_pages', []));
        $page = $pages->firstWhere('id', (string) $request->input('page_id', ''));
        if (! $page) {
            return redirect()->route('admin.settings.social')
                ->with('social_notice', ['type' => 'error', 'text' => 'Pageটি পাওয়া যায়নি — আবার Connect চাপুন।']);
        }
        session()->forget('social_fb_pages');
        $this->storePage($settings, $page);

        return redirect()->route('admin.settings.social')
            ->with('social_notice', ['type' => 'success', 'text' => 'Facebook যুক্ত হয়েছে — '.$page['name']]);
    }

    private function storePage(SettingsRepository $settings, array $page): void
    {
        $settings->setMany('social', [
            'facebook_page_id' => (string) $page['id'],
            'facebook_page_name' => (string) $page['name'],
            'facebook_connected_at' => now()->toDateTimeString(),
        ]);
        $settings->set('social.facebook_page_token', (string) $page['access_token'], true);
        $settings->forget('social.facebook_error');
        app(\App\Domain\Access\AuditLogger::class)->log('settings.social_facebook_connected', null, [], ['page' => $page['name']]);
    }
}
