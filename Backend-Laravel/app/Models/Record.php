<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A research record (thesis, capstone or faculty publication) that belongs to a user (its author).
 * Fillable lists the columns that may be mass assigned with Record::create([...]).
 */
#[Fillable(['title', 'abstract', 'status', 'user_id'])]
class Record extends Model
{
    // Gives the model access to factories (used by seeders and tests).
    use HasFactory;

    /**
     * The user who wrote the record. Each record belongs to one user,
     * found through the user_id column.
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
