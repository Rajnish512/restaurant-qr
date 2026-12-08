<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * On the public demo, the shared staff login can't change its name, email,
 * password, two-factor or passkeys, or delete itself.
 */
class DemoLock
{
    public function handle(Request $request, Closure $next): Response
    {
        $locked = config('restaurant.demo')
            && ! $request->isMethodSafe()
            && $request->user()?->email === config('restaurant.demo_login.email')
            && ($request->is('settings/*') || $request->is('user/*'));

        if ($locked) {
            return back()->withErrors(['demo' => 'The demo login cannot be changed. Everything else is yours to try.']);
        }

        return $next($request);
    }
}
