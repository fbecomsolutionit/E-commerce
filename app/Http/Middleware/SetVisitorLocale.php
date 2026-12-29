<?php

namespace App\Http\Middleware;

use App\Domain\Settings\SiteSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Visitor language (B4): the storefront locale comes from the visitor's own
 * choice (session `hs_locale`, else the `hs_locale` cookie set by the header
 * switcher), not from the site-wide admin setting. Falls back to the site
 * locale when the visitor never picked one. The admin panel is untouched:
 * UseAdminLocale runs after this on admin routes and sets its own locale.
 */
class SetVisitorLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->session()->get('hs_locale') ?? $request->cookie('hs_locale');
        if (is_string($locale) && isset(SiteSettings::LOCALES[$locale])) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
