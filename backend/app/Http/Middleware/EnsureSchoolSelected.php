<?php

namespace App\Http\Middleware;

use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;

/**
 * For modules that only work inside one school's own database (a superadmin must pick a school first).
 * Without it, student and staff queries would not be limited to a single school.
 */
class EnsureSchoolSelected
{
    public function handle(Request $request, Closure $next): mixed
    {
        abort_unless(Tenant::active(), 422, __('messages.identity_select_school'));

        return $next($request);
    }
}
