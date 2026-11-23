<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Http\Filters\V1\QueryFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Permissions\V1\Abilities;

/**
 * A research record (thesis, capstone or faculty publication) that belongs to a user (its author).
 * Fillable lists the columns that may be mass assigned with Record::create([...]).
 */
#[Fillable(['title', 'abstract', 'summary', 'status', 'user_id', 'file_path', 'index_status', 'citation_data', 'pub_year'])]
class Record extends Model
{
    /** Status of a published (visible) record. New records get it unless staff choose another. */
    public const PUBLISHED = 'A';

    /** Status while an approved access hold runs. */
    public const ON_HOLD = 'H';

    // Gives the model access to factories (used by seeders and tests).
    use HasFactory;

    // Deleting only sets deleted_at, so a deleted record can be restored (criterion: archiving and recovery).
    use SoftDeletes;

    /**
     * The user who wrote the record. Each record belongs to one user,
     * found through the user_id column.
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function keywords(): BelongsToMany
    {
        return $this->belongsToMany(Keyword::class, 'record_keywords')
            ->withPivot('weight')
            ->orderByPivot('weight', 'desc');
    }

    public function holds(): HasMany
    {
        return $this->hasMany(AccessHold::class);
    }

    protected function casts(): array
    {
        return ['citation_data' => 'array'];
    }

    public function hasFullCopy(): bool
    {
        return $this->file_path !== null;
    }

    /**
     * Can this user open the full copy? Records with status H (hold) show only the
     * abstract, except to the author and to reviewers (librarians, managers).
     */
    public function fullCopyVisibleTo(User $user): bool
    {
        if (! $this->hasFullCopy()) {
            return false;
        }

        if ($this->status !== self::ON_HOLD) {
            return true;
        }

        return $user->id === $this->user_id || $user->tokenCan(Abilities::ReviewHold);
    }

    /**
     * Query scope: Record::filter($filters) applies the filters sent in the URL.
     */
    public function scopeFilter(Builder $builder, QueryFilter $filters): Builder
    {
        return $filters->apply($builder);
    }
}
