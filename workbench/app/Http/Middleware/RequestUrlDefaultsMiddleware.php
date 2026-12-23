<?php

namespace App\Http\Middleware;

use Illuminate\Support\Facades\URL;

class RequestUrlDefaultsMiddleware
{
    public function handle($request, $next)
    {
        URL::defaults([
            'locale' => $request->user()->locale,
        ]);

        return $next($request);
    }
}
