<?php

namespace App\Http\Controllers\Api\V1\Access;

use App\Http\Controllers\Controller;
use App\Http\Requests\Access\ListActivityLogsRequest;
use App\Http\Requests\Access\ListLoginHistoryRequest;
use App\Http\Resources\ActivityLogResource;
use App\Http\Resources\LoginHistoryResource;
use App\Http\Responses\ApiResponse;
use App\Models\ActivityLog;
use App\Repositories\AccessLogRepository;
use App\Services\Access\ActivityLogger;
use App\Support\Csv;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Activity log and login history. Read only: there is no route that changes or deletes an entry. */
class AccessLogController extends Controller
{
    public function __construct(private readonly AccessLogRepository $logs) {}

    public function activity(ListActivityLogsRequest $request): JsonResponse
    {
        return ApiResponse::paginated(
            $this->logs->activity($request->filters())->paginate($request->perPage())->withQueryString(),
            ActivityLogResource::class,
            'Activity log retrieved successfully',
        );
    }

    /** GET /activity-logs/actions: values for the action filter. */
    public function actions(): JsonResponse
    {
        return ApiResponse::success($this->logs->actions(), 'Actions retrieved successfully');
    }

    public function export(ListActivityLogsRequest $request, ActivityLogger $activity): StreamedResponse
    {
        $filters = array_filter($request->filters());
        $entry = $activity->log('activity_logs', 'activity_log_exported', 'Exported the activity log as CSV', null, null, ['filters' => $filters]);

        // Up to and including this export: entries written during the download cannot shift the pages.
        $query = $this->logs->activity($filters)->where('id', '<=', $entry->id)->reorder();
        $json = fn (?array $values) => $values === null ? '' : json_encode($values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return Csv::download(
            'metalindex-activity-log-'.now()->format('Y-m-d').'.csv',
            ['ID', 'Time', 'User', 'Email', 'Module', 'Action', 'Description', 'Old values', 'New values', 'Reason', 'IP address'],
            $query->lazyByIdDesc(500)->map(fn (ActivityLog $log) => [
                $log->id, $log->created_at?->toIso8601String(), $log->user?->name ?? 'System', $log->user?->email, $log->module,
                $log->action, $log->description, $json($log->old_values), $json($log->new_values), $log->reason, $log->ip_address,
            ]),
        );
    }

    /** GET /login-history. Sign-ins are personal, so looking at those of others is logged. */
    public function logins(ListLoginHistoryRequest $request, ActivityLogger $activity): JsonResponse
    {
        $filters = array_filter($request->filters());

        if (! $this->logs->viewedLogins($request->user(), $filters)) {
            $activity->log('login_history', 'login_history_viewed', 'Viewed the login history', null, null, ['filters' => $filters]);
        }

        return ApiResponse::paginated(
            $this->logs->logins($request->filters())->paginate($request->perPage())->withQueryString(),
            LoginHistoryResource::class,
            'Login history retrieved successfully',
        );
    }
}
