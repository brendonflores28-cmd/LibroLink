<?php

namespace App\Http\Filters\V1;

/**
 * The filters allowed on the records endpoints.
 */
class RecordFilter extends QueryFilter
{
    // The columns clients may sort records by
    protected array $sortable = [
        'title',
        'status',
        'createdAt' => 'created_at',
        'updatedAt' => 'updated_at',
    ];

    /**
     * ?createdAt=2026-08-19             one day
     * ?createdAt=2026-08-01,2026-08-31   a date range (from,to)
     */
    public function createdAt($value)
    {
        $dates = explode(',', $value);

        if (count($dates) > 1) {
            return $this->builder->whereBetween('created_at', $dates);
        }

        return $this->builder->whereDate('created_at', $value);
    }

    /**
     * ?updatedAt=... works exactly like createdAt, on the updated_at column.
     */
    public function updatedAt($value)
    {
        $dates = explode(',', $value);

        if (count($dates) > 1) {
            return $this->builder->whereBetween('updated_at', $dates);
        }

        return $this->builder->whereDate('updated_at', $value);
    }

    /**
     * ?include=author loads the author. Only relationship names on the
     * allowed list are accepted, so clients cannot request anything else.
     */
    public function include($value)
    {
        $allowed = array_intersect(explode(',', $value), ['author', 'keywords']);

        return $this->builder->with($allowed);
    }

    /**
     * ?status=A   or   ?status=A,H   (one or several statuses)
     */
    public function keyword($value)
    {
        $words = array_map('strtolower', array_map('trim', explode(',', $value)));

        return $this->builder->whereHas('keywords', fn ($q) => $q->whereIn('word', $words));
    }

    public function author($value)
    {
        $likeStr = str_replace('*', '%', $value);

        return $this->builder->whereHas('author', fn ($q) => $q->where('name', 'like', $likeStr));
    }

    /** ?year=2024  or  ?year=2023,2024: the year printed in the record's PDF. */
    public function year($value)
    {
        return $this->builder->whereIn('pub_year', array_filter(array_map('intval', explode(',', $value))));
    }

    public function status($value)
    {
        return $this->builder->whereIn('status', explode(',', $value));
    }

    /**
     * ?title=*network*   (the * wildcard becomes SQL's % in a LIKE search)
     */
    public function title($value)
    {
        $likeStr = str_replace('*', '%', $value);

        return $this->builder->where('title', 'like', $likeStr);
    }
}
