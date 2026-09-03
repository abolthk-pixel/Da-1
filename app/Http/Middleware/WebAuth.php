<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use Symfony\Component\HttpFoundation\Response;

class WebAuth
{
    /**
     * Protects Blade pages: requires a valid web session token.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $token = Session::get('web_token');
        if (! $token) {
            return redirect('/login');
        }

        // Expired/invalid token -> back to login
        try {
            \App\Support\JwtService::verify($token);
        } catch (\Throwable) {
            Session::flush();

            return redirect('/login');
        }

        return $next($request);
    }
}
