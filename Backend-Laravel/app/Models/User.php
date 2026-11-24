<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Http\Filters\V1\QueryFilter;
use Illuminate\Database\Eloquent\Builder;
use App\Permissions\V1\Abilities;

#[Fillable(['name', 'email', 'password', 'is_manager', 'role', 'is_active', 'daily_question_limit'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            // Returns true/false instead of 1/0
            'is_manager' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * The records written by this user (one user has many records).
     */
    public function records(): HasMany
    {
        return $this->hasMany(Record::class);
    }

    /**
     * Query scope: User::filter($filters) applies the filters sent in the URL.
     */
    public function scopeFilter(Builder $builder, QueryFilter $filters): Builder
    {
        return $filters->apply($builder);
    }

    /**
     * Checks an ability of this user's role, for example 'record:update'.
     *
     * The abilities come from the role (see Abilities::getAbilities), so they are the same whether the request
     * is signed by a cookie session (the React app) or by a personal access token. Sanctum's own tokenCan()
     * is not used on purpose: it says "yes" to everything for a cookie session.
     */
    public function tokenCan(string $ability): bool
    {
        return in_array($ability, Abilities::getAbilities($this), true);
    }

    /**
     * Questions this user may ask the PDF assistant per day.
     */
    public function questionLimit(): int
    {
        // A limit set on this user wins; otherwise the limit the manager set for everyone; otherwise the default (50).
        return (int) ($this->daily_question_limit ?? Setting::globalValue('dailyQuestionLimit', config('librolink.daily_question_limit')));
    }

    public function questionsAskedToday(): int
    {
        return ChatMessage::query()
            ->whereHas('session', fn (Builder $q) => $q->where('user_id', $this->id))
            ->where('created_at', '>=', now()->startOfDay())
            ->count();
    }
}
