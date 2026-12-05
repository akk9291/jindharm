<?php

namespace App\Http\Middleware;

use Closure;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Website language: Hindi by default, English when the visitor picks it (/lang/en).
 * The admin panel is left alone so it keeps working as before.
 */
class SetLocale
{
    public const SUPPORTED = ['hi', 'en'];

    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->is('admin', 'admin/*', 'api/*')) {
            $locale = $request->session()->get('locale', 'hi');
            if (!in_array($locale, self::SUPPORTED, true)) {
                $locale = 'hi';
            }
            app()->setLocale($locale);
            Carbon::setLocale($locale);
        }

        return $next($request);
    }
}
