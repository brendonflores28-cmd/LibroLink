<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\AccessHold */
class AccessHoldResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'type' => 'access-hold',
            'id' => $this->id,
            'attributes' => [
                'reason' => $this->reason,
                'endsOn' => $this->ends_on?->toDateString(),
                'status' => $this->status,
                'reviewedAt' => $this->reviewed_at,
                'createdAt' => $this->created_at,
            ],
            'relationships' => [
                'record' => ['data' => ['type' => 'record', 'id' => $this->record_id]],
                'requestedBy' => ['data' => ['type' => 'user', 'id' => $this->requested_by]],
                'reviewedBy' => ['data' => $this->reviewed_by ? ['type' => 'user', 'id' => $this->reviewed_by] : null],
            ],
            'includes' => [
                'record' => $this->whenLoaded('record', fn () => [
                    'id' => $this->record->id,
                    'title' => $this->record->title,
                ]),
                'requestedBy' => new UserResource($this->whenLoaded('requester')),
            ],
        ];
    }
}
