<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class RestaurantStaff
{
    public function handle(Request $request, Closure $next): mixed
    {
        abort_unless($request->user()?->restaurant_staff, 403);

        return $next($request);
    }
}
