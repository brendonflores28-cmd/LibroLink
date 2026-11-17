<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\ReviewHoldRequest;
use App\Http\Requests\Api\V1\StoreHoldRequest;
use App\Http\Resources\V1\AccessHoldResource;
use App\Models\AccessHold;
use App\Models\Record;
use App\Permissions\V1\Abilities;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

/**
 * @group Access holds
 *
 * FR-14: an author asks to hold the full copy for a set period. While an
 * approved hold runs, only the abstract and citation are shown.
 */
class AccessHoldController extends APIController
{
    /**
     * List holds
     *
     * Librarian: all holds. Faculty: their own requests.
     *
     * @queryParam status string pending, approved, rejected or released. Example: pending
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();

        $query = AccessHold::with(['record', 'requester'])->latest();

        if (! $user->tokenCan(Abilities::ReviewHold)) {
            $query->where('requested_by', $user->id);
        }

        if ($status = $request->query('status')) {
            $query->whereIn('status', explode(',', (string) $status));
        }

        return AccessHoldResource::collection($query->paginate($this->perPage())->withQueryString());
    }

    /**
     * Request a hold
     *
     * @urlParam record integer required Example: 1
     * @bodyParam reason string required Example: Pending journal publication of this study.
     * @bodyParam endsOn date required Example: 2027-06-30
     */
    public function store(StoreHoldRequest $request, Record $record): JsonResponse
    {
        $this->authorize('requestHold', $record);

        $hold = AccessHold::create([
            'record_id' => $record->id,
            'requested_by' => $request->user()->id,
            'reason' => $request->input('reason'),
            'ends_on' => $request->input('endsOn'),
            'status' => 'pending',
        ]);

        ActivityLogger::log('request_hold', $record, ['hold' => $hold->id]);

        return (new AccessHoldResource($hold))->response()->setStatusCode(201);
    }

    /**
     * Review a hold
     *
     * Librarian only. Approving puts the record on hold; releasing (or the
     * daily "records:release-holds" task after the end date) publishes it again.
     *
     * @urlParam hold integer required Example: 1
     * @bodyParam status string required approved, rejected or released. Example: approved
     */
    public function update(ReviewHoldRequest $request, AccessHold $hold): AccessHoldResource|JsonResponse
    {
        if (! $request->user()->tokenCan(Abilities::ReviewHold)) {
            return $this->notAuthorized();
        }

        $status = $request->input('status');

        DB::transaction(function () use ($hold, $status, $request) {
            $hold->forceFill([
                'status' => $status,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ])->save();

            $record = $hold->record;

            if ($status === 'approved') {
                $record->forceFill(['status' => Record::ON_HOLD])->save();
            } elseif ($status === 'released' && $record->status === Record::ON_HOLD) {
                $record->forceFill(['status' => Record::PUBLISHED])->save();
            }
        });

        ActivityLogger::log('review_hold', $hold->record, ['hold' => $hold->id, 'status' => $status]);

        return new AccessHoldResource($hold->load(['record', 'requester']));
    }
}
