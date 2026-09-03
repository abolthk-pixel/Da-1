<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\AppError;
use App\Support\JwtService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthenticateApi
{
    public function handle(Request $request, Closure $next)
    {
        $header = $request->header('Authorization', '');
        $parts = explode(' ', $header);
        $scheme = $parts[0] ?? '';
        $token = $parts[1] ?? '';

        if ($scheme !== 'Bearer' || $token === '') {
            throw new AppError('توکن احراز هویت ارسال نشده است.', 401);
        }

        // JwtService::verify throws the exact Persian 401 messages the Node
        // backend produced for expired vs invalid tokens.
        $payload = JwtService::verify($token);

        $user = User::find($payload['sub'] ?? null);
        if (! $user || ! $user->is_active) {
            throw new AppError('کاربر یافت نشد یا غیرفعال است.', 401);
        }

        Auth::setUser($user);

        return $next($request);
    }
}
