<?php

namespace App\Models;

use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements CanResetPassword
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'username', 'name', 'email', 'password',
        'website_url', 'instagram', 'facebook_url', 'flickr', 'lpwa_url', 'bio',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
        ];
    }

    public function addedTiles(): HasMany
    {
        return $this->hasMany(Tile::class, 'added_by');
    }

    public function assignedTiles(): HasMany
    {
        return $this->hasMany(Tile::class, 'assigned_to');
    }

    public function displayName(): string
    {
        return $this->name ?: $this->username;
    }

    public function getRouteKeyName(): string
    {
        return 'username';
    }

    /** Instagram handle without a leading @ or a full URL. */
    public function instagramHandle(): ?string
    {
        if (! $this->instagram) {
            return null;
        }
        $h = preg_replace('~^https?://(www\.)?instagram\.com/~i', '', trim($this->instagram));

        return trim($h, "@/ \t") ?: null;
    }
}
