<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Filters\V1\ActivityLogFilter;
use App\Http\Resources\V1\ActivityLogResource;
use App\Models\ActivityLog;
use App\Models\Record;
use App\Services\ActivityLogger;
use App\Permissions\V1\Abilities;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

/**
 * @group Activity logs and reports
 *
 * FR-15: logins, searches, questions and other actions, plus a usage report.
 * Librarian only.
 */
class ActivityLogController extends APIController
{
    /**
     * List activity logs
     *
     * @queryParam action string Example: search,ask
     * @queryParam user integer User id. Example: 3
     * @queryParam createdAt string A day or "from,to". Example: 2026-10-01,2026-10-31
     */
    public function index(Request $request, ActivityLogFilter $filters): AnonymousResourceCollection|JsonResponse
    {
        if (! $request->user()->tokenCan(Abilities::ViewReports)) {
            return $this->notAuthorized();
        }

        return ActivityLogResource::collection(
            ActivityLog::with('user')->filter($filters)->latest('created_at')->paginate($this->perPage())->withQueryString()
        );
    }

    /**
     * Export the audit trail (CSV)
     *
     * Same filters as the list, but every matching row (up to 5,000) as a CSV file for printing or a spreadsheet.
     *
     * @queryParam action string Example: search,ask
     * @queryParam createdAt string A day or "from,to". Example: 2026-10-01,2026-10-31
     */
    public function export(Request $request, ActivityLogFilter $filters)
    {
        if (! $request->user()->tokenCan(Abilities::ViewReports)) {
            return $this->notAuthorized();
        }

        ActivityLogger::log('export_audit');

        $logs = ActivityLog::with('user')->filter($filters)->latest('created_at')->limit(5000)->get();

        return response()->streamDownload(function () use ($logs) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Time', 'User', 'Action', 'Record or account', 'IP address', 'Details']);

            foreach ($logs as $log) {
                fputcsv($out, [
                    $log->created_at?->toDateTimeString(),
                    $log->user?->name ?? 'guest',
                    $log->action,
                    $log->subject_type ? class_basename($log->subject_type).' #'.$log->subject_id : '',
                    $log->ip_address,
                    // a leading = + - @ would be run as a formula by a spreadsheet, so it is defused
                    preg_replace('/^([=+\-@])/', "'$1", json_encode($log->details, JSON_UNESCAPED_UNICODE) ?: ''),
                ]);
            }

            fclose($out);
        }, 'librolink-audit-trail-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Usage report
     *
     * Totals for the last N days (default 30): actions per type, top search
     * terms, most viewed records, records by type and status.
     *
     * @queryParam days integer 1-365. Example: 30
     */
    public function report(Request $request): JsonResponse
    {
        if (! $request->user()->tokenCan(Abilities::ViewReports)) {
            return $this->notAuthorized();
        }

        $days = max(1, min(365, (int) $request->query('days', 30)));
        $since = now()->subDays($days);
        $logs = ActivityLog::where('created_at', '>=', $since);

        $topSearches = (clone $logs)->where('action', 'search')->get(['details'])
            ->map(fn ($l) => mb_strtolower(trim($l->details['query'] ?? '')))
            ->filter()
            ->countBy()
            ->sortDesc()
            ->take(10);

        $topViewed = (clone $logs)->where('action', 'view_record')
            ->select('subject_id', DB::raw('count(*) as views'))
            ->groupBy('subject_id')
            ->orderByDesc('views')
            ->limit(10)
            ->get();

        $titles = Record::whereIn('id', $topViewed->pluck('subject_id'))->pluck('title', 'id');

        return $this->ok('Usage report', [
            'periodDays' => $days,
            'actions' => (clone $logs)->select('action', DB::raw('count(*) as total'))->groupBy('action')->pluck('total', 'action'),
            'activeUsers' => (clone $logs)->whereNotNull('user_id')->distinct('user_id')->count('user_id'),
            'topSearches' => $topSearches->map(fn ($count, $query) => ['query' => $query, 'count' => $count])->values(),
            'topViewedRecords' => $topViewed->map(fn ($row) => [
                'recordId' => $row->subject_id,
                'title' => $titles[$row->subject_id] ?? null,
                'views' => $row->views,
            ]),
            'recordsByStatus' => Record::select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status'),
            'pendingHolds' => \App\Models\AccessHold::where('status', 'pending')->count(),
        ]);
    }
}
