<?php

namespace App\Http\Controllers\Web;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function showRegister()
    {
        return view('auth.register');
    }

    public function register(Request $request)
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'no_hp' => ['required', 'string', 'max:20'],
            'role' => ['required', 'in:admin,mekanik'],
            'password' => ['required', 'string', 'min:8', 'max:200', 'confirmed'],
        ]);
        User::create([
            'name' => trim($input['name']),
            'email' => strtolower(trim($input['email'])),
            'no_hp' => trim($input['no_hp']),
            'password' => $input['password'],
            'role' => $input['role'],
            'status' => 'pending',
            'is_active' => false,
        ]);
        return redirect()->route('login')->with('account_status', 'pending');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $email = strtolower(trim($credentials['email']));
        $user = User::query()->where('email', $email)->first();
        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'Email atau kata sandi tidak valid.']);
        }
        if ($user->role === Role::Supir->value) {
            throw ValidationException::withMessages(['email' => 'Akun supir hanya dapat masuk melalui aplikasi mobile.']);
        }
        if ($user->status === 'pending') {
            return redirect()->route('login')->with('account_status', 'pending');
        }
        if ($user->status === 'rejected') {
            return redirect()->route('login')->with('account_status', 'rejected');
        }
        if ($user->status !== 'active' || ! $user->is_active || ! in_array($user->role, [Role::SuperAdmin->value, Role::Admin->value, Role::Mekanik->value], true)) {
            throw ValidationException::withMessages(['email' => 'Akun tidak aktif atau tidak memiliki akses Web.']);
        }
        Auth::guard('web')->login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        if ($user->must_change_password) {
            return redirect()->route('password.first-login');
        }
        return redirect()->intended($user->role === Role::Mekanik->value ? route('admin.workshop') : route('admin.dashboard'));
    }

    public function logout(Request $request)
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login');
    }

    public function showFirstLoginPassword(Request $request)
    {
        abort_unless($request->user()->must_change_password, 404);

        return view('auth.first-login-password');
    }

    public function updateFirstLoginPassword(Request $request)
    {
        abort_unless($request->user()->must_change_password, 404);
        $input = $request->validate([
            'current_password' => ['required', 'current_password:web'],
            'password' => ['required', 'string', 'min:12', 'max:200', 'confirmed', 'different:current_password'],
        ]);
        $user = $request->user();
        $user->forceFill(['password' => $input['password'], 'must_change_password' => false])->save();
        $request->session()->regenerate();

        return redirect()->route($user->role === Role::Mekanik->value ? 'admin.workshop' : 'admin.dashboard');
    }
}
