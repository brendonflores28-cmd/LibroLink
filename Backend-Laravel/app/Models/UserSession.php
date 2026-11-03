<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'token_id', 'ip_address', 'user_agent', 'last_seen_at', 'expires_at', 'ended_at', 'end_reason'])]
class UserSession extends Model
{
    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
            'expires_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Sessions that were not ended and whose token has not expired. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('ended_at')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public function isActive(): bool
    {
        return $this->ended_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function end(string $reason): void
    {
        if ($this->ended_at === null) {
            $this->forceFill(['ended_at' => now(), 'end_reason' => $reason])->save();
        }
    }
}
