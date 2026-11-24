<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * A single setting row. A null user_id is a global (system-wide) setting; a
 * user_id is that user's own preference. Values are JSON-encoded.
 */
#[Fillable(['user_id', 'key', 'value'])]
class Setting extends Model
{

    /**
     * Cached globals for the current request, so a list of records does not run a
     * query per row. Stored on the request so it never leaks across requests or tests.
     */
    private const CACHE_KEY = 'librolink.globals';

    protected function casts(): array
    {
        return ['value' => 'json'];
    }

    /** Scope: only the global (user_id is null) settings. */
    public function scopeGlobal(Builder $query): Builder
    {
        return $query->whereNull('user_id');
    }

    /** Scope: only the preferences of one user. */
    public function scopeForUser(Builder $query, User $user): Builder
    {
        return $query->where('user_id', $user->id);
    }

    /**
     * Save one global setting and bust the request cache.
     */
    public static function setGlobal(string $key, mixed $value): void
    {
        self::updateOrCreate(['user_id' => null, 'key' => $key], ['value' => $value]);

        self::flushCache();
    }

    /**
     * Replace all of a user's preferences with the given object (PUT semantics).
     * Wrapped in a transaction so a failure cannot leave half the preferences saved.
     */
    public static function replaceForUser(User $user, array $preferences): void
    {
        DB::transaction(function () use ($user, $preferences) {
            self::where('user_id', $user->id)->delete();

            foreach ($preferences as $key => $value) {
                self::create(['user_id' => $user->id, 'key' => $key, 'value' => $value]);
            }
        });
    }

    /**
     * The decoded value of one global setting, or its default when it was never set.
     */
    public static function globalValue(string $key, mixed $default = null): mixed
    {
        $stored = self::storedGlobals();

        return array_key_exists($key, $stored) ? $stored[$key] : $default;
    }

    /**
     * Whether downloading full copies is allowed right now. Defaults to true.
     */
    public static function allowDownload(): bool
    {
        return (bool) self::globalValue('allowDownload', config('librolink.allow_download', true));
    }

    /**
     * The global settings the given user's role may see, as a {key: value} object.
     * Defaults are merged in first, then overwritten by whatever was actually stored,
     * and the result is filtered to the keys the role is allowed to read.
     */
    public static function globalFor(User $user): array
    {
        $visible = self::globalVisibleKeys($user);

        $defaults = collect(self::globalDefaults())
            ->filter(fn ($value, $key) => in_array($key, $visible, true));

        $stored = collect(self::storedGlobals())
            ->filter(fn ($value, $key) => in_array($key, $visible, true));

        return $defaults->merge($stored)->all();
    }

    /**
     * One user's preferences as a {key: value} object.
     */
    public static function forUser(User $user): array
    {
        return self::where('user_id', $user->id)->get()->pluck('value', 'key')->all();
    }

    /**
     * Built-in defaults used before anyone stores a value.
     */
    public static function globalDefaults(): array
    {
        return [
            'allowDownload' => (bool) config('librolink.allow_download', true),
            'dailyQuestionLimit' => (int) config('librolink.daily_question_limit', 50),
        ];
    }

    /**
     * The global keys a role may read. allowDownload concerns every reader, so it is
     * shown to all roles; a future staff-only setting would list only ['librarian', 'manager'].
     */
    public static function globalVisibleKeys(User $user): array
    {
        $role = $user->is_manager ? 'manager' : $user->role;

        $visibility = [
            'allowDownload' => ['manager', 'librarian', 'faculty', 'user'],
            'dailyQuestionLimit' => ['manager'],
        ];

        return collect($visibility)
            ->filter(fn (array $roles) => in_array($role, $roles, true))
            ->keys()
            ->all();
    }

    /**
     * All stored globals as {key: decoded value}, memoized on the current request.
     */
    private static function storedGlobals(): array
    {
        $request = request();
        $bag = $request?->attributes;

        if ($bag?->has(self::CACHE_KEY)) {
            return $bag->get(self::CACHE_KEY);
        }

        $stored = self::global()->get()->pluck('value', 'key')->all();

        $bag?->set(self::CACHE_KEY, $stored);

        return $stored;
    }

    private static function flushCache(): void
    {
        request()?->attributes?->remove(self::CACHE_KEY);
    }
}
