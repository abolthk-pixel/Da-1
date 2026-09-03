<?php

namespace App\Http\Middleware;

use App\Support\AppError;
use App\Support\Constants;
use Closure;
use Illuminate\Http\Request;

/**
 * usage: ->middleware('permission:students,read')
 * Mirrors the Node backend's requirePermission(resource, action): blocks
 * with 403 unless the authenticated user's role is allowed for that
 * resource+action in the PERMISSIONS matrix (app/Support/Constants.php).
 */
class RequirePermission
{
    public function handle(Request $request, Closure $next, string $resource, string $action)
    {
        $user = $request->user();
        if (! $user) {
            throw new AppError('احراز هویت الزامی است.', 401);
        }

        $allowedRoles = Constants::PERMISSIONS[$resource][$action] ?? null;
        if ($allowedRoles === null) {
            throw new AppError("قانون دسترسی برای {$resource}.{$action} تعریف نشده است.", 500);
        }
        if (! in_array($user->role, $allowedRoles, true)) {
            throw new AppError('شما دسترسی لازم برای انجام این عملیات را ندارید.', 403);
        }

        return $next($request);
    }
}
