<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs out staff whose account was deactivated while they were logged in, and
 * keeps staff who must use two-step verification (but have not set it up) on
 * My profile until they turn it on. Also runs for Livewire updates (persistent
 * middleware), so a page left open cannot be used to get around either rule.
 */
class EnsureStaffIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && ! $user->maySignIn()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => 'Your account has been deactivated.']);
        }

        if ($user instanceof User && $user->mustSetUpTwoFactor() && ! $this->isProfilePage($request)) {
            if ($request->expectsJson()) {
                abort(403, 'Turn on two-step verification in My profile first.');
            }

            return redirect()->route('admin.profile')
                ->with('status', 'Your shop asks you to turn on two-step verification before using the admin. Set it up below.');
        }

        return $next($request);
    }

    private function isProfilePage(Request $request): bool
    {
        $profile = '/'.ltrim((string) parse_url(route('admin.profile'), PHP_URL_PATH), '/');

        if ('/'.ltrim($request->path(), '/') === $profile) {
            return true;
        }

        // Livewire updates POST to /livewire/update, so the profile page itself never
        // matches above — and a staff member who must set up 2FA could then never
        // complete it (enableTwoFactor / confirmTwoFactor, and even typing the code,
        // which is itself a Livewire update with no method call). Allow the update
        // only when every component it touches is the Profile component: its actions
        // only ever touch the signed-in user's own record.
        return $this->isProfileLivewireUpdate($request);
    }

    /** A Livewire update whose every component is the My-profile component. */
    private function isProfileLivewireUpdate(Request $request): bool
    {
        if (! $request->hasHeader('X-Livewire')) {
            return false;
        }
        $components = $request->input('components');
        if (! is_array($components) || $components === []) {
            return false;
        }
        foreach ($components as $component) {
            $snapshot = $component['snapshot'] ?? null;
            if (is_string($snapshot)) {
                $snapshot = json_decode($snapshot, true);
            }
            // The Livewire alias of App\Livewire\Admin\Profile.
            if (! is_array($snapshot) || ($snapshot['memo']['name'] ?? null) !== 'admin.profile') {
                return false;
            }
        }

        return true;
    }
}
