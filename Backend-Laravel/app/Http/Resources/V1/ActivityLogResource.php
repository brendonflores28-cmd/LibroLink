<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\ActivityLog */
class ActivityLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'type' => 'activity-log',
            'id' => $this->id,
            'attributes' => [
                'action' => $this->action,
                'subjectType' => $this->subject_type ? class_basename($this->subject_type) : null,
                'subjectId' => $this->subject_id,
                'details' => $this->details,
                'ipAddress' => $this->ip_address,
                'createdAt' => $this->created_at,
            ],
            'includes' => [
                'user' => $this->whenLoaded('user', fn () => $this->user ? [
                    'id' => $this->user->id,
                    'name' => $this->user->name,
                    'role' => $this->user->role,
                ] : null),
            ],
        ];
    }
}
