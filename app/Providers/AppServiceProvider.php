<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Gate::define('admin', fn (User $user) => $user->is_admin);

        ResetPassword::toMailUsing(function (User $user, string $token) {
            $url = route('password.reset', ['token' => $token, 'email' => $user->email]);
            $mins = config('auth.passwords.users.expire');

            return (new MailMessage)
                ->subject('Set your Piece Out password')
                ->greeting('Hi '.$user->displayName().',')
                ->line('Someone (hopefully you) asked to set a new password for your Piece Out account, '.$user->username.'.')
                ->action('Choose a password', $url)
                ->line("This link works for $mins minutes. If you didn't ask for it, you can ignore this email.");
        });
    }
}
