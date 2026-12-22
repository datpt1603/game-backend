<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

class SetApiLocale
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $originalLocale = App::currentLocale();
        App::setLocale('vi');

        try {
            return $next($request);
        } finally {
            App::setLocale($originalLocale);
        }
    }
}
