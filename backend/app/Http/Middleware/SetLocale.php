<?php

namespace App\Http\Middleware;

use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;

/**
 * Applies the language the user picked in the app's EN / SW switch to this request.
 *
 * The frontend keeps the choice in localStorage and cannot tell the API on its
 * own, so before this existed every PDF (receipts, statements, payslips...) came
 * back in whatever language its Blade view happened to be hard-coded in,
 * whatever the switch said. The axios layer now sends `X-Locale` on every call.
 *
 * Resolution order: the X-Locale header, then a `lang` query string (for links
 * that cannot carry a header), then the app default (APP_LOCALE).
 */
class SetLocale
{
    public const SUPPORTED = ['en', 'sw'];

    public function handle(Request $request, Closure $next): mixed
    {
        $locale = self::resolve($request);

        app()->setLocale($locale);
        // Month / day names from Carbon's translatedFormat() in PDFs and mails.
        Carbon::setLocale($locale);

        return $next($request);
    }

    public static function resolve(Request $request): string
    {
        foreach ([$request->header('X-Locale'), $request->query('lang')] as $candidate) {
            if (is_string($candidate) && ($locale = self::normalise($candidate))) {
                return $locale;
            }
        }

        return config('app.locale');
    }

    /** "sw-TZ", "SW", " sw " -> "sw"; anything unsupported -> null. */
    private static function normalise(string $value): ?string
    {
        $base = strtolower(substr(trim($value), 0, 2));

        return in_array($base, self::SUPPORTED, true) ? $base : null;
    }
}
