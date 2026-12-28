<?php

namespace App\Http\Middleware;

use App\Support\PublicPages;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Uses the language the visitor chose (stored in the session), Bangla by default.
 */
class SetLocale
{
    public const SUPPORTED = ['bn', 'en'];

    public function handle(Request $request, Closure $next): Response
    {
        $language = $request->query('lang');
        if ($request->isMethod('GET') && in_array($language, self::SUPPORTED, true)
            && ($request->routeIs('memorials.show') || isset(PublicPages::DESCRIPTIONS[$request->route()?->getName()]))) {
            $request->session()->put('locale', $language);
        }
        $locale = $request->session()->get('locale');

        if (in_array($locale, self::SUPPORTED, true)) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
