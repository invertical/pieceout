<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AccountController extends Controller
{
    public function edit(Request $request)
    {
        return view('account.edit', ['user' => $request->user()]);
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:100'],
            'email' => ['required', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'website_url' => ['nullable', 'url:http,https', 'max:200'],
            'instagram' => ['nullable', 'string', 'max:60'],
            'facebook_url' => ['nullable', 'url:http,https', 'max:200'],
            'flickr' => ['nullable', 'string', 'max:60'],
            'bio' => ['nullable', 'string', 'max:2000'],
        ]);
        $data['email'] = strtolower($data['email']);
        $user->fill($data)->save();

        return back()->with('status', 'Profile saved.');
    }

    public function password(Request $request)
    {
        $user = $request->user();
        $request->validate([
            'current_password' => [$user->password ? 'required' : 'nullable', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(10)],
        ]);
        $user->forceFill(['password' => Hash::make($request->input('password'))])->save();

        return back()->with('status', 'Password changed.');
    }
}
