<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Tile extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'assigned_at' => 'datetime',
            'added_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function contributor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    public function isDone(): bool
    {
        return $this->added_at !== null;
    }

    public function isOpenFor(?User $user): bool
    {
        return ! $this->isDone() && $user && $this->assigned_to === $user->id;
    }

    /** Human label, e.g. "row 3, column 12" (1-based). */
    public function label(): string
    {
        return 'row '.($this->row + 1).', column '.($this->col + 1);
    }
}
