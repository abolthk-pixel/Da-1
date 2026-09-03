<?php

namespace App\Http\Middleware;

use App\Support\AppError;
use App\Support\Constants;
use Closure;
use Illuminate\Http\Request;

/**
 * usage: ->middleware('require.admin')
 * Mirrors the Node backend's requireAdmin(): blocks with 403 unless the
 * authenticated user is a system admin.
 */
class RequireAdmin
{
    public function handle(Request $request, Closure $next)
    {
        if (! $request->user() || $request->user()->role !== Constants::ROLES['admin']) {
            throw new AppError('این عملیات مخصوص مدیر سیستم است.', 403);
        }

        return $next($request);
    }
}
