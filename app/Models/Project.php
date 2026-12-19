<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Project extends Model
{
    use HasFactory;

    protected $fillable = [
        'title', 'slug', 'description', 'columns', 'rows', 'tile_length', 'is_listed',
        'participants_choose', 'color_adjust', 'max_tiles_per_person', 'max_open_tiles_per_person',
    ];

    protected $hidden = ['join_password'];

    protected function casts(): array
    {
        return [
            'is_listed' => 'boolean',
            'participants_choose' => 'boolean',
            'color_adjust' => 'boolean',
            'rendered_at' => 'datetime',
            'join_password' => 'hashed',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function tiles(): HasMany
    {
        return $this->hasMany(Tile::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class);
    }

    /** A photo mosaic is built from a set of uploaded photos; a paint mosaic from tiles people recreate in light. */
    public function isPhoto(): bool
    {
        return $this->type === 'photo';
    }

    public function isProcessing(): bool
    {
        return $this->processing_total > 0;
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function totalTiles(): int
    {
        return $this->columns * $this->rows;
    }

    public function doneCount(): int
    {
        return $this->done_count ?? $this->tiles()->whereNotNull('added_at')->count();
    }

    public function percentDone(): int
    {
        return (int) floor($this->doneCount() * 100 / max(1, $this->totalTiles()));
    }

    public function isComplete(): bool
    {
        return $this->doneCount() >= $this->totalTiles();
    }

    public function needsPassword(): bool
    {
        return $this->join_password !== null;
    }

    /** Contributors with their tile counts, most first. */
    public function contributors()
    {
        return User::query()
            ->select('users.*', DB::raw('count(tiles.id) as tile_count'))
            ->join('tiles', 'tiles.added_by', '=', 'users.id')
            ->where('tiles.project_id', $this->id)
            ->whereNotNull('tiles.added_at')
            ->groupBy('users.id')
            ->orderByDesc('tile_count')
            ->get();
    }

    /** Aspect ratio of the source image as a CSS value, e.g. "15 / 20". */
    public function aspect(): string
    {
        return $this->columns.' / '.$this->rows;
    }

    /** Listed projects are public; hidden ones are seen by their creator and admins. */
    public function isVisibleTo(?User $user): bool
    {
        return $this->is_listed || ($user && ($user->is_admin || $this->created_by === $user->id));
    }

    public function scopeVisibleTo($query, ?User $user)
    {
        if ($user?->is_admin) {
            return $query;
        }

        return $query->where(fn ($q) => $q->where('is_listed', true)
            ->when($user, fn ($q) => $q->orWhere('created_by', $user->id)));
    }
}
