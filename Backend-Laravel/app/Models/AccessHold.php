<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['record_id', 'requested_by', 'reviewed_by', 'reason', 'ends_on', 'status', 'reviewed_at'])]
class AccessHold extends Model
{
    public const STATUSES = ['pending', 'approved', 'rejected', 'released'];

    protected function casts(): array
    {
        return [
            'ends_on' => 'date',
            'reviewed_at' => 'datetime',
        ];
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(Record::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
