<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);
        $field = str_contains($data['login'], '@') ? 'email' : 'username';
        $value = $field === 'email' ? strtolower(trim($data['login'])) : trim($data['login']);
        $user = User::where($field, $value)->first();

        if ($user && $user->password === null) {
            return back()->withInput($request->only('login'))->with('needs_reset', true);
        }
        if (! Auth::attempt([$field => $value, 'password' => $data['password']], $request->boolean('remember'))) {
            return back()->withInput($request->only('login'))->withErrors(['login' => 'That sign-in didn’t work. Check your username or email and password.']);
        }
        $request->session()->regenerate();

        return redirect()->intended(route('tiles.mine'));
    }

    public function showRegister()
    {
        return view('auth.register');
    }

    public function register(Request $request)
    {
        // Honeypot: real people never fill in the hidden "website" field.
        if (filled($request->input('website'))) {
            return redirect()->route('home');
        }
        $data = $request->validate([
            'username' => ['required', 'string', 'min:3', 'max:30', 'regex:/^[A-Za-z0-9_.-]+$/', 'unique:users,username'],
            'email' => ['required', 'email:rfc', 'max:255', 'unique:users,email'],
            'name' => ['nullable', 'string', 'max:100'],
            'password' => ['required', 'confirmed', Password::min(10)],
        ], ['username.regex' => 'Use letters, numbers, dots, dashes or underscores.']);

        $user = User::create([...$data, 'email' => strtolower($data['email'])]);
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('home')->with('status', 'Welcome to Piece Out! Pick a project and grab a tile.');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
