<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Settings\SiteSettings;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Visitor language switcher (B4): remembers the visitor's BN/EN choice in
 * the session and in a one-year `hs_locale` cookie, then sends them back to
 * the page they were on. Product and category names are not translated —
 * only the interface strings change.
 */
class LocaleController extends Controller
{
    public function switch(Request $request): RedirectResponse
    {
        $locale = (string) $request->input('locale', '');
        if (! isset(SiteSettings::LOCALES[$locale])) {
            $locale = config('app.locale', 'en');
        }

        $request->session()->put('hs_locale', $locale);

        return redirect()->back(fallback: route('home'))
            ->withCookie(cookie('hs_locale', $locale, 60 * 24 * 365));
    }
}
