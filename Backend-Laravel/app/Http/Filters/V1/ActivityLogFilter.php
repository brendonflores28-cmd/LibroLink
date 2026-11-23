<?php

namespace App\Http\Filters\V1;

/**
 * Filters for GET /api/v1/activity-logs (FR-15).
 * ?action=search,ask  ?user=5  ?createdAt=2026-10-01,2026-10-31  ?sort=-createdAt
 */
class ActivityLogFilter extends QueryFilter
{
    protected array $sortable = [
        'action',
        'createdAt' => 'created_at',
    ];

    public function action(string $value): void
    {
        $this->builder->whereIn('action', $this->list($value));
    }

    /** group=session: sign-in events only (Session logs page). group=audit: everything except sign-in events (Audit trail page). */
    public function group(string $value): void
    {
        $events = ['login', 'logout', 'login_failed', 'register', 'register_failed', 'end_session'];
        $value === 'session' ? $this->builder->whereIn('action', $events) : $this->builder->whereNotIn('action', $events);
    }

    public function user(string $value): void
    {
        $this->builder->whereIn('user_id', array_map('intval', $this->list($value)));
    }

    public function createdAt(string $value): void
    {
        $this->dateRange('created_at', $value);
    }
}
