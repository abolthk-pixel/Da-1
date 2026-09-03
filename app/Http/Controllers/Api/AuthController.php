<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use App\Support\AppError;
use App\Support\AuditLogger;
use App\Support\Constants;
use App\Support\JwtService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class AuthController extends ApiController
{
    protected function signAccessToken(User $user): string
    {
        return JwtService::sign(['sub' => $user->id, 'role' => $user->role], (string) config('jwt.ttl'));
    }

    protected function signRefreshToken(User $user): string
    {
        return JwtService::sign(['sub' => $user->id, 'type' => 'refresh'], (string) config('jwt.refresh_ttl'));
    }

    protected function publicUser(User $user): array
    {
        return [
            'id' => $user->id,
            'username' => $user->username,
            'email' => $user->email,
            'firstName' => $user->first_name,
            'lastName' => $user->last_name,
            'role' => $user->role,
            'avatarUrl' => $user->avatar_url,
        ];
    }

    public function register(Request $request)
    {
        $data = $this->body([
            'username' => 'required|string|min:3|max:50',
            'email' => 'required|email|max:100',
            'password' => 'required|string|min:8|max:72',
            'firstName' => 'required|string|min:2|max:50',
            'lastName' => 'required|string|min:2|max:50',
            'phone' => ['nullable', 'regex:/^[0-9+\-\s]{7,15}$/'],
            'role' => 'sometimes|in:student,parent',
        ], $request);

        $exists = User::where('email', $data['email'])->first();
        if ($exists) {
            throw new AppError('این ایمیل قبلاً ثبت شده است.', 409);
        }

        $user = User::create([
            'username' => $data['username'],
            'email' => $data['email'],
            'password' => Hash::make($data['password'], ['rounds' => (int) config('jwt.bcrypt_rounds')]),
            'first_name' => $data['firstName'],
            'last_name' => $data['lastName'],
            'phone' => $data['phone'] ?? null,
            'role' => $data['role'] ?? Constants::ROLES['student'],
        ]);

        AuditLogger::log($request, 'user.register', 'User', $user->id, ['role' => $user->role]);

        return response()->json([
            'success' => true,
            'message' => 'ثبت‌نام با موفقیت انجام شد.',
            'data' => $this->publicUser($user),
        ], 201);
    }

    public function login(Request $request)
    {
        $data = $this->body([
            'email' => 'required|email',
            'password' => 'required|string',
        ], $request);

        $user = User::where('email', $data['email'])->first();
        if (! $user || ! $user->is_active || ! Hash::check($data['password'], $user->password)) {
            throw new AppError('ایمیل یا رمز عبور نادرست است.', 401);
        }

        $user->last_login_at = now();
        $user->save();

        AuditLogger::log($request, 'user.login', 'User', $user->id);

        return response()->json([
            'success' => true,
            'data' => [
                'user' => $this->publicUser($user),
                'accessToken' => $this->signAccessToken($user),
                'refreshToken' => $this->signRefreshToken($user),
            ],
        ]);
    }

    public function logout(Request $request)
    {
        AuditLogger::log($request, 'user.logout', 'User', $request->user()?->id);

        return response()->json(['success' => true, 'message' => 'خروج با موفقیت انجام شد.']);
    }

    public function refreshToken(Request $request)
    {
        $token = $request->input('refreshToken');
        if (! $token) {
            throw new AppError('توکن تازه‌سازی ارسال نشده است.', 400);
        }

        $payload = JwtService::verify($token);
        if (($payload['type'] ?? null) !== 'refresh') {
            throw new AppError('توکن تازه‌سازی نامعتبر یا منقضی است.', 401);
        }

        $user = User::find($payload['sub'] ?? null);
        if (! $user || ! $user->is_active) {
            throw new AppError('کاربر یافت نشد.', 401);
        }

        return response()->json([
            'success' => true,
            'data' => ['accessToken' => $this->signAccessToken($user)],
        ]);
    }

    public function forgotPassword(Request $request)
    {
        $data = $this->body(['email' => 'required|email'], $request);
        $user = User::where('email', $data['email'])->first();
        if ($user) {
            Log::info('Password reset requested for user '.$user->id);
        }
        // No email service is wired up yet — must not pretend it sent anything.
        throw new AppError('این قابلیت هنوز به سرویس ایمیل متصل نشده است.', 501);
    }

    public function resetPassword(Request $request)
    {
        throw new AppError('این قابلیت هنوز به سرویس ایمیل متصل نشده است.', 501);
    }

    public function me(Request $request)
    {
        return response()->json(['success' => true, 'data' => $this->publicUser($request->user())]);
    }
}
