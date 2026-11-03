<?php

namespace App\Http\Resources\V1;

use App\Services\SessionManager;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\UserSession */
class UserSessionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'type' => 'session',
            'id' => $this->id,
            'attributes' => [
                'ipAddress' => $this->ip_address,
                'device' => self::device((string) $this->user_agent),
                'userAgent' => $this->user_agent,
                'startedAt' => $this->created_at,
                'lastSeenAt' => $this->last_seen_at,
                'expiresAt' => $this->expires_at,
                'endedAt' => $this->ended_at,
                'endReason' => $this->end_reason,
                'active' => $this->isActive(),
                'current' => $this->token_id === SessionManager::currentTokenId(),
            ],
            'includes' => [
                'user' => $this->whenLoaded('user', fn () => $this->user ? [
                    'id' => $this->user->id,
                    'name' => $this->user->name,
                    'email' => $this->user->email,
                    'role' => $this->user->role,
                ] : null),
            ],
        ];
    }

    /** "Chrome on Windows" from a user-agent string. */
    private static function device(string $ua): string
    {
        if ($ua === '') {
            return 'Unknown device';
        }

        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') => 'Opera',
            str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Safari/') => 'Safari',
            str_contains($ua, 'PostmanRuntime') => 'Postman',
            default => 'Browser',
        };

        $os = match (true) {
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone'), str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Mac OS') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => null,
        };

        return $os ? "{$browser} on {$os}" : $browser;
    }
}
