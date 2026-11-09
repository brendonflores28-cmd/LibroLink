<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Transforms a User model into the JSON structure our API returns.
 */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'type' => 'user',
            'id' => $this->id,
            'attributes' => [
                'name' => $this->name,
                // Private fields: only the user and staff who manage users or records see them
                $this->mergeWhen($this->canSeeDetails($request), [
                    'email' => $this->email,
                    'isManager' => $this->is_manager,
                    'role' => $this->role,
                    'isActive' => $this->is_active,
                    'emailVerifiedAt' => $this->email_verified_at,
                ]),
                // These fields appear only on the authors and users endpoints
                $this->mergeWhen($request->routeIs(['authors.*', 'users.*']), [
                    'createdAt' => $this->created_at,
                    'updatedAt' => $this->updated_at,
                ]),
            ],
            // The records array, present only when requested with ?include=records
            'includes' => RecordResource::collection($this->whenLoaded('records')),
            // Link to this user
            'links' => [
                'self' => route('authors.show', ['author' => $this->id]),
            ],
        ];
    }

    /**
     * E-mail, role and flags are private: only the user, and staff who manage users or records, see them.
     */
    private function canSeeDetails(Request $request): bool
    {
        $viewer = $request->user();

        if (! $viewer) {
            return false;
        }

        return $viewer->id === $this->id
            || $viewer->tokenCan(\App\Permissions\V1\Abilities::UpdateUser)
            || $viewer->tokenCan(\App\Permissions\V1\Abilities::CreateRecord);
    }
}
