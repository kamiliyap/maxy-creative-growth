<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class LocalAnalyticsAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $loopback = ['127.0.0.1', '::1'];
        abort_unless(
            app()->environment(['local', 'testing'])
            && in_array($request->server('REMOTE_ADDR'), $loopback, true)
            && in_array($request->ip(), $loopback, true)
            && in_array($request->getHost(), ['localhost', '127.0.0.1', '[::1]', '::1'], true)
            && ! $request->headers->has('Forwarded')
            && ! $request->headers->has('X-Forwarded-For'),
            403,
        );

        return $next($request);
    }
}
