<?php

namespace App\Http\Middleware;

use App\Support\Language;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetInterfaceLanguage
{
    public function handle(Request $request, Closure $next): Response
    {
        return Language::resolve($request->user()?->interface_locale)->run(fn () => $next($request));
    }
}
