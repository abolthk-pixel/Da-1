<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\JwtService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Session;

class AuthController extends Controller
{
    public function showLogin()
    {
        if (Session::has('web_token')) {
            return redirect('/dashboard');
        }

        return view('auth.login');
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ], [
            'email.required' => 'ایمیل را وارد کنید.',
            'email.email' => 'ایمیل معتبر نیست.',
            'password.required' => 'رمز عبور را وارد کنید.',
        ]);

        $user = User::where('email', $data['email'])->first();
        if (! $user || ! $user->is_active || ! Hash::check($data['password'], $user->password)) {
            return back()->withErrors(['auth' => 'ایمیل یا رمز عبور نادرست است.']);
        }

        $user->last_login_at = now();
        $user->save();

        $token = JwtService::sign(['sub' => $user->id, 'role' => $user->role], config('jwt.ttl', '7d'));

        Session::put('web_token', $token);
        Session::put('web_user', [
            'id' => $user->id,
            'firstName' => $user->first_name,
            'lastName' => $user->last_name,
            'email' => $user->email,
            'role' => $user->role,
        ]);
        Session::regenerate();

        return redirect('/dashboard');
    }

    public function logout()
    {
        Session::flush();

        return redirect('/login');
    }
}
